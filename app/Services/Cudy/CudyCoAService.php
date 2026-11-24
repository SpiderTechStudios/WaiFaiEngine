<?php

namespace App\Services\Cudy;

use App\Models\CaptiveSession;

/**
 * RADIUS Disconnect-Request / CoA sender for Cudy Manual CoA Port.
 *
 * Evidence: Cudy Manual UI exposes CoA Port (default 3799); Powerlynx sets 3799.
 * Acceptance of Disconnect-Request by AP1300 Outdoor is NOT hardware-verified.
 */
class CudyCoAService
{
    public function __construct(private CudyIntegrationLogger $logger) {}

    /**
     * @return array{sent: bool, revoked: bool, reason: string, detail?: array<string, mixed>}
     */
    public function disconnect(CaptiveSession $session): array
    {
        if (! (bool) config('cudy.coa_enabled', false)) {
            return [
                'sent' => false,
                'revoked' => false,
                'reason' => 'coa_not_verified',
            ];
        }

        $session->loadMissing('networkDevice');
        $router = $session->networkDevice;
        $host = $session->gw_address ?: $router?->lan_ip;
        $port = (int) config('cudy.coa_port', 3799);

        if (blank($host) || ! $router) {
            return [
                'sent' => false,
                'revoked' => false,
                'reason' => 'missing_gateway_address',
            ];
        }

        // UDP Disconnect-Request is intentionally not claimed as successful
        // until a capture proves AP1300 Outdoor accepts it.
        $this->logger->warning('cudy.coa.disconnect_not_implemented_pending_hardware', [
            'captive_session_id' => $session->id,
            'router_id' => $router->id,
            'host' => $host,
            'port' => $port,
        ]);

        return [
            'sent' => false,
            'revoked' => false,
            'reason' => 'coa_udp_pending_hardware_capture',
            'detail' => [
                'host' => $host,
                'port' => $port,
                'message' => 'CoA Port is configured on the device UI, but WaiFai will not claim a live disconnect until Disconnect-Request is verified on AP1300 Outdoor 2.4.4.',
            ],
        ];
    }
}
