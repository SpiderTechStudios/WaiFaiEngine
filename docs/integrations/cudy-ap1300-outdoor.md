# Cudy AP1300 Outdoor integration

Date: 23 Nov 2026. Target hardware: **Cudy AP1300 Outdoor 1.0**, recommended firmware **2.4.4** (or later official release after verification).

This document describes the WaiFai Engine integration for Cudy as an **independent** gateway vendor alongside MikroTik, Ruijie/WiFiDog, Wavlink, and Omada. Existing live devices are unchanged.

---

## Architecture

```
Cudy AP1300 Outdoor
        |
        | External Portal / Manual UAM redirect
        v
GET /api/cudy/portal/{portal_key}
        |
        | CaptiveSessionService.resolveOrCreate
        v
GET /connect?subdomain=&session=&router=
        |
        | Existing portal payments / vouchers / offers
        v
CaptiveSession STATUS_AUTHENTICATED + AccessGrant + NetworkSession
        |
        | CudyAuthenticationService.complete (idempotent)
        v
Device-side authorize (PENDING HARDWARE VERIFICATION)
```

Vendor isolation:

| Layer | Location |
| ----- | -------- |
| Contract | `app/Contracts/RouterIntegrationInterface.php` |
| Driver | `app/Services/Cudy/CudyRouterDriver.php` |
| Protocol boundary | `app/Services/Cudy/CudyProtocolAdapter.php` |
| Validation | `app/Services/Cudy/CudyRequestValidator.php` |
| Sessions | `app/Services/Cudy/CudySessionService.php` |
| Auth completion | `app/Services/Cudy/CudyAuthenticationService.php` |
| Logging | `app/Services/Cudy/CudyIntegrationLogger.php` → `storage/logs/cudy.log` |
| HTTP | `app/Http/Controllers/Api/Cudy/CudyPortalController.php` |
| Routes | `routes/Api/cudy.php` |
| Config | `config/cudy.php` |

Shared (reused, not duplicated): `CaptiveSessionService`, `PaymentService`, `VoucherService`, `NetworkSessionService`, `AccessExpiryService`, `/connect` portal UI.

`gateway_type` value: **`cudy`**.

---

## Integration flow

1. Operator registers a router with `gateway_type=cudy` via `POST /api/v1/routers`.
2. WaiFai stores `portal_key`, encrypted RADIUS/UAM secret (`callback_secret`), NAS id (`gateway_id`), LAN IP, model, firmware.
3. On the AP, enable Captive Portal → Manual / External Portal Server.
4. Set UAM / External Portal URL to:
   `https://api.waifai.co.tz/api/cudy/portal/{portal_key}`
5. Add `api.waifai.co.tz` to UAM Allowed / UAM Domain (and payment provider hosts).
6. Client connects → AP redirects browser to WaiFai → `/connect` → pay or voucher.
7. Shared services authenticate the `CaptiveSession`.
8. Optional: `POST /api/cudy/session/{token}/complete` returns the next device action.

---

## Configuration

Environment (see `.env.example`):

| Variable | Default | Meaning |
| -------- | ------- | ------- |
| `CUDY_ENABLED` | `true` | Master switch |
| `CUDY_RECOMMENDED_FIRMWARE` | `2.4.4` | Operator guidance |
| `CUDY_PROTOCOL_VERSION` | `manual-uam-provisional` | Adapter label |
| `CUDY_AUTHORIZATION_MODE` | `none` | `none` \| `radius` \| `http` |
| `CUDY_COA_ENABLED` | `false` | Must stay false until CoA is proven |
| `CUDY_COA_PORT` | `3799` | Device Manual-profile CoA port (docs/guides) |
| `CUDY_UAM_PORT` | `3990` | Provisional default UAM port |
| `CUDY_AUTHORIZE_URL_TEMPLATE` | empty | Only for `authorization_mode=http` |
| `CUDY_QUERY_ALIASES` | JSON optional | Override provisional query aliases |

Secrets are never hardcoded. Per-device RADIUS/UAM secret is generated into `network_devices.callback_secret` (encrypted).

---

## API endpoints

| Method | Path | Auth | Purpose |
| ------ | ---- | ---- | ------- |
| GET/POST | `/api/cudy/portal/{portal_key}` | Public (throttled) | Device portal entry → `/connect` |
| GET | `/api/cudy/login` | Public | Lab entry with `router` + `key` |
| GET | `/api/cudy/session/{token}` | Public | Session status |
| POST | `/api/cudy/session/{token}/complete` | Public | Idempotent post-payment next action |
| GET/POST | `/api/cudy/ping` | Portal key | Heartbeat |
| GET | `/api/cudy/diagnostics` | Portal key | Health + capabilities |
| POST | `/api/v1/routers` | Sanctum | Register `gateway_type=cudy` |
| GET | `/api/v1/routers/{id}/setup` | Sanctum | Paste-ready Manual profile steps |
| POST | `/api/v1/routers/{id}/test` | Sanctum | TCP reachability (not protocol proof) |

---

## Device registration

```json
POST /api/v1/routers
{
  "gateway_type": "cudy",
  "name": "Yard AP1300",
  "lan_ip": "192.168.10.1",
  "model": "AP1300 Outdoor",
  "firmware": "2.4.4",
  "gateway_id": "cudy-yard-1"
}
```

Then `GET /api/v1/routers/{id}/setup` for UAM URL, NAS ID, and RADIUS secret.

---

## Authentication lifecycle

Mapped onto existing captive statuses:

| Business state | WaiFai state |
| -------------- | ------------ |
| CONNECTED_UNAUTHENTICATED | Client on AP, no session |
| PORTAL_OPENED | `CaptiveSession` pending |
| PAYMENT_PENDING | Portal payment created |
| PAYMENT_CONFIRMED | Payment paid / voucher redeemed |
| AUTHORIZATION_PENDING | Session authenticated; device authorize pending mode |
| AUTHENTICATED / SESSION_ACTIVE | Usable `AccessGrant` + active `NetworkSession` |
| SESSION_EXPIRED / ACCESS_REVOKED | Grant expired; captive `expired` |

Failed or cancelled payments never call device authorize. Duplicate `/complete` calls are idempotent.

---

## Session management

- Create / reuse: `CaptiveSessionService::resolveOrCreate`
- Duration: package / grant expiry (not the device lease alone)
- Expire: existing `access:expire` cron + `AccessExpiryService`
- Revoke: `GatewayAccessRevoker` → `CudyRouterDriver::revoke`

**Important:** until CoA is verified, revoke marks access expired in WaiFai and returns `revoked: false` with `reason: coa_not_verified`. It does **not** claim the client was disconnected on the AP.

---

## Security

- Portal key scopes the device; unknown keys → 404.
- MAC / IP validated; dangerous redirect schemes rejected.
- Secrets hashed in logs (`cudy` channel).
- Rate limits on all public Cudy routes.
- HTTPS required in production for UAM Server URL.
- Unauthenticated redirect to `/connect` alone never grants internet; the AP must still authorize via a verified mechanism.

---

## Firmware requirements

- Product: AP1300 Outdoor 1.0
- Prefer firmware **2.4.4** (release notes: captive portal with local authentication / customizable portal; multi-SSID; AP Controller).
- Product page lists Captive Portal Authentication: No Authentication, Local Password, **External Portal Server**.
- Manual profile on Cudy Wireless Router family uses UAM Server + RADIUS + CoA Port (third-party Manual guides). Standalone AP1300 Outdoor UI labels must be confirmed on the unit.

---

## Known protocol limitations

1. Cudy does **not** publish AP1300 Outdoor external-portal query parameter names in public docs.
2. Presence of a CoA Port setting does **not** prove the AP accepts Disconnect-Request from WaiFai.
3. Default `CUDY_AUTHORIZATION_MODE=none` records paid sessions in WaiFai only.
4. No Redis/RabbitMQ/RADIUS daemon was added to this Laravel app.
5. Query aliases in `config/cudy.php` are **provisional CoovaChilli-style** names used by Manual UAM deployments elsewhere — not AP1300 proof.

---

## PENDING HARDWARE VERIFICATION

Everything below must be confirmed on the physical AP1300 Outdoor before declaring the integration fully operational.

### Capture checklist

1. [ ] Flash / confirm firmware version (aim 2.4.4+).
2. [ ] Set operation mode that actually runs captive portal (Wireless Router vs AP-only vs controller).
3. [ ] Configure External Portal / Manual UAM URL to `/api/cudy/portal/{portal_key}`.
4. [ ] Connect a phone and capture the **full redirect URL** (all query keys/values).
5. [ ] Map captured keys into `CUDY_QUERY_ALIASES` if they differ from defaults.
6. [ ] Confirm unauthenticated clients can reach `api.waifai.co.tz` (and payment hosts).
7. [ ] Complete a real payment and a voucher redeem.
8. [ ] Determine how the AP grants internet after splash:
   - [ ] RADIUS Access-Accept only?
   - [ ] HTTP redirect to a login/authorize URL?
   - [ ] Local password / other?
9. [ ] If RADIUS: document server IP path, secret, NAS ID, attributes (Session-Timeout, Filter-Id, etc.).
10. [ ] If HTTP authorize: set `CUDY_AUTHORIZATION_MODE=http` and `CUDY_AUTHORIZE_URL_TEMPLATE`.
11. [ ] Test session lease / timeout behaviour vs AccessGrant expiry.
12. [ ] Test disconnect: does CoA Disconnect-Request on port 3799 work? Packet capture required.
13. [ ] Only then set `CUDY_COA_ENABLED=true` and implement UDP CoA (currently intentionally not claimed).
14. [ ] Load test 50–100 concurrent clients.
15. [ ] Confirm MikroTik / WiFiDog sites still work after deploy.

### Explicitly unverified

| Item | Status |
| ---- | ------ |
| Redirect query parameter names | Provisional aliases only |
| Authorize / login URL format | Unknown — template empty |
| RADIUS attribute set | Unknown |
| CoA Disconnect-Request acceptance | Unknown — disabled |
| Bandwidth CoA / dynamic policy | Unknown |
| AP-mode behind ISP router without Cudy portal controller | Likely unsupported for captive portal |

---

## Exact steps when the AP1300 Outdoor arrives

1. Register the device in WaiFai (`gateway_type=cudy`) and open `/setup`.
2. Configure the AP portal URL to the printed UAM Server URL.
3. Capture the first client redirect with browser DevTools or a MITM on a test SSID.
4. Update `CUDY_QUERY_ALIASES` if needed; redeploy.
5. Complete payment end-to-end; confirm `/api/cudy/session/{token}` shows authenticated.
6. Choose and verify `CUDY_AUTHORIZATION_MODE` (`radius` or `http`).
7. Prove (or disprove) CoA with a packet capture; keep `CUDY_COA_ENABLED=false` until proven.
8. Document the verified wire format in this file and flip `protocol_verified` notes to true.

**Do not claim production readiness until steps 3–7 succeed on hardware.**
