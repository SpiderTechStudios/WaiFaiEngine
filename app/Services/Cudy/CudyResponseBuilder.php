<?php

namespace App\Services\Cudy;

use App\Models\CaptiveSession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Builds the post-payment browser redirect into the Cudy/CoovaChilli UAM logon.
 */
class CudyResponseBuilder
{
    public function __construct(
        private CudyUamCrypto $crypto,
        private CudyIntegrationLogger $logger,
    ) {}

    /**
     * Provision one-time credentials and return the chilli /logon URL.
     *
     * Credentials are stored on the captive session (mikrotik_* columns are
     * reused as generic gateway username/password for non-MikroTik vendors —
     * Cudy sessions never hit MikroTik provision).
     */
    public function provisionAndBuildLogonUrl(CaptiveSession $session, string $uamSecret): ?string
    {
        $session->loadMissing(['accessGrant', 'networkDevice']);

        $uamIp = $session->gw_address ?: $session->networkDevice?->lan_ip;
        $uamPort = (int) ($session->gw_port ?: config('cudy.uam_port', 3990));
        $challenge = $this->challengeFor($session);

        if (blank($uamIp) || blank($challenge) || blank($uamSecret)) {
            $this->logger->warning('cudy.uam.logon_missing_inputs', [
                'captive_session_id' => $session->id,
                'has_uam_ip' => filled($uamIp),
                'has_challenge' => filled($challenge),
                'has_secret' => filled($uamSecret),
            ]);

            return null;
        }

        $username = $session->mikrotik_username ?: ('wf'.Str::lower(Str::random(10)));
        $password = filled($session->mikrotik_password)
            ? $this->decryptPassword($session->mikrotik_password)
            : Str::random(16);

        $session->forceFill([
            'mikrotik_username' => $username,
            'mikrotik_password' => Crypt::encryptString($password),
            'mikrotik_provisioned_at' => now(),
        ])->save();

        $method = (string) config('cudy.uam_logon_method', 'chap');

        try {
            $url = $this->crypto->buildLogonUrl(
                uamIp: (string) $uamIp,
                uamPort: $uamPort,
                username: $username,
                password: $password,
                challengeHex: $challenge,
                uamSecret: $uamSecret,
                method: $method === 'pap' ? 'pap' : 'chap',
                userUrl: $session->requested_url,
            );
        } catch (\InvalidArgumentException $e) {
            $this->logger->warning('cudy.uam.logon_build_failed', [
                'captive_session_id' => $session->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $this->logger->info('cudy.uam.logon_built', [
            'captive_session_id' => $session->id,
            'uam_ip' => $uamIp,
            'uam_port' => $uamPort,
            'method' => $method,
        ]);

        return $url;
    }

    public function rememberChallenge(CaptiveSession $session, ?string $challenge): void
    {
        if (blank($challenge)) {
            return;
        }

        Cache::put($this->challengeKey($session->token), strtolower(trim($challenge)), now()->addMinutes(60));

        // Persist opaque session id / challenge hint on the row for recovery.
        if (blank($session->router_active_id)) {
            $session->forceFill([
                'router_active_id' => mb_substr(strtolower(trim($challenge)), 0, 64),
            ])->save();
        }
    }

    public function challengeFor(CaptiveSession $session): ?string
    {
        $cached = Cache::get($this->challengeKey($session->token));

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        // Fallback: router_active_id may hold the challenge if that is all chilli sent.
        $fallback = $session->router_active_id;

        return filled($fallback) ? (string) $fallback : null;
    }

    private function challengeKey(string $token): string
    {
        return 'cudy:uam:challenge:'.$token;
    }

    private function decryptPassword(?string $stored): string
    {
        if (blank($stored)) {
            return Str::random(16);
        }

        try {
            return Crypt::decryptString($stored);
        } catch (\Throwable) {
            return Str::random(16);
        }
    }
}
