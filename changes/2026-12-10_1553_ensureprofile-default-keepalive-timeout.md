# Code fix: prevent new MikroTik profiles from defaulting `keepalive-timeout` to `2m`

- **Date:** 2026-12-10 (local)
- **Related:** `2026-12-10_1553_mikrotik-hotspot-keepalive-timeout-disconnects.md`
- **Status:** Implemented in local repo (requires deploy to take effect)

## Why

The live fix set the existing hotspot user profiles to
`keepalive-timeout=none`. But `MikroTikService::ensureProfile()` only set
`name`, `shared-users` and `rate-limit`, so any **newly created** profile (new
plan or new router) would inherit RouterOS's default `keepalive-timeout=2m` and
reintroduce the disconnect bug.

## Changes

### `app/Services/MikroTik/MikroTikService.php` — `ensureProfile()`

Added to the profile payload:

```php
'keepalive-timeout' => 'none',
'idle-timeout' => 'none',
```

Because `ensureProfile()` uses the same payload for both `profile/add` and
`profile/set`, this also self-heals a profile that was reverted to `2m` the next
time a session is provisioned against it.

### `tests/Feature/MikroTikTest.php`

Extended the `profile/add` assertion to require `keepalive-timeout=none` and
`idle-timeout=none` (in addition to the existing `rate-limit` check).

### `new_mikrotik.txt` (MikroTik setup guide)

- Added a "Hotspot USER profile" step after the `login-by=http-pap` step:

  ```
  /ip/hotspot/user/profile/set [find] keepalive-timeout=none idle-timeout=none
  ```

- Added the same line to the quick copy-paste block (§12).

## Verification

- `php -l app/Services/MikroTik/MikroTikService.php` → no syntax errors.
- `php -l tests/Feature/MikroTikTest.php` → no syntax errors.
- `php artisan test --filter=test_gateway_page_provisions_a_one_time_hotspot_user_and_auto_submits`
  → **PASS** (9 assertions).

## Deploy

Deploy the updated code to `/www/wwwroot/api.waifai.co.tz`. After deploy, new
plans/routers get correct profiles automatically. Existing profiles are already
`none` from the live fix and are not disturbed by the service (it only writes
the fields it sends).

## Note

The PDF setup guides (e.g. `WaiFai_MikroTik_Setup_Guide.pdf`) are binary and were
**not** regenerated. Regenerate them from the updated text before handing them to
installers.
