<?php

namespace App\Services\Cudy;

use App\Contracts\RouterIntegrationInterface;
use App\Models\CaptiveSession;
use App\Models\NetworkDevice;

class CudyRouterDriver implements RouterIntegrationInterface
{
    public function __construct(
        private CudyProtocolAdapter $protocol,
        private CudyIntegrationLogger $logger,
    ) {}

    public function vendor(): string
    {
        return NetworkDevice::GATEWAY_CUDY;
    }

    public function capabilities(): array
    {
        return [
            'external_portal_entry',
            'captive_session',
            'manual_uam_profile',
            // Provisional — listed for operators, not claimed as verified:
            'radius_auth_pending_verification',
            'coa_disconnect_pending_verification',
        ];
    }

    public function supports(NetworkDevice $router): bool
    {
        return $router->gateway_type === NetworkDevice::GATEWAY_CUDY
            && (bool) config('cudy.enabled', true);
    }

    public function gatewayAuthRedirectUrl(CaptiveSession $session): ?string
    {
        $session->loadMissing('networkDevice');

        if (! $session->networkDevice || ! $this->supports($session->networkDevice)) {
            return null;
        }

        $mode = (string) config('cudy.authorization_mode', 'none');

        if ($mode !== 'http') {
            return null;
        }

        $uamIp = $session->gw_address ?: $session->networkDevice->lan_ip;
        $uamPort = $session->gw_port ?: (int) config('cudy.uam_port', 3990);

        return $this->protocol->buildAuthorizeUrl([
            'uam_ip' => $uamIp,
            'uam_port' => (string) $uamPort,
            'mac' => $session->client_mac,
            'ip' => $session->client_ip,
            'token' => $session->token,
            'username' => $session->token,
            'password' => $session->token,
            'orig_url' => $session->requested_url,
        ]);
    }

    public function revoke(CaptiveSession $session): array
    {
        $session->loadMissing('networkDevice');
        $router = $session->networkDevice;

        if (! $router || ! $this->supports($router)) {
            return [
                'gateway_type' => NetworkDevice::GATEWAY_CUDY,
                'revoked' => false,
                'reason' => 'unsupported_or_missing_router',
            ];
        }

        // CoA is documented as a Manual-profile setting (port 3799) by third-
        // party Cudy Manual guides, but AP1300 Outdoor acceptance of inbound
        // Disconnect-Request is unverified. Never report success without proof.
        if (! (bool) config('cudy.coa_enabled', false)) {
            $this->logger->info('cudy.revoke.skipped_unverified_coa', [
                'captive_session_id' => $session->id,
                'router_id' => $router->id,
            ]);

            return [
                'gateway_type' => NetworkDevice::GATEWAY_CUDY,
                'revoked' => false,
                'reason' => 'coa_not_verified',
                'message' => 'Session expired in WaiFai. Live disconnect via RADIUS CoA is disabled until hardware verification (CUDY_COA_ENABLED).',
            ];
        }

        $host = $session->gw_address ?: $router->lan_ip;
        $port = (int) config('cudy.coa_port', 3799);

        if (blank($host)) {
            return [
                'gateway_type' => NetworkDevice::GATEWAY_CUDY,
                'revoked' => false,
                'reason' => 'missing_gateway_address',
            ];
        }

        // Placeholder probe only — real CoA is UDP RADIUS, not HTTP.
        // Kept behind the feature flag so operators can experiment safely.
        $this->logger->warning('cudy.revoke.coa_flag_enabled_but_udp_not_implemented', [
            'captive_session_id' => $session->id,
            'router_id' => $router->id,
            'host' => $host,
            'port' => $port,
        ]);

        return [
            'gateway_type' => NetworkDevice::GATEWAY_CUDY,
            'revoked' => false,
            'reason' => 'coa_udp_not_implemented',
            'message' => 'CUDY_COA_ENABLED is true, but UDP RADIUS CoA has not been implemented pending hardware packet captures.',
            'result' => [
                'host' => $host,
                'port' => $port,
            ],
        ];
    }

    /**
     * Lightweight reachability check of the router's LAN/API address.
     *
     * @return array<string, mixed>
     */
    public function health(NetworkDevice $router): array
    {
        $host = $router->lan_ip ?: $router->api_host;

        if (blank($host)) {
            return [
                'gateway_type' => $this->vendor(),
                'reachable' => false,
                'message' => 'No LAN IP is configured for this Cudy device.',
                'protocol_verified' => false,
            ];
        }

        $port = (int) ($router->api_port ?: 80);
        $started = microtime(true);
        $connection = @fsockopen((string) $host, $port, $errno, $errstr, 3);
        $latency = (int) round((microtime(true) - $started) * 1000);

        if ($connection === false) {
            return [
                'gateway_type' => $this->vendor(),
                'reachable' => false,
                'latency_ms' => $latency,
                'host' => $host,
                'port' => $port,
                'message' => trim((string) ($errstr ?: 'Connection failed').' ('.$errno.')'),
                'protocol_verified' => false,
            ];
        }

        fclose($connection);

        return [
            'gateway_type' => $this->vendor(),
            'reachable' => true,
            'latency_ms' => $latency,
            'host' => $host,
            'port' => $port,
            'message' => 'Cudy address is reachable on TCP '.$port.'. Captive/RADIUS protocol verification is still pending.',
            'protocol_verified' => false,
            'authorization_mode' => (string) config('cudy.authorization_mode'),
            'coa_enabled' => (bool) config('cudy.coa_enabled'),
        ];
    }
}
