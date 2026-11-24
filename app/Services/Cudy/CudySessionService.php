<?php

namespace App\Services\Cudy;

use App\Models\CaptiveSession;
use App\Models\NetworkDevice;
use App\Services\CaptiveSessionService;

/**
 * Thin adapter around CaptiveSessionService for Cudy devices.
 * Does not duplicate payment / voucher / grant business logic.
 */
class CudySessionService
{
    public function __construct(
        private CaptiveSessionService $captiveSessions,
        private CudyIntegrationLogger $logger,
    ) {}

    /**
     * @param  array{
     *     client_mac: string,
     *     client_ip: ?string,
     *     uam_ip: ?string,
     *     uam_port: ?int,
     *     ssid: ?string,
     *     orig_url: ?string,
     *     session_id: ?string
     * }  $client
     */
    public function openPortalSession(NetworkDevice $router, array $client): CaptiveSession
    {
        $session = $this->captiveSessions->resolveOrCreate($router, [
            'mac' => $client['client_mac'],
            'ip' => $client['client_ip'],
            'ssid' => $client['ssid'] ?? null,
            'gw_address' => $client['uam_ip'] ?? $router->lan_ip,
            'gw_port' => $client['uam_port']
                ?? (int) config('cudy.uam_port', 3990),
            'url' => $client['orig_url'] ?? null,
        ]);

        // Preserve the device-side session challenge/id when supplied, without
        // inventing a new column — mikrotik_username is MikroTik-only, so we
        // stash Cudy sessionid in router_active_id (generic opaque id).
        if (filled($client['session_id'] ?? null) && blank($session->router_active_id)) {
            $session->forceFill([
                'router_active_id' => mb_substr((string) $client['session_id'], 0, 100),
            ])->save();
        }

        $this->logger->info('cudy.session.opened', [
            'router_id' => $router->id,
            'captive_session_id' => $session->id,
            'client_mac' => $session->client_mac,
            'status' => $session->status,
        ]);

        return $session;
    }

    public function publicStatus(CaptiveSession $session): array
    {
        $session->markExpiredIfNeeded();
        $session->loadMissing(['accessGrant', 'networkDevice', 'company']);

        $grant = $session->accessGrant;
        $usable = $grant && method_exists($grant, 'isUsable') ? $grant->isUsable() : false;

        return [
            'token' => $session->token,
            'status' => $session->status,
            'authenticated' => $session->status === CaptiveSession::STATUS_AUTHENTICATED && $usable,
            'client_mac' => $session->client_mac,
            'client_ip' => $session->client_ip,
            'router_id' => $session->network_device_id,
            'gateway_type' => $session->networkDevice?->gateway_type,
            'expires_at' => $session->expires_at?->toIso8601String(),
            'grant_expires_at' => $grant?->expires_at?->toIso8601String(),
            'authorization_mode' => (string) config('cudy.authorization_mode'),
            'gateway_authorized' => $session->router_authorized_at !== null,
            'protocol_verified' => false,
        ];
    }

    public function portalRedirectUrl(CaptiveSession $session): string
    {
        return $this->captiveSessions->portalRedirectUrl($session);
    }

    public function markGatewayAuthorized(CaptiveSession $session): CaptiveSession
    {
        if ($session->router_authorized_at === null) {
            $session->forceFill([
                'router_authorized_at' => now(),
                'router_last_seen_at' => now(),
                'last_seen_at' => now(),
            ])->save();
        }

        return $session->fresh();
    }
}
