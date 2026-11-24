# Frontend guide: Cudy (operator dashboard)

The **customer captive portal is already this backend**: `GET /connect` (`resources/views/captive/connect.blade.php`).

That page is **shared** by MikroTik, Ruijie/WiFiDog, Wavlink, Omada, and Cudy. Cudy only adds a gated branch when `gateway_type === "cudy"`. Live devices keep the same pay → `gateway_auth_url` redirect path.

Cudy customers are redirected there the same way as other gateways. You do **not** build a separate portal SPA for packages, M-Pesa, vouchers, or offers.

What the **operator dashboard frontend** needs is only:

1. Register a router with `gateway_type: "cudy"`
2. Show the setup instructions (UAM / External Portal URL, NAS ID, RADIUS secret)
3. Optional: test / diagnostics

---

## Customer flow (backend — already wired)

```text
Cudy AP
  → GET /api/cudy/portal/{portal_key}   ← UAM Server (not /connect)
  → 302 https://api.waifai.co.tz/connect?subdomain=…&session=…&router=…
  → backend /connect (pay / voucher / offer)
  → CaptiveSession authenticated (same as other gateways)
  → POST /api/cudy/session/{token}/complete
  → 302 http://{uamip}:{uamport}/logon?username=…&response=…  (CHAP)
  → Cudy RADIUS Access-Request → cudy:radius-serve → Access-Accept
  → internet
```

No dashboard UI is required for that path. Device authorize is controlled by backend `CUDY_AUTHORIZATION_MODE=uam_logon` plus a reachable RADIUS listener — not by a custom portal SPA.

---

## Base URL & auth (dashboard)

**Base:** `https://api.waifai.co.tz/api/v1`  
**Auth:** Sanctum bearer token + company context (same as other router APIs)  
**Envelope:** `{ status, code, message, data }`  
**Permissions:** `routers.create`, `routers.view`, `routers.update`, …

```http
Authorization: Bearer {token}
Accept: application/json
```

---

## 1. Create a Cudy router

```http
POST /api/v1/routers
Content-Type: application/json

{
  "gateway_type": "cudy",
  "name": "Yard AP1300",
  "lan_ip": "192.168.10.1",
  "model": "AP1300 Outdoor",
  "firmware": "2.4.4",
  "gateway_id": "cudy-yard-1"
}
```

| Field | Required | Notes |
| ----- | -------- | ----- |
| `gateway_type` | yes | Must be `"cudy"` |
| `name` | yes | Display name |
| `lan_ip` | yes on create | Device LAN IP |
| `model` | no | Defaults to `AP1300 Outdoor` |
| `firmware` | no | Defaults to recommended (`2.4.4`) |
| `gateway_id` | no | Used as RADIUS NAS ID; auto-generated if omitted |
| `branch_id` | no | Same as other routers |
| `mac_address` | no | Optional AP MAC |
| `hotspot_port` | no | Stored as UAM port hint (default from config) |

Response includes the router row (`id`, `gateway_type`, `name`, …).  
`portal_key` and RADIUS secret are **not** returned on create (secrets stay hidden). Use **setup** below to show operators what to paste into the AP.

---

## 2. Setup instructions (what to show the owner)

```http
GET /api/v1/routers/{id}/setup
```

Important fields in `data` for Cudy:

| Field | Use in UI |
| ----- | --------- |
| `type` | `"cudy"` |
| `uam_server_url` / `login_url` | Paste into AP **UAM Server / External Portal Server** |
| `portal_url` | Customer portal (`/connect?subdomain=…`) — for reference |
| `server_host` | Add to UAM Allowed / UAM Domain |
| `radius_secret` | Paste as RADIUS secret on Manual profile |
| `callback_secret` | Same secret (legacy key name) |
| `coa_port` | Device CoA port hint (default 3799) |
| `authorization_mode` | Backend mode (`none` until hardware verified) |
| `protocol_verified` | Always `false` until hardware capture |
| `steps[]` | Ordered checklist with `title`, `description`, `commands[]` |
| `commands[]` | Flat list of pasteable values |

Example UI:

1. Title: “Connect Cudy AP1300”
2. Copy field: **External portal URL** = `data.uam_server_url`
3. Copy field: **NAS ID** = from `steps` / router `gateway_id`
4. Copy field: **RADIUS secret** = `data.radius_secret`
5. Render `data.steps` as a numbered guide
6. Banner if `protocol_verified === false`: “Device authorize still pending hardware verification — customers can pay on WaiFai; live internet grant depends on AP config.”

---

## 3. List / show / update / test

Same endpoints as other routers:

| Method | Path | Notes |
| ------ | ---- | ----- |
| `GET` | `/routers` | Filter/display `gateway_type === "cudy"` |
| `GET` | `/routers/{id}` | Includes `model`, `firmware`, `gateway_type` |
| `PATCH` | `/routers/{id}` | Update name, LAN IP, firmware, etc. |
| `POST` | `/routers/{id}/test` | TCP reachability only — **not** proof of captive protocol |
| `DELETE` | `/routers/{id}` | Soft delete |

Test response for Cudy includes `protocol_verified: false` and current `authorization_mode`.

Optional field diagnostics (portal key from setup — treat as secret):

```http
GET /api/cudy/diagnostics?key={portal_key}
```

Prefer staff `POST /routers/{id}/test` in the dashboard; diagnostics is for field/debug use.

---

## 4. Dashboard UI checklist

- [ ] Router create form: add `cudy` to gateway type options (next to mikrotik / ruijie / wavlink / omada)
- [ ] When type is Cudy: require `lan_ip`; hide MikroTik API user/password and Ruijie WiFiDog-only fields
- [ ] Optional fields: model, firmware, gateway_id (NAS ID), mac_address
- [ ] After create: open Setup panel and show `uam_server_url` + `radius_secret` + steps
- [ ] Router detail: badge `Cudy` when `gateway_type === "cudy"`
- [ ] Do **not** build a second captive checkout UI — customers use backend `/connect`

---

## 5. What you should not build in the dashboard frontend

- Custom customer pay / voucher / offer screens for Cudy  
- Hardcoded Cudy authorize URLs  
- Assuming CoA disconnect works (`CUDY_COA_ENABLED` stays false until hardware proof)  
- Claiming “fully online on AP” from `protocol_verified: false` alone  

---

## Related backend docs

- Hardware / protocol / verification: `docs/integrations/cudy-ap1300-outdoor.md`
- Captive page: `GET /connect` on this API host
