<?php

namespace App\Services\Cudy;

/**
 * Boundary between Cudy device redirects and WaiFai canonical fields.
 *
 * IMPORTANT: Query alias defaults are provisional (CoovaChilli-style Manual
 * UAM). They are not proof of AP1300 Outdoor firmware behaviour. Hardware
 * capture must confirm or replace them via config('cudy.query_aliases').
 */
class CudyProtocolAdapter
{
    public function __construct(private CudyIntegrationLogger $logger) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{
     *     client_mac: ?string,
     *     client_ip: ?string,
     *     ap_mac: ?string,
     *     nas_id: ?string,
     *     session_id: ?string,
     *     uam_ip: ?string,
     *     uam_port: ?int,
     *     ssid: ?string,
     *     orig_url: ?string,
     *     login_url: ?string,
     *     raw: array<string, mixed>,
     *     protocol_version: string,
     *     verified: bool
     * }
     */
    public function parsePortalRequest(array $query): array
    {
        $aliases = (array) config('cudy.query_aliases', []);

        $parsed = [
            'client_mac' => $this->first($query, $aliases['client_mac'] ?? ['mac']),
            'client_ip' => $this->first($query, $aliases['client_ip'] ?? ['ip']),
            'ap_mac' => $this->first($query, $aliases['ap_mac'] ?? ['ap_mac']),
            'nas_id' => $this->first($query, $aliases['nas_id'] ?? ['nasid']),
            'session_id' => $this->first($query, $aliases['session_id'] ?? ['sessionid']),
            'uam_ip' => $this->first($query, $aliases['uam_ip'] ?? ['uamip']),
            'uam_port' => $this->firstInt($query, $aliases['uam_port'] ?? ['uamport']),
            'ssid' => $this->first($query, $aliases['ssid'] ?? ['ssid']),
            'orig_url' => $this->first($query, $aliases['orig_url'] ?? ['userurl', 'url']),
            'login_url' => $this->first($query, $aliases['login_url'] ?? ['login_url']),
            'raw' => $this->safeRaw($query),
            'protocol_version' => (string) config('cudy.protocol_version', 'manual-uam-provisional'),
            // Always false until a hardware verification run flips a config flag.
            'verified' => false,
        ];

        $this->logger->info('cudy.protocol.parsed', [
            'has_mac' => filled($parsed['client_mac']),
            'has_ip' => filled($parsed['client_ip']),
            'has_nas_id' => filled($parsed['nas_id']),
            'has_uam_ip' => filled($parsed['uam_ip']),
            'protocol_version' => $parsed['protocol_version'],
        ]);

        return $parsed;
    }

    /**
     * Build a device authorize URL from the configured template.
     * Returns null when the template is empty or authorization_mode is not http.
     *
     * @param  array<string, string|null>  $tokens
     */
    public function buildAuthorizeUrl(array $tokens): ?string
    {
        if ((string) config('cudy.authorization_mode') !== 'http') {
            return null;
        }

        $template = trim((string) config('cudy.authorize_url_template', ''));

        if ($template === '') {
            return null;
        }

        $replacements = [];
        foreach ($tokens as $key => $value) {
            $replacements['{'.$key.'}'] = rawurlencode((string) ($value ?? ''));
        }

        return strtr($template, $replacements);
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
        $blocked = ['password', 'passwd', 'secret', 'md', 'chap', 'challenge_response'];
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
