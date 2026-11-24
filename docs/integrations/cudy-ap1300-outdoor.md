# Cudy AP1300 Outdoor integration

## Device under test (operator-reported)

| Item | Value | Status |
|------|--------|--------|
| Hardware | AP1300 Outdoor V1.0 | **VERIFIED** (operator) |
| Firmware | `2.4.4-20250808-09` | **VERIFIED** (operator) |
| Auth type | External Portal Server | **VERIFIED** (operator UI) |
| Profile | Manual | **VERIFIED** (operator UI) |
| Current mode | Wireless Access Point | **VERIFIED** (operator) — see topology risk |
| Upstream LAN | `192.168.1.0/24`, GW `192.168.1.1` | **VERIFIED** (operator) |

---

## Existing WaiFai architecture (reused)

| Concern | Existing component |
|---------|-------------------|
| MikroTik | `MikroTikService`, `/api/mikrotik/*`, `/gateway/mikrotik/{token}` |
| WiFiDog | `WiFiDogService`, `/api/wifidog/*` |
| Shared captive | `CaptiveSessionService`, `/connect` |
| Payments / vouchers / offers | `PortalController`, `PaymentService`, `VoucherService` |
| Session expiry | `AccessExpiryService`, `access:expire`, `GatewayAccessRevoker` |

Cudy adds a vendor branch; it does **not** replace MikroTik or WiFiDog.

---

## Actual protocol identified

### VERIFIED (documentation / third-party Manual deployments)

| Finding | Source |
|---------|--------|
| Manual profile field set matches CoovaChilli (UAM Server, UAM Secret, RADIUS, CoA 3799, UAM Allowed/Domain) | [Cudy coovachilli emulator](https://support.cudy.com/emulator/WR11000/cgi-bin/luci/admin/services/coovachilli), Powerlynx Cudy guide, WiFi SYSTEM Cudy guide |
| Unauthenticated clients are redirected to the UAM Server with chilli-style query params (`res`, `uamip`, `uamport`, `challenge`, `mac`, `ip`, `nasid`, `sessionid`, `userurl`, …) | CoovaChilli `hotspotlogin.cgi` |
| After splash auth, browser is sent to `http://{uamip}:{uamport}/logon?username=…&response=…` (CHAP) or `&password=…` (PAP) | CoovaChilli `hotspotlogin.cgi` |
| CHAP: `newchal = MD5(challenge_bin \|\| uamsecret)`; `response = MD5("\0" \|\| password \|\| newchal)` | CoovaChilli `hotspotlogin.cgi` |
| Device then sends RADIUS Access-Request; internet requires Access-Accept | CoovaChilli behaviour; Powerlynx/WiFi SYSTEM require RADIUS Server 1/2 |
| Official Cudy captive-portal note: available when working in **Wireless Router** mode | [docs.cudy.com captive portal](https://docs.cudy.com/user_guide/wireless_router/captive_portal/) |

### IMPLEMENTED BUT NOT HARDWARE VERIFIED

| Item | Implementation |
|------|----------------|
| Portal entry `/api/cudy/portal/{portal_key}` | Parses chilli aliases → `CaptiveSession` → `/connect` |
| Post-pay UAM logon URL | `CudyUamCrypto` + `CudyResponseBuilder` |
| RADIUS Access-Accept listener | `php artisan cudy:radius-serve` (`CudyRadiusService`) |
| Shared `/connect` Cudy branch | Calls `/complete` then redirects to `/logon` when URL present |
| CoA disconnect | Explicitly **not** claimed (`CUDY_COA_ENABLED=false`) |

### NOT SUPPORTED / REQUIRES FURTHER INVESTIGATION

| Item | Notes |
|------|-------|
| Exact AP1300 Outdoor 2.4.4 redirect query string | Capture required |
| AP-mode captive portal isolation on `192.168.1.0/24` | Likely insufficient; prefer Wi‑Fi Router mode |
| CoA Disconnect-Request acceptance | Port exists; behaviour unknown |
| RADIUS accounting / interim-update | Not implemented |
| Guest VLAN auto-config | Not performed (no production network changes) |

---

## Authentication flow

```text
Phone joins Cudy SSID
        │
        ▼
Cudy (Manual/CoovaChilli) redirects browser
        │
        ▼
GET https://api.waifai.co.tz/api/cudy/portal/{portal_key}
    ?res=notyet&uamip=…&uamport=3990&challenge=…&mac=…&ip=…&nasid=…&userurl=…
        │
        ▼
CaptiveSession (pending) + 302 /connect?subdomain&session&router
        │
        ▼
Customer pays / voucher / offer  (existing portal APIs)
        │
        ▼
POST /api/cudy/session/{token}/complete
        │
        ▼
302 http://{uamip}:{uamport}/logon?username=wf…&response=…
        │
        ▼
Cudy → RADIUS Access-Request → WaiFai cudy:radius-serve → Access-Accept
        │
        ▼
Internet (Session-Timeout from AccessGrant)
```

---

## Exact Cudy dashboard values (WaiFai)

After `POST /api/v1/routers` with `gateway_type=cudy`, open `GET /api/v1/routers/{id}/setup`.

| Cudy field | WaiFai value |
|------------|--------------|
| Profile | `Manual` |
| Captive Portal URL | `https://api.waifai.co.tz/connect?subdomain={subdomain}` (optional) |
| **UAM Server** | `https://api.waifai.co.tz/api/cudy/portal/{portal_key}` |
| **UAM Secret** | setup `radius_secret` / `callback_secret` |
| **RADIUS Server 1** | `api.waifai.co.tz` (UDP **1812**, production service `waifai-cudy-radius`) |
| RADIUS Server 2 | optional / same |
| **RADIUS Secret** | same as UAM Secret (unless you split later) |
| **RADIUS NAS ID** | router `gateway_id` |
| Preferred DNS | `8.8.8.8` |
| Alternate DNS | `1.1.1.1` |
| Lease Time | `3600` (device hint; grant still owns package time) |
| CoA Port | `3799` |
| UAM Allowed | `api.waifai.co.tz` (+ payment provider hosts you actually use) |
| UAM Domain | same |

`/connect` alone is **not** the UAM Server. UAM Server must be `/api/cudy/portal/{portal_key}`.

---

## Network / VLAN topology

### Current site (as reported)

```text
Internet → ISP router 192.168.1.1/24
              │
              ├─ existing LAN clients (e.g. 192.168.1.137)
              └─ Cudy AP1300 (Access Point mode) → Wi‑Fi clients on same 192.168.1.0/24
```

### Risk

In AP mode on the same flat LAN:

- DHCP is usually the ISP router.
- Without portal ownership of DHCP/NAT, unauthenticated clients may already have internet.
- Cudy official captive-portal docs assume **Wireless Router** mode.

### Recommended lab topology for WaiFai Manual

```text
Internet → ISP router
              │
              └─ Cudy WAN (Wi‑Fi Router mode)
                    │ Local Network e.g. 10.20.0.1/24 (device default / operator choice)
                    └─ Wi‑Fi clients (portal enforced)
```

Do **not** blindly set `10.1.30.0/24`. Use the Cudy Local Network field only when the Cudy is the DHCP gateway for guests. No production VLAN changes are automated by WaiFai.

---

## Environment variables

See `.env.example` (`CUDY_*`). Important:

| Env | Purpose |
|-----|---------|
| `CUDY_AUTHORIZATION_MODE=uam_logon` | Build chilli `/logon` after payment |
| `CUDY_RADIUS_SERVER_ENABLED=true` | Production: enabled; supervised by `waifai-cudy-radius.service` |
| `CUDY_PROTOCOL_VERIFIED=false` | Flip only after hardware success |
| `CUDY_COA_ENABLED=false` | Keep false until CoA capture |

---

## Hardware-in-the-loop procedure

1. Prefer switch Cudy to **Wi‑Fi Router** for the first successful test.
2. Register router in WaiFai (`gateway_type=cudy`), copy setup values.
3. Fill Manual profile fields as in the table above.
4. On production API: UDP **1812** is open and `systemctl status waifai-cudy-radius` should be **active**. RADIUS Server 1 = `api.waifai.co.tz`.
5. Phone joins SSID → capture full redirect URL (DevTools / proxy). Save query keys.
6. Confirm landing on `/connect`.
7. Pay or redeem voucher.
8. Confirm browser hits `http://{uamip}:3990/logon?...`.
9. Confirm RADIUS listener logs Access-Accept.
10. Confirm internet works; note lease vs package expiry.
11. Expire grant (`access:expire`) — expect WaiFai session expired; **do not** claim live CoA disconnect until tested.
12. If redirect params differ, set `CUDY_QUERY_ALIASES` JSON and retest.
13. Only then set `CUDY_PROTOCOL_VERIFIED=true`.

### Capture checklist (paste into ticket)

```text
[ ] Full UAM redirect URL
[ ] RADIUS Access-Request attributes (User-Name, NAS-Identifier, Calling-Station-Id)
[ ] /logon success (res=success) or failure
[ ] Internet after Accept
[ ] Behaviour on package expiry
[ ] CoA Disconnect-Request result (if tested)
```

---

## Security

- Portal key scopes entry; secrets encrypted in `callback_secret`.
- Secrets hashed in `storage/logs/cudy.log`.
- Payment remains authoritative; browser params never prove payment.
- Rate limits on `/api/cudy/*`.
- HTTPS for UAM Server URL in production.

---

## Known limitations

1. Integration is **not** fully operational until hardware steps 5–10 succeed.
2. AP mode on flat `192.168.1.0/24` is a likely blocker.
3. CoA disconnect is intentionally not claimed.
4. RADIUS accounting is not implemented.
5. MikroTik/WiFiDog paths are unchanged and must stay green in CI.

---

## Troubleshooting

| Symptom | Check |
|---------|--------|
| No redirect to WaiFai | Mode, Captive Portal enabled, UAM Server URL, UAM Allowed |
| Portal opens but no internet after pay | RADIUS Server 1 reachability, `cudy:radius-serve`, secret/NAS ID match, challenge present |
| `/logon` 404 | Wrong `uamip`/`uamport` (use values from redirect) |
| Clients online without portal | Still in AP mode / no isolation |
| MikroTik/WiFiDog broken | Should not happen — run regression tests |

---

## Production deployment checklist

- [ ] Wi‑Fi Router mode (or proven AP portal isolation)
- [ ] Manual profile values from setup
- [x] UDP 1812 reachable from internet (ufw + `waifai-cudy-radius.service`)
- [x] `systemctl enable --now waifai-cudy-radius`
- [ ] Payment domains in UAM Allowed
- [ ] End-to-end pay + browse test
- [ ] `CUDY_PROTOCOL_VERIFIED=true` only after success
- [ ] MikroTik/WiFiDog smoke test on same release
