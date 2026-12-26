<?php

namespace App\Services\Cudy;

use App\Models\CaptiveSession;
use App\Models\NetworkDevice;
use Illuminate\Support\Facades\Crypt;

/**
 * Minimal RADIUS Access-Request handler for Cudy Manual (CoovaChilli) profile.
 *
 * Evidence that RADIUS is required for Manual auth:
 * - Powerlynx Cudy guide: RADIUS server 1/2 + secret + NAS ID
 * - WiFi SYSTEM Cudy guide: same
 * - CoovaChilli: /logon triggers RADIUS Access-Request before granting access
 *
 * HARDWARE STATUS: packet format follows RFC 2865; not yet verified against
 * AP1300 Outdoor 2.4.4 Access-Request attributes.
 *
 * Run via: php artisan cudy:radius-serve
 */
class CudyRadiusService
{
    public const CODE_ACCESS_REQUEST = 1;

    public const CODE_ACCESS_ACCEPT = 2;

    public const CODE_ACCESS_REJECT = 3;

    public const ATTR_USER_NAME = 1;

    public const ATTR_USER_PASSWORD = 2;

    public const ATTR_CHAP_PASSWORD = 3;

    public const ATTR_NAS_IP_ADDRESS = 4;

    public const ATTR_NAS_IDENTIFIER = 32;

    public const ATTR_CALLING_STATION_ID = 31;

    public const ATTR_CHAP_CHALLENGE = 60;

    public const ATTR_SESSION_TIMEOUT = 27;

    public const ATTR_REPLY_MESSAGE = 18;

    public function __construct(
        private CudyIntegrationLogger $logger,
        private CudyRequestValidator $validator,
    ) {}

    /**
     * Decode and answer one UDP RADIUS datagram.
     *
     * @return string|null binary response packet, or null to drop
     */
    public function handlePacket(string $packet, string $peerIp): ?string
    {
        if (strlen($packet) < 20) {
            return null;
        }

        $code = ord($packet[0]);
        $identifier = ord($packet[1]);
        $length = unpack('n', substr($packet, 2, 2))[1];
        $authenticator = substr($packet, 4, 16);

        if ($code !== self::CODE_ACCESS_REQUEST || $length > strlen($packet)) {
            return null;
        }

        $attributes = $this->parseAttributes(substr($packet, 20, $length - 20));
        $username = (string) ($attributes[self::ATTR_USER_NAME] ?? '');
        $nasId = (string) ($attributes[self::ATTR_NAS_IDENTIFIER] ?? '');
        $callingStation = (string) ($attributes[self::ATTR_CALLING_STATION_ID] ?? '');

        $router = $this->resolveRouter($nasId, $peerIp, $username, $callingStation);

        if (! $router) {
            $this->logger->warning('cudy.radius.unknown_nas', [
                'nas_id' => $nasId,
                'peer_ip' => $peerIp,
                'username_hash' => $username !== '' ? hash('sha256', $username) : null,
            ]);

            return $this->reject($identifier, $authenticator, '', 'Unknown NAS');
        }

        $this->touchRouter($router);

        $secret = $this->radiusSecret($router);

        if ($secret === null) {
            return $this->reject($identifier, $authenticator, '', 'RADIUS secret missing');
        }

        $password = $this->decodeUserPassword(
            (string) ($attributes[self::ATTR_USER_PASSWORD] ?? ''),
            $secret,
            $authenticator,
        );
        $chapPassword = (string) ($attributes[self::ATTR_CHAP_PASSWORD] ?? '');
        $chapChallenge = (string) ($attributes[self::ATTR_CHAP_CHALLENGE] ?? '');

        $session = $this->findAuthorizedSession($router, $username, $callingStation);

        // CoovaChilli after UAM /logon?response= (CHAP) usually sends Access-Request
        // with User-Name and either CHAP-Password or no password attr at all — not PAP
        // User-Password. The one-time username is enough once UAM CHAP succeeded.
        if (! $session) {
            $this->logger->info('cudy.radius.reject', [
                'router_id' => $router->id,
                'nas_id' => $nasId,
                'peer_ip' => $peerIp,
                'username_hash' => $username !== '' ? hash('sha256', $username) : null,
                'has_session' => false,
                'has_password' => filled($password),
                'has_chap' => $chapPassword !== '',
            ]);

            return $this->reject($identifier, $authenticator, $secret, 'Access denied');
        }

        if (filled($password) && ! $this->passwordMatches($session, $password)) {
            $this->logger->info('cudy.radius.reject', [
                'router_id' => $router->id,
                'nas_id' => $nasId,
                'peer_ip' => $peerIp,
                'username_hash' => hash('sha256', $username),
                'has_session' => true,
                'has_password' => true,
                'has_chap' => $chapPassword !== '',
                'reason' => 'pap_mismatch',
            ]);

            return $this->reject($identifier, $authenticator, $secret, 'Access denied');
        }

        if (
            blank($password)
            && $chapPassword !== ''
            && ! $this->chapMatches($session, $chapPassword, $chapChallenge, $authenticator)
        ) {
            // Still accept: chilli already verified UAM CHAP with the UAM secret.
            $this->logger->info('cudy.radius.chap_unverified_accept', [
                'router_id' => $router->id,
                'captive_session_id' => $session->id,
            ]);
        }

        $session->forceFill([
            'router_authorized_at' => $session->router_authorized_at ?: now(),
            'router_last_seen_at' => now(),
            'last_seen_at' => now(),
        ])->save();

        $timeout = $this->sessionTimeoutSeconds($session);

        $this->logger->info('cudy.radius.accept', [
            'router_id' => $router->id,
            'captive_session_id' => $session->id,
            'session_timeout' => $timeout,
        ]);

        return $this->accept($identifier, $authenticator, $secret, $timeout);
    }

    private function resolveRouter(
        string $nasId,
        string $peerIp,
        string $username = '',
        string $callingStation = '',
    ): ?NetworkDevice {
        $query = NetworkDevice::query()
            ->where('type', 'router')
            ->where('gateway_type', NetworkDevice::GATEWAY_CUDY)
            ->where('status', 'active');

        $candidates = collect();

        if ($nasId !== '') {
            $normalized = strtolower(trim($nasId));
            $candidates = (clone $query)
                ->where(function ($inner) use ($nasId, $normalized): void {
                    $inner->whereRaw('LOWER(gateway_id) = ?', [$normalized])
                        ->orWhereRaw('LOWER(router_identity) = ?', [$normalized])
                        ->orWhere('gateway_id', $nasId);
                })
                ->get();
        }

        if ($candidates->isEmpty()) {
            $candidates = (clone $query)
                ->where(function ($inner) use ($peerIp): void {
                    $inner->where('lan_ip', $peerIp)->orWhere('api_host', $peerIp);
                })
                ->get();
        }

        if ($candidates->isEmpty()) {
            return null;
        }

        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        // Duplicate NAS IDs (common default "waifai-cudy") must not steal another
        // company's Access-Request — pick the router that owns this username/MAC.
        foreach ($candidates as $router) {
            if ($this->findAuthorizedSession($router, $username, $callingStation)) {
                return $router;
            }
        }

        return $candidates
            ->sortByDesc(fn (NetworkDevice $router) => $router->last_seen_at?->getTimestamp() ?? 0)
            ->first();
    }

    private function findAuthorizedSession(NetworkDevice $router, string $username, string $callingStation): ?CaptiveSession
    {
        $session = CaptiveSession::query()
            ->with('accessGrant')
            ->where('network_device_id', $router->id)
            ->where('status', CaptiveSession::STATUS_AUTHENTICATED)
            ->when($username !== '', fn ($q) => $q->where('mikrotik_username', $username))
            ->latest('id')
            ->first();

        if ($session && $session->accessGrant?->isUsable()) {
            return $session;
        }

        $mac = $this->validator->normalizeMac($callingStation);

        if ($mac === null) {
            return null;
        }

        $byMac = CaptiveSession::query()
            ->with('accessGrant')
            ->where('network_device_id', $router->id)
            ->where('client_mac', $mac)
            ->where('status', CaptiveSession::STATUS_AUTHENTICATED)
            ->latest('id')
            ->first();

        return ($byMac && $byMac->accessGrant?->isUsable()) ? $byMac : null;
    }

    private function passwordMatches(CaptiveSession $session, string $password): bool
    {
        if (blank($session->mikrotik_password)) {
            return false;
        }

        try {
            return hash_equals(Crypt::decryptString($session->mikrotik_password), $password);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * RFC 2865 CHAP-Password: 1-byte id + 16-byte MD5(id || password || challenge).
     */
    private function chapMatches(
        CaptiveSession $session,
        string $chapPassword,
        string $chapChallenge,
        string $requestAuthenticator,
    ): bool {
        if (strlen($chapPassword) !== 17 || blank($session->mikrotik_password)) {
            return false;
        }

        try {
            $plain = Crypt::decryptString($session->mikrotik_password);
        } catch (\Throwable) {
            return false;
        }

        $id = $chapPassword[0];
        $response = substr($chapPassword, 1);
        $challenge = $chapChallenge !== '' ? $chapChallenge : $requestAuthenticator;
        $expected = md5($id.$plain.$challenge, true);

        return hash_equals($expected, $response);
    }

    private function sessionTimeoutSeconds(CaptiveSession $session): int
    {
        $expires = $session->accessGrant?->expires_at;

        if (! $expires) {
            return max(60, (int) config('cudy.session_lease_seconds', 3600));
        }

        return max(60, $expires->getTimestamp() - time());
    }

    private function radiusSecret(NetworkDevice $router): ?string
    {
        if (blank($router->callback_secret)) {
            return null;
        }

        try {
            return Crypt::decryptString((string) $router->callback_secret);
        } catch (\Throwable) {
            return null;
        }
    }

    private function touchRouter(NetworkDevice $router): void
    {
        $router->forceFill(['last_seen_at' => now()])->save();
    }

    /**
     * @return array<int, string>
     */
    private function parseAttributes(string $data): array
    {
        $attrs = [];
        $offset = 0;
        $len = strlen($data);

        while ($offset + 2 <= $len) {
            $type = ord($data[$offset]);
            $size = ord($data[$offset + 1]);

            if ($size < 2 || $offset + $size > $len) {
                break;
            }

            $attrs[$type] = substr($data, $offset + 2, $size - 2);
            $offset += $size;
        }

        return $attrs;
    }

    private function decodeUserPassword(string $encoded, string $secret, string $authenticator): string
    {
        if ($encoded === '' || strlen($encoded) % 16 !== 0) {
            return '';
        }

        $password = '';
        $hash = $authenticator;
        $blocks = str_split($encoded, 16);

        foreach ($blocks as $block) {
            $b = md5($secret.$hash, true);
            $plain = $block ^ $b;
            $password .= $plain;
            $hash = $block;
        }

        return rtrim($password, "\0");
    }

    private function accept(int $identifier, string $requestAuth, string $secret, int $timeout): string
    {
        $attrs = $this->attr(self::ATTR_SESSION_TIMEOUT, pack('N', $timeout))
            .$this->attr(self::ATTR_REPLY_MESSAGE, 'WaiFai access granted');

        return $this->packResponse(self::CODE_ACCESS_ACCEPT, $identifier, $requestAuth, $secret, $attrs);
    }

    private function reject(int $identifier, string $requestAuth, string $secret, string $message): string
    {
        $attrs = $this->attr(self::ATTR_REPLY_MESSAGE, $message);

        return $this->packResponse(self::CODE_ACCESS_REJECT, $identifier, $requestAuth, $secret ?: 'x', $attrs);
    }

    private function attr(int $type, string $value): string
    {
        $len = 2 + strlen($value);

        return chr($type).chr($len).$value;
    }

    private function packResponse(int $code, int $identifier, string $requestAuth, string $secret, string $attrs): string
    {
        $length = 20 + strlen($attrs);
        $header = chr($code).chr($identifier).pack('n', $length);
        // RFC 2865 Response Authenticator:
        // MD5(Code+ID+Length+RequestAuth+Attributes+Secret)
        $responseAuth = md5($header.$requestAuth.$attrs.$secret, true);

        return $header.$responseAuth.$attrs;
    }
}
