<?php

namespace App\Services;

use App\Models\AccessGrant;
use App\Models\CaptiveSession;
use App\Models\NetworkDevice;
use App\Models\NetworkSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CaptiveSessionService
{
    public function __construct(
        private NetworkSessionService $networkSessionService,
    ) {}

    /**
     * Create or reuse a captive session for a gateway client.
     *
     * @param  array{ip?: ?string, mac?: ?string, ssid?: ?string, gw_address?: ?string, gw_port?: ?int|string, url?: ?string}  $client
     */
    public function resolveOrCreate(NetworkDevice $gateway, array $client): CaptiveSession
    {
        $mac = isset($client['mac']) && filled($client['mac'])
            ? $this->normalizeMacOptional((string) $client['mac'])
            : null;
        $ip = isset($client['ip']) && filled($client['ip']) ? (string) $client['ip'] : null;

        return DB::transaction(function () use ($gateway, $client, $mac, $ip) {
            $existing = $this->findReusableSession($gateway, $mac, $ip);

            // Only the gateway-reported gw_address/gw_port are authoritative.
            // The router's lan_ip is a last-resort fallback and must never
            // overwrite an address the AP already gave us (e.g. when the portal
            // request has no gw_address, the AP still expects its own gw_address).
            $requestGwAddress = filled($client['gw_address'] ?? null)
                ? (string) $client['gw_address']
                : null;
            $requestGwPort = isset($client['gw_port']) && filled($client['gw_port'])
                ? (int) $client['gw_port']
                : null;
            $fallbackGwAddress = $gateway->lan_ip ?: null;
            $fallbackGwPort = match ($gateway->gateway_type) {
                NetworkDevice::GATEWAY_MIKROTIK => (int) ($gateway->hotspot_port ?: config('mikrotik.hotspot_port', 80)),
                NetworkDevice::GATEWAY_CUDY => (int) ($gateway->hotspot_port ?: config('cudy.uam_port', 3990)),
                default => (int) ($gateway->wifidog_port ?: 2060),
            };
            $gatewayIdentifier = (string) ($gateway->gateway_id ?: $gateway->serial_number ?: $gateway->id);

            if ($existing) {
                $previousGwAddress = $existing->gw_address;
                $gwAddress = $requestGwAddress ?: ($previousGwAddress ?: $fallbackGwAddress);
                $gwPort = $requestGwPort ?: ($existing->gw_port ?: $fallbackGwPort);

                // Never shorten a live session back to the pending TTL when it
                // still owns a usable access grant.
                $grant = $this->usableGrantForSession($existing);
                $expiresAt = $grant
                    ? $grant->expires_at
                    : ($existing->isAuthenticated()
                        ? $existing->expires_at
                        : now()->addMinutes($this->ttlMinutes()));

                $existing->forceFill([
                    'client_ip' => $ip ?? $existing->client_ip,
                    'client_mac' => $mac ?? $existing->client_mac,
                    'ssid' => $client['ssid'] ?? $existing->ssid,
                    'gw_address' => $gwAddress,
                    'gw_port' => $gwPort,
                    'requested_url' => $client['url'] ?? $existing->requested_url,
                    'last_seen_at' => now(),
                    'expires_at' => $expiresAt,
                ])->save();

                // A returned client whose grant is still valid must recover
                // automatically. Older presence logic marked quiet sessions as
                // disconnected/expired, which forced a paid customer to
                // re-authenticate before the subscription ended.
                if ($grant && in_array($existing->status, [
                    CaptiveSession::STATUS_DISCONNECTED,
                    CaptiveSession::STATUS_EXPIRED,
                ], true)) {
                    $this->resumeForReturningDevice($existing);
                    $existing = $existing->fresh();
                }

                Log::channel('wifidog')->info('wifidog.captive_session_reused', [
                    'gw_id' => $gateway->gateway_id,
                    'gateway_id' => $gateway->id,
                    'network_id' => $gateway->network_station_id,
                    'client_mac' => $existing->client_mac,
                    'client_ip' => $existing->client_ip,
                    'request_gw_address' => $requestGwAddress,
                    'previous_gw_address' => $previousGwAddress,
                    'gw_address' => $existing->gw_address,
                    'gw_address_source' => $requestGwAddress ? 'request' : ($previousGwAddress ? 'kept' : 'lan_ip_fallback'),
                    'gw_port' => $existing->gw_port,
                    'session_token_hash' => hash('sha256', $existing->token),
                    'status' => $existing->status,
                ]);

                return $existing;
            }

            $session = CaptiveSession::query()->create([
                'company_id' => $gateway->company_id,
                'network_device_id' => $gateway->id,
                'network_station_id' => $gateway->network_station_id,
                'gateway_id' => $gatewayIdentifier,
                'client_mac' => $mac,
                'client_ip' => $ip,
                'ssid' => $client['ssid'] ?? null,
                'gw_address' => $requestGwAddress ?: $fallbackGwAddress,
                'gw_port' => $requestGwPort ?: $fallbackGwPort,
                'requested_url' => $client['url'] ?? null,
                'token' => $this->generateToken(),
                'status' => CaptiveSession::STATUS_PENDING,
                'expires_at' => now()->addMinutes($this->ttlMinutes()),
                'last_seen_at' => now(),
            ]);

            Log::channel('wifidog')->info('wifidog.captive_session_created', [
                'gw_id' => $gateway->gateway_id,
                'gateway_id' => $gateway->id,
                'network_id' => $gateway->network_station_id,
                'client_mac' => $session->client_mac,
                'client_ip' => $session->client_ip,
                'request_gw_address' => $requestGwAddress,
                'gw_address' => $session->gw_address,
                'gw_address_source' => $requestGwAddress ? 'request' : 'lan_ip_fallback',
                'gw_port' => $session->gw_port,
                'session_token_hash' => hash('sha256', $session->token),
                'status' => $session->status,
            ]);

            return $session;
        });
    }

    public function findByToken(string $token): ?CaptiveSession
    {
        $session = CaptiveSession::query()
            ->with(['company', 'networkDevice', 'networkStation', 'accessGrant'])
            ->where('token', $token)
            ->first();

        if ($session) {
            $session->markExpiredIfNeeded();
        }

        return $session;
    }

    /**
     * Find the latest active authenticated session for a client MAC on a gateway.
     * Used for the Ruijie MAB / roaming "stage=query" lookup.
     */
    public function findActiveByMac(NetworkDevice $gateway, string $mac): ?CaptiveSession
    {
        try {
            $normalized = $this->normalizeMacOptional($mac);
        } catch (ValidationException) {
            return null;
        }

        if ($normalized === null) {
            return null;
        }

        return CaptiveSession::query()
            ->with(['company', 'networkDevice', 'networkStation', 'accessGrant'])
            ->where('company_id', $gateway->company_id)
            ->where('network_device_id', $gateway->id)
            ->where('client_mac', $normalized)
            ->whereIn('status', [
                CaptiveSession::STATUS_AUTHENTICATED,
                CaptiveSession::STATUS_DISCONNECTED,
                CaptiveSession::STATUS_EXPIRED,
            ])
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now())
                    ->orWhereHas('accessGrant', function ($grant): void {
                        $grant->where('status', 'active')
                            ->where(function ($inner): void {
                                $inner->whereNull('expires_at')->orWhere('expires_at', '>', now());
                            });
                    });
            })
            ->latest('id')
            ->first();
    }

    /**
     * Latest non-expired captive session for a MAC on this gateway (any status).
     * Used to recover from Ruijie /portal?message=denied bounces.
     */
    public function findLatestByMac(NetworkDevice $gateway, string $mac): ?CaptiveSession
    {
        try {
            $normalized = $this->normalizeMacOptional($mac);
        } catch (ValidationException) {
            return null;
        }

        if ($normalized === null) {
            return null;
        }

        return CaptiveSession::query()
            ->with(['company', 'networkDevice', 'networkStation', 'accessGrant'])
            ->where('company_id', $gateway->company_id)
            ->where('network_device_id', $gateway->id)
            ->where('client_mac', $normalized)
            ->where('status', '!=', CaptiveSession::STATUS_REJECTED)
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now())
                    ->orWhereHas('accessGrant', function ($grant): void {
                        $grant->where('status', 'active')
                            ->where(function ($inner): void {
                                $inner->whereNull('expires_at')->orWhere('expires_at', '>', now());
                            });
                    });
            })
            ->latest('id')
            ->first();
    }

    /**
     * Mark a captive session authenticated after voucher/payment success.
     *
     * @param  array{access_grant_id?: int, payment_transaction_id?: int, mac_address?: ?string, ip_address?: ?string}  $data
     */
    public function authenticate(CaptiveSession $session, array $data): CaptiveSession
    {
        if ($session->markExpiredIfNeeded()) {
            throw ValidationException::withMessages([
                'session' => ['Captive session has expired.'],
            ]);
        }

        if ($session->status === CaptiveSession::STATUS_REJECTED) {
            throw ValidationException::withMessages([
                'session' => ['Captive session was rejected.'],
            ]);
        }

        return DB::transaction(function () use ($session, $data) {
            $session = CaptiveSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            $session->loadMissing('company');

            $mac = isset($data['mac_address']) && filled($data['mac_address'])
                ? $this->normalizeMacOptional((string) $data['mac_address'])
                : $session->client_mac;

            $hotspotSession = $this->networkSessionService->create($session->company, [
                'access_grant_id' => $data['access_grant_id'] ?? null,
                'payment_transaction_id' => $data['payment_transaction_id'] ?? null,
                'mac_address' => $mac,
                'ip_address' => $data['ip_address'] ?? $session->client_ip,
                'router_id' => $session->network_device_id,
                'network_station_id' => $session->network_station_id,
                'session_id' => $session->token,
            ]);

            return $this->attachHotspotSession($session, $hotspotSession, $mac, $data['ip_address'] ?? null);
        });
    }

    /**
     * Returning device: if this client still has a usable access grant, resume
     * the session so the portal can send it straight back to the gateway.
     *
     * A device that sleeps / leaves the hotspot is removed from
     * /ip/hotspot/active, but its grant can still be valid for days. The
     * previous network session is marked ended, so resuming must look at the
     * grant attached to the client MAC, not only at an "active" session.
     *
     * Returns the gateway auth URL when the client can go straight online.
     */
    public function resumeForReturningDevice(CaptiveSession $session): ?string
    {
        if ($session->status === CaptiveSession::STATUS_REJECTED) {
            return null;
        }

        // Already authenticated: keep the same token/session. Heal a session
        // expiry that lagged behind its still-active grant instead of forcing
        // the customer through the portal again.
        if ($session->status === CaptiveSession::STATUS_AUTHENTICATED) {
            $ownGrant = $session->access_grant_id
                ? AccessGrant::query()
                    ->where('company_id', $session->company_id)
                    ->whereKey($session->access_grant_id)
                    ->first()
                : null;

            if ($session->access_grant_id && ! $ownGrant?->isUsable()) {
                return null;
            }

            if ($ownGrant) {
                $session->forceFill(['expires_at' => $ownGrant->expires_at])->save();
            }

            return $this->gatewayAuthRedirectUrl($session);
        }

        $grant = $this->usableGrantForSession($session);

        if (! $grant) {
            return null;
        }

        try {
            $session = $this->authenticate($session, [
                'access_grant_id' => $grant->id,
                'mac_address' => $session->client_mac,
            ]);
        } catch (ValidationException $e) {
            Log::channel('wifidog')->info('wifidog.captive_resume_skipped', [
                'captive_session_id' => $session->id,
                'client_mac' => $session->client_mac,
                'errors' => $e->errors(),
            ]);

            return null;
        }

        Log::channel('wifidog')->info('wifidog.captive_session_resumed', [
            'captive_session_id' => $session->id,
            'client_mac' => $session->client_mac,
            'access_grant_id' => $grant->id,
        ]);

        return $this->gatewayAuthRedirectUrl($session);
    }

    /**
     * Find the newest usable grant for this captive session, either from the
     * session itself or from any earlier network session for the same MAC.
     */
    private function usableGrantForSession(CaptiveSession $session): ?AccessGrant
    {
        if ($session->access_grant_id) {
            $grant = AccessGrant::query()
                ->where('company_id', $session->company_id)
                ->whereKey($session->access_grant_id)
                ->first();

            if ($grant?->isUsable()) {
                return $grant;
            }
        }

        if (blank($session->client_mac)) {
            return null;
        }

        return NetworkSession::query()
            ->with('accessGrant')
            ->where('company_id', $session->company_id)
            ->where('mac_address', $session->client_mac)
            ->whereNotNull('access_grant_id')
            ->when($session->network_device_id, fn ($query) => $query->where(function ($inner) use ($session): void {
                $inner->whereNull('network_device_id')
                    ->orWhere('network_device_id', $session->network_device_id);
            }))
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (NetworkSession $candidate) => $candidate->accessGrant)
            ->first(fn (?AccessGrant $grant) => $grant?->isUsable());
    }

    /**
     * Link an already-created hotspot NetworkSession to the captive session.
     */
    public function linkHotspotSession(CaptiveSession $session, NetworkSession $hotspotSession): CaptiveSession
    {
        if ($session->markExpiredIfNeeded()) {
            throw ValidationException::withMessages([
                'session' => ['Captive session has expired.'],
            ]);
        }

        if ((int) $session->company_id !== (int) $hotspotSession->company_id) {
            throw ValidationException::withMessages([
                'session' => ['Captive session does not belong to this network.'],
            ]);
        }

        return DB::transaction(function () use ($session, $hotspotSession) {
            $session = CaptiveSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            return $this->attachHotspotSession(
                $session,
                $hotspotSession,
                $hotspotSession->mac_address,
                $hotspotSession->ip_address,
            );
        });
    }

    private function attachHotspotSession(
        CaptiveSession $session,
        NetworkSession $hotspotSession,
        ?string $mac,
        ?string $ip,
    ): CaptiveSession {
        $session->forceFill([
            'status' => CaptiveSession::STATUS_AUTHENTICATED,
            'authenticated_at' => now(),
            'access_grant_id' => $hotspotSession->access_grant_id,
            'network_session_id' => $hotspotSession->id,
            'client_mac' => $mac ?? $session->client_mac,
            'client_ip' => $ip ?? $session->client_ip,
            'last_seen_at' => now(),
            'expires_at' => $this->extendAuthenticatedExpiry($hotspotSession),
        ])->save();

        Log::channel('wifidog')->info('wifidog.captive_session_authenticated', [
            'gw_id' => $session->gateway_id,
            'gateway_id' => $session->network_device_id,
            'network_id' => $session->network_station_id,
            'client_mac' => $session->client_mac,
            'client_ip' => $session->client_ip,
            'session_token_hash' => hash('sha256', $session->token),
            'access_grant_id' => $hotspotSession->access_grant_id,
            'decision' => 'authenticated',
        ]);

        return $session->fresh()->load(['company', 'networkDevice', 'accessGrant', 'networkSession']);
    }

    public function authorizeToken(string $token, ?string $mac = null, ?string $ip = null): bool
    {
        $session = $this->findByToken($token);

        if (! $session) {
            Log::channel('wifidog')->info('wifidog.auth_denied', [
                'reason' => 'unknown_token',
                'session_token_hash' => hash('sha256', $token),
            ]);

            return false;
        }

        // Recover sessions that were disconnected, or prematurely marked
        // expired, while their paid/voucher grant is still usable. The grant is
        // the source of truth, so a still-valid grant always wins over a stale
        // "disconnected" flag or a cached session expiry.
        if (in_array($session->status, [
            CaptiveSession::STATUS_DISCONNECTED,
            CaptiveSession::STATUS_EXPIRED,
        ], true) && $this->usableGrantForSession($session)) {
            $this->resumeForReturningDevice($session);
            $session = $session->fresh();
        }

        if ($session->markExpiredIfNeeded() || ! $session->isAuthenticated()) {
            if ($session->access_grant_id) {
                $grant = AccessGrant::query()
                    ->where('company_id', $session->company_id)
                    ->whereKey($session->access_grant_id)
                    ->first();

                if ($grant && ! $grant->isUsable()) {
                    app(AccessExpiryService::class)->expireGrant($grant);
                }
            }

            Log::channel('wifidog')->info('wifidog.auth_denied', [
                'reason' => 'not_authenticated_or_expired',
                'gw_id' => $session->gateway_id,
                'gateway_id' => $session->network_device_id,
                'client_mac' => $session->client_mac,
                'status' => $session->status,
                'session_token_hash' => hash('sha256', $token),
            ]);

            return false;
        }

        if ($mac) {
            try {
                $normalized = $this->normalizeMacOptional($mac);
            } catch (ValidationException) {
                Log::channel('wifidog')->info('wifidog.auth_denied', [
                    'reason' => 'invalid_mac_format',
                    'gw_id' => $session->gateway_id,
                    'gateway_id' => $session->network_device_id,
                    'session_token_hash' => hash('sha256', $token),
                ]);

                return false;
            }

            if ($session->client_mac && $normalized && strcasecmp($session->client_mac, $normalized) !== 0) {
                Log::channel('wifidog')->info('wifidog.auth_denied', [
                    'reason' => 'mac_mismatch',
                    'gw_id' => $session->gateway_id,
                    'gateway_id' => $session->network_device_id,
                    'client_mac' => $session->client_mac,
                    'request_mac' => $normalized,
                    'session_token_hash' => hash('sha256', $token),
                ]);

                return false;
            }
        }

        $session->forceFill([
            'last_seen_at' => now(),
            'client_ip' => $ip ?: $session->client_ip,
        ])->save();

        if ($session->access_grant_id) {
            $grant = AccessGrant::query()
                ->where('company_id', $session->company_id)
                ->whereKey($session->access_grant_id)
                ->first();

            if (! $grant || ! $grant->isUsable()) {
                if ($grant) {
                    app(AccessExpiryService::class)->expireGrant($grant);
                } elseif ($session->status === CaptiveSession::STATUS_AUTHENTICATED) {
                    $session->forceFill(['status' => CaptiveSession::STATUS_EXPIRED])->save();
                }

                Log::channel('wifidog')->info('wifidog.auth_denied', [
                    'reason' => 'access_grant_invalid',
                    'gw_id' => $session->gateway_id,
                    'gateway_id' => $session->network_device_id,
                    'session_token_hash' => hash('sha256', $token),
                ]);

                return false;
            }
        }

        Log::channel('wifidog')->info('wifidog.auth_allowed', [
            'gw_id' => $session->gateway_id,
            'gateway_id' => $session->network_device_id,
            'network_id' => $session->network_station_id,
            'client_mac' => $session->client_mac,
            'client_ip' => $session->client_ip,
            'session_token_hash' => hash('sha256', $token),
            'decision' => 'authorized',
        ]);

        return true;
    }

    /**
     * Record that the gateway acknowledged an already-authenticated session
     * (WiFiDog /auth stage=login). Never promotes a pending session — the
     * production portal is the only thing allowed to authenticate a session.
     */
    public function recordGatewayAuthorization(CaptiveSession $session, ?string $ip = null): CaptiveSession
    {
        if (! $session->isAuthenticated()) {
            return $session;
        }

        $session->forceFill([
            'authenticated_at' => $session->authenticated_at ?: now(),
            'client_ip' => $ip ?: $session->client_ip,
            'last_seen_at' => now(),
        ])->save();

        return $session;
    }

    /**
     * WiFiDog /auth stage=logout. Deauthorize the client but keep the historical
     * session record for reporting.
     */
    public function disconnect(CaptiveSession $session): CaptiveSession
    {
        $session->forceFill([
            'status' => CaptiveSession::STATUS_DISCONNECTED,
            'last_seen_at' => now(),
        ])->save();

        Log::channel('wifidog')->info('wifidog.captive_session_logged_out', [
            'gw_id' => $session->gateway_id,
            'gateway_id' => $session->network_device_id,
            'network_id' => $session->network_station_id,
            'client_mac' => $session->client_mac,
            'client_ip' => $session->client_ip,
            'logout_at' => $session->last_seen_at?->toIso8601String(),
            'session_token_hash' => hash('sha256', $session->token),
            'decision' => 'logged_out',
        ]);

        return $session;
    }

    /**
     * @param  array<string, mixed>  $extra  Additional query params (e.g. mac, ip, gw_address, gw_port).
     */
    public function portalRedirectUrl(CaptiveSession $session, array $extra = []): string
    {
        $session->loadMissing('company');

        $portalPage = $this->resolvePortalPageUrl();

        $query = [
            'subdomain' => $session->company->subdomain,
            'session' => $session->token,
        ];

        // Let the backend captive portal scope packages to the router the
        // client is connected to.
        if ($session->network_device_id) {
            $query['router'] = $session->network_device_id;
        }

        foreach ($extra as $key => $value) {
            if (filled($value)) {
                $query[$key] = $value;
            }
        }

        $url = $portalPage.'?'.http_build_query($query);

        $this->assertSafePortalRedirectUrl($url);

        return $url;
    }

    /**
     * Build the absolute connect-page URL (no query string).
     *
     * By default this is always {APP_URL}/connect — the Blade captive portal
     * hosted by this backend — so Ruijie never lands on a separate frontend.
     */
    public function resolvePortalPageUrl(): string
    {
        $connectPath = '/'.trim((string) config('captive.portal_connect_path', '/connect'), '/');
        if ($connectPath === '/') {
            $connectPath = '/connect';
        }

        if (config('captive.force_backend_portal', true)) {
            $base = rtrim((string) config('app.url'), '/');

            if ($base === '' || ! preg_match('#^https?://#i', $base)) {
                throw new \RuntimeException(
                    'APP_URL must be an absolute http(s) URL so WiFiDog can redirect to the backend /connect portal.'
                );
            }

            return $base.$connectPath;
        }

        $configured = trim((string) (config('captive.portal_url') ?: config('captive.portal_base_url') ?: ''));
        $configured = rtrim($configured, '/');

        if ($configured === '') {
            $configured = rtrim((string) config('captive.portal_origin', config('app.url')), '/');
        }

        if ($configured === '' || ! preg_match('#^https?://#i', $configured)) {
            throw new \RuntimeException(
                'CAPTIVE_PORTAL_URL must be an absolute http(s) URL to the captive portal (e.g. https://api.waifai.co.tz/connect).'
            );
        }

        $path = parse_url($configured, PHP_URL_PATH) ?: '/';
        $path = rtrim($path, '/') ?: '/';

        // Full connect URL already configured.
        if ($path === $connectPath || str_ends_with($path, $connectPath)) {
            return $configured;
        }

        // Origin-only (or other path) — append connect path.
        return $configured.$connectPath;
    }

    private function assertSafePortalRedirectUrl(string $url): void
    {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';

        if (! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new \RuntimeException('Captive portal redirect must be an absolute http(s) URL.');
        }

        if (str_contains($path, '/api/wifidog') || str_contains($path, '/api/v1/wifidog')) {
            throw new \RuntimeException(
                'Captive portal URL must not point at the WiFiDog API. WiFiDog /login must redirect to /connect on this backend (APP_URL), not /api/wifidog/login. On the Ruijie gateway, AuthServer Path must be /api/wifidog/ (not /api/wifidog/login/).'
            );
        }

        // Relative Location headers resolve against /api/wifidog/login and produce /api/wifidog/login/login.
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            throw new \RuntimeException('Captive portal redirect must be absolute to avoid /api/wifidog/login/login.');
        }
    }

    public function gatewayAuthRedirectUrl(CaptiveSession $session): ?string
    {
        $session->loadMissing('networkDevice');

        if ($session->networkDevice?->gateway_type === NetworkDevice::GATEWAY_MIKROTIK) {
            return url('/gateway/mikrotik/'.$session->token);
        }

        if ($session->networkDevice?->gateway_type === NetworkDevice::GATEWAY_CUDY) {
            return app(\App\Services\Cudy\CudyRouterDriver::class)->gatewayAuthRedirectUrl($session);
        }

        $address = $session->gw_address ?: $session->networkDevice?->lan_ip;
        $port = $session->gw_port
            ?: $session->networkDevice?->wifidog_port
            ?: 2060;

        if (blank($address)) {
            Log::channel('wifidog')->warning('wifidog.gateway_auth_url_missing_address', [
                'captive_session_id' => $session->id,
                'gateway_id' => $session->network_device_id,
                'status' => $session->status,
            ]);

            return null;
        }

        // Persist fallback so later polls / auth redirects stay consistent.
        if (blank($session->gw_address) || blank($session->gw_port)) {
            $session->forceFill([
                'gw_address' => $session->gw_address ?: $address,
                'gw_port' => $session->gw_port ?: $port,
            ])->save();
        }

        // WiFiDog protocol (per the auth-server spec):
        //   http://{gw_address}:{gw_port}/wifidog/auth?token=$token&url=$url
        $query = http_build_query([
            'token' => $session->token,
        ]);

        if (filled($session->requested_url)) {
            $query .= '&url='.rawurlencode($session->requested_url);
        }

        return "http://{$address}:{$port}/wifidog/auth?{$query}";
    }

    /**
     * Safe payload for the frontend captive portal.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(CaptiveSession $session): array
    {
        $session->loadMissing(['company', 'networkDevice', 'networkStation']);

        return [
            'status' => $session->status,
            'expires_at' => $session->expires_at?->toIso8601String(),
            'authenticated_at' => $session->authenticated_at?->toIso8601String(),
            'network' => [
                'name' => $session->networkStation?->name ?? $session->company->name,
                'subdomain' => $session->company->subdomain,
            ],
            'gateway' => [
                'id' => $session->network_device_id,
                'name' => $session->networkDevice?->name,
                'type' => $session->networkDevice?->gateway_type,
            ],
            'client' => [
                'ip' => $session->client_ip,
                'mac' => $session->client_mac,
                'ssid' => $session->ssid,
            ],
            'gateway_auth_url' => $this->gatewayAuthRedirectUrl($session),
        ];
    }

    private function findReusableSession(NetworkDevice $gateway, ?string $mac, ?string $ip): ?CaptiveSession
    {
        $query = CaptiveSession::query()
            ->where('company_id', $gateway->company_id)
            ->where('network_device_id', $gateway->id)
            ->whereIn('status', [
                CaptiveSession::STATUS_PENDING,
                CaptiveSession::STATUS_AUTHENTICATED,
                CaptiveSession::STATUS_DISCONNECTED,
                CaptiveSession::STATUS_EXPIRED,
            ])
            ->where(function ($query): void {
                $query->where('expires_at', '>', now())
                    ->orWhereHas('accessGrant', function ($grant): void {
                        $grant->where('status', 'active')
                            ->where(function ($inner): void {
                                $inner->whereNull('expires_at')->orWhere('expires_at', '>', now());
                            });
                    });
            })
            ->orderByDesc('id');

        if ($mac) {
            $session = (clone $query)->where('client_mac', $mac)->first();
            if ($session) {
                return $session;
            }
        }

        if ($ip && ! $mac) {
            return (clone $query)
                ->whereNull('client_mac')
                ->where('client_ip', $ip)
                ->first();
        }

        return null;
    }

    private function generateToken(): string
    {
        // 16 random bytes => 32 hex characters.
        return Str::lower(bin2hex(random_bytes(16)));
    }

    private function ttlMinutes(): int
    {
        return max(1, (int) config('captive.session_ttl_minutes', 10));
    }

    private function extendAuthenticatedExpiry(NetworkSession $hotspotSession): ?CarbonInterface
    {
        $hotspotSession->loadMissing('accessGrant');
        $grant = $hotspotSession->accessGrant;

        if (! $grant) {
            return now()->addHours(24);
        }

        // Unlimited packages (expires_at = null) never expire on time. The
        // grant's expiry is the only thing allowed to end access.
        return $grant->expires_at;
    }

    private function normalizeMacOptional(string $mac): ?string
    {
        $clean = strtoupper(preg_replace('/[^a-fA-F0-9]/', '', $mac) ?? '');

        if ($clean === '') {
            return null;
        }

        if (strlen($clean) !== 12) {
            throw ValidationException::withMessages([
                'mac' => ['MAC address must be 12 hex digits (e.g. AA:BB:CC:DD:EE:FF).'],
            ]);
        }

        return implode(':', str_split($clean, 2));
    }
}
