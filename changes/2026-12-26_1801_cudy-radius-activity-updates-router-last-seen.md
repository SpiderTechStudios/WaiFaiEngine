# Cudy RADIUS activity now updates the router's `last_seen_at`

- **Date:** 2026-12-26 18:01 (local)
- **Status:** Implemented in local repo (requires deploy + service restart)
- **Related:** commit `c05e234` (2026-12-21) "send notification on offline router"
  adding the per-minute `routers:notify-offline` check.

## Why

The new offline-router alert (`RouterOfflineAlertService`, scheduled every
minute) flags any router whose `network_devices.last_seen_at` is older than the
cutoff (~15 min) and sends an SMS to the owner.

For Cudy, `network_devices.last_seen_at` was only updated by the UAM portal
page (`CudyPortalController`). The RADIUS auth listener (`CudyRadiusService`)
updated only the *captive session*, never the router. So a Cudy AP that was
actively authenticating clients but had no new portal/browser hit in 15 minutes
was reported **offline** (false alert), even though it was working.

## Change

### `app/Services/Cudy/CudyRadiusService.php`
- After a RADIUS Access-Request is resolved to a router, call
  `touchRouter($router)` which sets `last_seen_at = now()` on the
  `NetworkDevice`.
- Placement is right after `resolveRouter()` (before the secret/session checks),
  so **any** genuine RADIUS packet from the AP proves it is alive — both
  successful accepts and rejected credentials.
- `RouterOfflineAlertService` already clears `offline_notified_at` when
  `last_seen_at` advances past it, so alerts stop/reset on the next packet.

```php
private function touchRouter(NetworkDevice $router): void
{
    $router->forceFill(['last_seen_at' => now()])->save();
}
```

### `tests/Unit/CudyRadiusServiceTest.php`
- Accept case asserts `$router->fresh()->last_seen_at` is set.
- Reject (unknown credentials) case also asserts `last_seen_at` is set (router
  is alive even when a client is rejected).

## Verification

- `php -l app/Services/Cudy/CudyRadiusService.php` → no syntax errors.
- `php -l tests/Unit/CudyRadiusServiceTest.php` → no syntax errors.
- `php artisan test --filter=CudyRadiusServiceTest` → **PASS** (2 tests,
  7 assertions).

## Deploy notes

- Deploy the updated code to `/www/wwwroot/api.waifai.co.tz`.
- **Restart `waifai-cudy-radius.service`** after deploy — the RADIUS listener is
  a long-running PHP process (`systemd`, `Restart=always`) and keeps running old
  code until restarted.
- No polling/sync endpoint exists for Cudy (it is a RADIUS/UAM receiver), so
  RADIUS/UAM activity is the heartbeat; there is no `cudy:sync` to add.
- This stops false "offline" alerts for APs that are actually authenticating.
  APs that send no RADIUS at all (e.g. id 9 JITA, and currently quiet id 11/15)
  will still be flagged — those need their own AP/network checks.
