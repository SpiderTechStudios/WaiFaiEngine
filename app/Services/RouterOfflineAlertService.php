<?php

namespace App\Services;

use App\Models\NetworkDevice;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class RouterOfflineAlertService
{
    public const OFFLINE_AFTER_MINUTES = 15;

    public function __construct(private SmsService $smsService) {}

    public function checkAndNotify(): int
    {
        $notified = 0;

        NetworkDevice::query()
            ->where('type', 'router')
            ->whereNotNull('last_seen_at')
            ->where('status', '!=', 'inactive')
            ->with(['company.creator', 'company.memberships.role', 'company.memberships.user'])
            ->orderBy('id')
            ->chunkById(100, function ($routers) use (&$notified) {
                foreach ($routers as $router) {
                    $this->processRouter($router, $notified);
                }
            });

        return $notified;
    }

    private function processRouter(NetworkDevice $router, int &$notified): void
    {
        $thresholdMinutes = $this->offlineAfterMinutes($router);
        $cutoff = now()->subMinutes($thresholdMinutes);

        if (
            $router->offline_notified_at !== null
            && $router->last_seen_at->gt($router->offline_notified_at)
        ) {
            $router->forceFill(['offline_notified_at' => null])->save();
        }

        if ($router->last_seen_at->gt($cutoff)) {
            return;
        }

        if ($router->offline_notified_at !== null) {
            return;
        }

        $owner = $this->resolveOwner($router);

        if (! $owner) {
            Log::warning('router_offline_owner_missing', [
                'router_id' => $router->id,
                'company_id' => $router->company_id,
            ]);

            return;
        }

        $recipient = filled($owner->phone)
            ? (string) $owner->phone
            : (string) ($router->company?->phone ?? '');

        if ($recipient === '') {
            Log::warning('router_offline_phone_missing', [
                'router_id' => $router->id,
                'company_id' => $router->company_id,
                'user_id' => $owner->id,
            ]);

            return;
        }

        $message = sprintf(
            'Hello %s, your router %s has been offline for %d minutes now. Please check',
            $owner->name,
            $router->name,
            $thresholdMinutes,
        );

        try {
            $result = $this->smsService->sendSingle($owner, $recipient, $message);
            $sent = (bool) ($result['provider']['success'] ?? false);
        } catch (\Throwable $e) {
            $sent = false;

            Log::warning('router_offline_sms_exception', [
                'router_id' => $router->id,
                'user_id' => $owner->id,
                'error' => $e->getMessage(),
            ]);
        }

        if (! $sent) {
            Log::warning('router_offline_sms_failed', [
                'router_id' => $router->id,
                'user_id' => $owner->id,
            ]);

            return;
        }

        $router->forceFill(['offline_notified_at' => now()])->save();
        $notified++;
    }

    private function offlineAfterMinutes(NetworkDevice $router): int
    {
        if ($router->gateway_type === NetworkDevice::GATEWAY_CUDY) {
            return NetworkDevice::cudyOnlineWindowMinutes();
        }

        return self::OFFLINE_AFTER_MINUTES;
    }

    private function resolveOwner(NetworkDevice $router): ?User
    {
        $company = $router->company;

        if (! $company) {
            return null;
        }

        $membership = $company->memberships
            ->first(fn ($membership) => $membership->status === 'active'
                && $membership->role?->slug === 'owner'
                && $membership->user !== null);

        return $membership?->user ?? $company->creator;
    }
}
