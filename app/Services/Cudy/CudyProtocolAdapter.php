<?php

namespace App\Services\Cudy;

/**
 * Boundary between Cudy Manual (CoovaChilli-style) redirects and WaiFai fields.
 *
 * Evidence that Manual ≡ CoovaChilli field set:
 * - Cudy emulator: /cgi-bin/luci/admin/services/coovachilli
 * - Powerlynx + WiFi SYSTEM Manual guides (UAM Server, UAM Secret, RADIUS, CoA 3799)
 * - CoovaChilli hotspotlogin.cgi redirect parameters
 *
 * HARDWARE STATUS: parameter names below are CoovaChilli-standard. Capture the
 * first AP1300 Outdoor redirect and set CUDY_QUERY_ALIASES if firmware differs.
 */
class CudyProtocolAdapter
{
    public function __construct(private CudyIntegrationLogger $logger) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{
     *     res: ?string,
     *     client_mac: ?string,
     *     client_ip: ?string,
     *     ap_mac: ?string,
     *     nas_id: ?string,
     *     session_id: ?string,
     *     challenge: ?string,
     *     md: ?string,
     *     uam_ip: ?string,
     *     uam_port: ?int,
     *     ssid: ?string,
     *     orig_url: ?string,
     *     login_url: ?string,
     *     raw: array<string, mixed>,
     *     protocol_version: string,
     *     protocol_family: string,
     *     verified_on_hardware: bool
     * }
     */
    public function parsePortalRequest(array $query): array
    {
        $aliases = (array) config('cudy.query_aliases', []);

        $parsed = [
            'res' => $this->first($query, $aliases['res'] ?? ['res']),
            'client_mac' => $this->first($query, $aliases['client_mac'] ?? ['mac']),
            'client_ip' => $this->first($query, $aliases['client_ip'] ?? ['ip']),
            'ap_mac' => $this->first($query, $aliases['ap_mac'] ?? ['called', 'ap_mac']),
            'nas_id' => $this->first($query, $aliases['nas_id'] ?? ['nasid']),
            'session_id' => $this->first($query, $aliases['session_id'] ?? ['sessionid']),
            'challenge' => $this->first($query, $aliases['challenge'] ?? ['challenge']),
            'md' => $this->first($query, $aliases['md'] ?? ['md']),
            'uam_ip' => $this->first($query, $aliases['uam_ip'] ?? ['uamip']),
            'uam_port' => $this->firstInt($query, $aliases['uam_port'] ?? ['uamport']),
            'ssid' => $this->first($query, $aliases['ssid'] ?? ['ssid']),
            'orig_url' => $this->first($query, $aliases['orig_url'] ?? ['userurl', 'url']),
            'login_url' => $this->first($query, $aliases['login_url'] ?? ['login_url']),
            'raw' => $this->safeRaw($query),
            'protocol_version' => (string) config('cudy.protocol_version', 'coovachilli-manual'),
            'protocol_family' => 'coovachilli-uam-radius',
            'verified_on_hardware' => (bool) config('cudy.protocol_verified', false),
        ];

        $this->logger->info('cudy.protocol.parsed', [
            'res' => $parsed['res'],
            'has_mac' => filled($parsed['client_mac']),
            'has_ip' => filled($parsed['client_ip']),
            'has_challenge' => filled($parsed['challenge']),
            'has_uam_ip' => filled($parsed['uam_ip']),
            'protocol_family' => $parsed['protocol_family'],
            'verified_on_hardware' => $parsed['verified_on_hardware'],
        ]);

        return $parsed;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $keys
     */
    private function first(array $query, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $query)) {
                continue;
            }

            $value = trim((string) $query[$key]);

            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $keys
     */
    private function firstInt(array $query, array $keys): ?int
    {
        $value = $this->first($query, $keys);

        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        $port = (int) $value;

        return ($port >= 1 && $port <= 65535) ? $port : null;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function safeRaw(array $query): array
    {
        $blocked = ['password', 'passwd', 'secret', 'uamsecret', 'chap', 'challenge_response'];
        $safe = [];

        foreach ($query as $key => $value) {
            if (in_array(strtolower((string) $key), $blocked, true)) {
                continue;
            }

            if (is_scalar($value) || $value === null) {
                $safe[(string) $key] = $value;
            }
        }

        return $safe;
    }
}
