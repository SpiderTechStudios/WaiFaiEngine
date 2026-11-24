<?php

namespace App\Services\Cudy;

use Illuminate\Validation\ValidationException;

class CudyRequestValidator
{
    /**
     * @param  array<string, mixed>  $parsed
     * @return array{
     *     client_mac: string,
     *     client_ip: ?string,
     *     ap_mac: ?string,
     *     nas_id: ?string,
     *     session_id: ?string,
     *     challenge: ?string,
     *     res: ?string,
     *     uam_ip: ?string,
     *     uam_port: ?int,
     *     ssid: ?string,
     *     orig_url: ?string,
     *     login_url: ?string
     * }
     */
    public function validatePortalPayload(array $parsed): array
    {
        $mac = $this->normalizeMac($parsed['client_mac'] ?? null);

        if ($mac === null) {
            throw ValidationException::withMessages([
                'mac' => ['A valid client MAC address is required.'],
            ]);
        }

        $ip = $this->validateIp($parsed['client_ip'] ?? null);
        $apMac = $this->normalizeMac($parsed['ap_mac'] ?? null);
        $uamIp = $this->validateIp($parsed['uam_ip'] ?? null, allowHost: false);

        if (filled($parsed['uam_ip'] ?? null) && $uamIp === null) {
            // uamip may be a hostname on some firmwares; keep the raw string when
            // it is a safe hostname, otherwise reject clearly-bad values.
            $candidate = trim((string) $parsed['uam_ip']);
            if ($this->isSafeHostname($candidate)) {
                $uamIp = $candidate;
            } else {
                throw ValidationException::withMessages([
                    'uam_ip' => ['The gateway UAM address is invalid.'],
                ]);
            }
        }

        $challenge = $this->nullableString($parsed['challenge'] ?? null, 128);
        if ($challenge !== null && ! preg_match('/^[a-fA-F0-9]+$/', $challenge)) {
            throw ValidationException::withMessages([
                'challenge' => ['The UAM challenge is invalid.'],
            ]);
        }

        return [
            'client_mac' => $mac,
            'client_ip' => $ip,
            'ap_mac' => $apMac,
            'nas_id' => $this->nullableString($parsed['nas_id'] ?? null, 100),
            'session_id' => $this->nullableString($parsed['session_id'] ?? null, 128),
            'challenge' => $challenge !== null ? strtolower($challenge) : null,
            'res' => $this->nullableString($parsed['res'] ?? null, 32),
            'uam_ip' => $uamIp,
            'uam_port' => $parsed['uam_port'] ?? null,
            'ssid' => $this->nullableString($parsed['ssid'] ?? null, 255),
            'orig_url' => $this->safeRedirectUrl($parsed['orig_url'] ?? null),
            'login_url' => $this->safeRedirectUrl($parsed['login_url'] ?? null),
        ];
    }

    public function normalizeMac(?string $mac): ?string
    {
        if ($mac === null || trim($mac) === '') {
            return null;
        }

        $hex = strtolower(preg_replace('/[^a-fA-F0-9]/', '', $mac) ?? '');

        if (strlen($hex) !== 12) {
            return null;
        }

        return implode(':', str_split($hex, 2));
    }

    public function validateIp(mixed $ip, bool $allowHost = false): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        $value = trim((string) $ip);

        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return $value;
        }

        if ($allowHost && $this->isSafeHostname($value)) {
            return $value;
        }

        throw ValidationException::withMessages([
            'ip' => ['The client IP address is invalid.'],
        ]);
    }

    private function isSafeHostname(string $host): bool
    {
        $host = strtolower(trim($host));

        if ($host === '' || strlen($host) > 255) {
            return false;
        }

        if (str_contains($host, '/') || str_contains($host, ' ') || str_contains($host, '\\')) {
            return false;
        }

        return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?$/i', $host);
    }

    private function nullableString(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, $max);
    }

    private function safeRedirectUrl(mixed $url): ?string
    {
        if ($url === null || trim((string) $url) === '') {
            return null;
        }

        $value = trim((string) $url);

        if (strlen($value) > 2048) {
            return null;
        }

        // Block javascript:/data: and other dangerous schemes.
        if (preg_match('#^(javascript|data|vbscript):#i', $value)) {
            return null;
        }

        if (str_starts_with($value, '/') && ! str_starts_with($value, '//')) {
            return $value;
        }

        $parts = parse_url($value);

        if ($parts === false || ! isset($parts['scheme'])) {
            return null;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return $value;
    }
}
