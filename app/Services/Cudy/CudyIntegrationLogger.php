<?php

namespace App\Services\Cudy;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * Isolates Cudy log traffic. Never logs raw RADIUS secrets or portal keys.
 */
class CudyIntegrationLogger
{
    public function channel(): LoggerInterface
    {
        return Log::channel('cudy');
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->channel()->info($message, $this->scrub($context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->channel()->warning($message, $this->scrub($context));
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->channel()->error($message, $this->scrub($context));
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function scrub(array $context): array
    {
        foreach (['portal_key', 'key', 'secret', 'radius_secret', 'callback_secret', 'password', 'token'] as $sensitive) {
            if (isset($context[$sensitive]) && is_string($context[$sensitive]) && $context[$sensitive] !== '') {
                $context[$sensitive] = hash('sha256', $context[$sensitive]);
                $context[$sensitive.'_hashed'] = true;
            }
        }

        if (isset($context['session_token']) && is_string($context['session_token'])) {
            $context['session_token_hash'] = hash('sha256', $context['session_token']);
            unset($context['session_token']);
        }

        return $context;
    }
}
