<?php

namespace App\Services\Cudy;

use App\Contracts\RouterIntegrationInterface;
use App\Models\CaptiveSession;
use App\Models\NetworkDevice;
use Illuminate\Support\Facades\Crypt;

class CudyRouterDriver implements RouterIntegrationInterface
{
    public function __construct(
        private CudyProtocolAdapter $protocol,
        private CudyResponseBuilder $responses,
        private CudyCoAService $coa,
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
            'coovachilli_uam_logon',
            'radius_access_accept_server',
            // Pending hardware verification:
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
        $session->loadMissing(['networkDevice', 'accessGrant']);

        if (! $session->networkDevice || ! $this->supports($session->networkDevice)) {
            return null;
        }

        $mode = (string) config('cudy.authorization_mode', 'uam_logon');

        if ($mode === 'uam_logon') {
            // Returning / post-fail chilli redirects land on /connect with an
            // already-authenticated session. Rebuild /logon with the latest
            // challenge so the client is not stuck on the overlay.
            if ($session->status !== CaptiveSession::STATUS_AUTHENTICATED) {
                return null;
            }

            if (! $session->accessGrant?->isUsable()) {
                return null;
            }

            $secret = $this->uamSecret($session->networkDevice);

            return $secret ? $this->responses->provisionAndBuildLogonUrl($session, $secret) : null;
        }

        if ($mode !== 'http') {
            return null;
        }

        $template = trim((string) config('cudy.authorize_url_template', ''));

        if ($template === '') {
            return null;
        }

        $uamIp = $session->gw_address ?: $session->networkDevice->lan_ip;
        $uamPort = $session->gw_port ?: (int) config('cudy.uam_port', 3990);

        return strtr($template, [
            '{uam_ip}' => rawurlencode((string) $uamIp),
            '{uam_port}' => rawurlencode((string) $uamPort),
            '{mac}' => rawurlencode((string) $session->client_mac),
            '{ip}' => rawurlencode((string) $session->client_ip),
            '{token}' => rawurlencode((string) $session->token),
            '{username}' => rawurlencode((string) ($session->mikrotik_username ?: $session->token)),
            '{password}' => rawurlencode((string) $session->token),
            '{orig_url}' => rawurlencode((string) $session->requested_url),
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

        $result = $this->coa->disconnect($session);

        return [
            'gateway_type' => NetworkDevice::GATEWAY_CUDY,
            'revoked' => $result['revoked'],
            'reason' => $result['reason'],
            'message' => $result['detail']['message'] ?? 'Session expired in WaiFai. Live CoA disconnect is not claimed without hardware verification.',
            'result' => $result,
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

    private function uamSecret(NetworkDevice $router): ?string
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
}
