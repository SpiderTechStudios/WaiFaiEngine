# Fix 1: Gateway-aware offline window (Cudy = 24h)

- **Date:** 2026-12-26 19:18 (local)
- **Status:** Implemented in local repo (requires deploy)
- **Related:** `2026-12-26_1801_cudy-radius-activity-updates-router-last-seen.md`,
  commit `c05e234` (`routers:notify-offline`).

## Why

The offline alert (`RouterOfflineAlertService`, 15 min) and the dashboard
`isOnline()` window (10 min) assume a router that checks in periodically (like
MikroTik's per-minute sync). **Cudy APs have no heartbeat** — they only produce
a timestamp on a client RADIUS auth or portal hit.

After the `touchRouter` fix, healthy Cudy APs were still flagged offline during
quiet periods (no new logins):
- Router 12: last activity `15:44:14` → flagged offline `16:00:19` (15 min later)
- Router 10: last activity `15:10:15` → flagged offline `15:26:08`

So the alert was still firing for APs that were up with already-authenticated
clients.

## Changes

### `config/cudy.php`
- Added `offline_after_minutes` (`CUDY_OFFLINE_AFTER_MINUTES`, default `1440` = 24h).

### `app/Models/NetworkDevice.php`
- Added `CUDY_ONLINE_WINDOW_MINUTES = 1440`.
- Added `cudyOnlineWindowMinutes()` and `onlineWindowMinutes()` (Cudy → 24h,
  others → `ONLINE_WINDOW_MINUTES` = 10).
- `isOnline()` now uses the per-gateway window, so the dashboard `online` flag
  and router metrics treat Cudy correctly.

### `app/Services/RouterOfflineAlertService.php`
- Cutoff is now computed per router (`offlineAfterMinutes()`): Cudy uses the
  24h cudy window, all other gateways keep `OFFLINE_AFTER_MINUTES = 15`.
- The SMS text uses the router's threshold instead of the hard-coded 15.

### `app/Services/PlatformBillingService.php`
- `routers_online` counts Cudy with the 24h window, others with 10 min.

### `tests/Feature/RouterOfflineAlertTest.php`
- Added `test_cudy_router_is_not_flagged_offline_until_24_hours_without_activity`
  (Cudy seen 1h ago → no SMS and `isOnline()` true; seen 1441 min ago → SMS,
  text says 1440 minutes, `isOnline()` false).

## Verification

- `php -l` clean on all edited files.
- `php artisan test --filter=RouterOfflineAlertTest` → **PASS** (7 tests, 35 assertions).
- `php artisan test --filter=Platform` → **PASS** (11 tests, 68 assertions).

## Deploy notes

- Pull the commit; no long-running service restart is required (the scheduler
  invokes `routers:notify-offline` each minute and loads the new code).
- If `bootstrap/cache/config.php` exists on the server, refresh config
  (`php artisan config:cache`) so the new `cudy.offline_after_minutes` key is
  picked up.
- Result: Cudy APs within 24h of any RADIUS/portal activity show online and do
  not SMS. Genuine >24h silence still alerts (routers 9 and 11 remain offline;
  10/12/14/15 show online again).
