# MikroTik hotspot `keepalive-timeout` causing frequent client disconnects

- **Date:** 2026-12-10 15:53 (local)
- **Server:** `65.21.184.61` (api.waifai.co.tz), app at `/www/wwwroot/api.waifai.co.tz`
- **Status:** Resolved (live gateway configuration)
- **Author:** opencode (on request)

## Symptom

End users connected to client hotspots (across MikroTik and Ruijie APs) are
frequently "removed from Wi-Fi": the device shows connected but loses internet
and is pushed back to the captive portal many times per session.

## Root cause

Not the WaiFai server. On the MikroTik hotspot, every
`/ip/hotspot/user/profile` had `keepalive-timeout=2m` (the RouterOS default).
RouterOS logs out a logged-in client whose device stays unreachable for that
period (phone asleep / power-save / brief packet loss / roaming). Confirmed in
the router's own log:

```
wf_caac89a8… (192.168.50.196): logged out: keepalive timeout
wf_e89860b9… (192.168.50.188): logged out: keepalive timeout
wf_3cd4affc… (192.168.50.214): logged out: keepalive timeout
```

Because the Ruijie APs are bridged behind these MikroTik routers, Ruijie and
MikroTik clients are both governed by the same hotspot rule.

## Server-side evidence (ruled out)

- `wifidog.log`: `auth_allowed=16005` vs `auth_denied=69` (`counter_denied=69`).
- No `429`/`5xx`; `mikrotik:sync` and `access:expire` run every minute, no failures.
- The Dec-07 `router_plans` errors were pre-deploy; that migration has since run.

## Scope

MikroTik routers (`gateway_type=mikrotik`):

- ID 5 — `MikroBuza` — `10.20.0.2`
- ID 13 — `IDK-sokoni` — `10.20.0.3`

## Change applied

On both routers, for all hotspot user profiles (`default` + `wf-*`):

```
/ip/hotspot/user/profile/set [find] keepalive-timeout=none idle-timeout=none
```

Applied via the RouterOS REST API using the app's stored (encrypted) router
credentials.

## Verification

Re-read `/ip/hotspot/user/profile` on both routers: every profile now reports
`keepalive-timeout=none` (previously `2m`).

## Impact / notes

- Already-connected clients keep the old `2m` value until they next log in
  (RouterOS applies it at login), so they may drop at most once more.
- Genuinely-gone clients are still cleaned up via DHCP lease expiry
  (lease-time is `1h`) and the access grant's `limit-uptime`.

## Revert

```
/ip hotspot user profile set [find] keepalive-timeout=2m
```

## Follow-ups

1. Patch `MikroTikService::ensureProfile()` so newly-created profiles/plans do
   not inherit RouterOS's `2m` default — done, see
   `2026-12-10_1553_ensureprofile-default-keepalive-timeout.md`.
2. Raise DHCP lease-time (currently `1h`) to reduce "lost dhcp lease" churn.
3. Check Ruijie-native WiFiDog AP idle/auth timeout in ReyeeOS (AP-side only).
4. No queue worker is running against the database queue; review/clear stale
   jobs before starting one (starting blindly would fire old revocations).
