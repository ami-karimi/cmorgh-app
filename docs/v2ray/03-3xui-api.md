# 3x-ui HTTP API — audit of the real, current API

- Target: https://github.com/MHSanaei/3x-ui — tag **v3.12.0**, commit **0ed4e0355cf1fe94a396d60cb637745a2ded28ec** (tag date 2026-11-29).
- Clone: `git clone --depth 1 --branch v3.12.0` to `/tmp/3x-ui-audit`. Git and network were available; no fallback needed.
- Audit date 2026-12-10. Read-only. Citations are `path:line` **relative to the repo root** (`/tmp/3x-ui-audit/<path>`).
- Method: Go source under `internal/web/`, `internal/sub/`, `internal/xray/`, `internal/database/model/`; the generated `frontend/public/openapi.json` (211 paths; the panel serves it at `GET /panel/api/openapi.json`); and the in-repo API docs `docs/content/docs/en/reference/api/*.mdx`.

## 0. Headline: the brief describes the 2.x API, which does not exist in this release

The brief lists `POST /panel/api/inbounds/addClient`, `updateClient/{clientId}`, `delClient/{clientId}`, `getClientTraffics/{email}`, `resetClientTraffic/{email}`, `onlines`, plus HTML base paths `/panel/inbound` and `/server`. None of these exist in v3.12.0. Clients became a first-class resource under `/panel/api/clients`, and every HTML page collapsed into one SPA.

| Brief assumed (2.x style) | Reality in v3.12.0 | Evidence |
|---|---|---|
| `POST /panel/api/inbounds/addClient` | gone — use `POST /panel/api/clients/add` | client route table `internal/web/controller/client.go:54-109`; no inbound client route anywhere in `internal/web/controller/inbound.go:78-100` |
| `POST /panel/api/inbounds/updateClient/:clientId` | gone — use `POST /panel/api/clients/update/{email}` (keyed by **email**, not by client id) | `internal/web/controller/client.go:70-71` |
| `POST /panel/api/inbounds/delClient/:clientId` | gone — use `POST /panel/api/clients/del/{email}` | `client.go:72-73` |
| `GET /panel/api/inbounds/getClientTraffics/:email` | gone — use `GET /panel/api/clients/traffic/{email}` | `client.go:62` |
| `POST /panel/api/inbounds/resetClientTraffic/:email` | gone — use `POST /panel/api/clients/resetTraffic/{email}` | `client.go:96` |
| `GET /panel/inbound/*` HTML | gone — one SPA at `/panel/` plus `/panel/inbounds` etc. | `internal/web/controller/spa.go:38-56` |
| `GET`/`POST /server/*` | gone — lives at `/panel/api/server/*` | `internal/web/controller/server.go:50-88` |
| CSRF token scraped from the login page HTML meta tag | `GET /csrf-token` JSON endpoint (public) | `internal/web/controller/index.go:46,186-193` |
| Email unique per inbound | email is **globally unique** in the panel (`clients.email` unique index) | `internal/database/model/model.go:1043`; `internal/web/service/client_crud.go:255-259` |

Two consequences that dominate the integration: the inbound `update` endpoint **silently discards** any `settings.clients` you send (§3.4), and client CRUD is pure database work — it succeeds even when Xray is down or not installed.

## 1. Version and route registration

```
tag    = v3.12.0
commit = 0ed4e0355cf1fe94a396d60cb637745a2ded28ec
module = github.com/mhsanaei/3x-ui/v3
```

One Gin engine, one `basePath` prefix, everything registered in `internal/web/web.go:167-296`:

| Mount | Contents | Evidence |
|---|---|---|
| global middleware | `SecurityHeadersMiddleware`, `MaxBodyBytes(10 MiB)`, optional `DomainValidatorMiddleware`, gzip, cookie session store named `3x-ui`, i18n | `internal/web/web.go:176-243` |
| `{base}assets/*` | Vite bundle served from the embedded `dist/assets` | `web.go:249-253` |
| `{base}` group `g` | PWA files (`manifest.webmanifest`, `service-worker.js`, `/icons/:name`), `/ws` WebSocket, then the controllers | `web.go:261-279` |
| `GET {base}/` | login page (`login.html`), or 307 to `{base}panel/` when already logged in | `internal/web/controller/index.go:79-86` |
| `{base}/panel/…` | SPA shell (React Router): `/panel/`, `/panel/inbounds`, `/clients`, `/groups`, `/nodes`, `/settings`, `/xray`, `/outbound`, `/routing`, `/api-docs` | `spa.go:38-56` |
| `{base}/panel/api/*` | **the JSON REST API** | `internal/web/controller/api.go:212-259` |
| `{base}/login`, `/logout`, `/csrf-token`, `/sponsors`, `/getTwoFactorEnable` | auth routes | `index.go:44-54` |
| separate TCP listener `{subListen}:{subPort}` | subscription server, started only when `subEnable=true` | `internal/web/service/panel_listener.go:32-73`; `internal/sub/controller.go:369-403` |

- `basePath` = setting `webBasePath` (default `/`), normalised to have a leading and trailing slash (`internal/web/service/setting.go:78,928-934`). Every path below is **relative to `{base}`**: with `webBasePath=/xui/` the API is `/xui/panel/api/...`. Never hard-code `/panel/api` — store the base path in configuration.
- Panel port default `2053` (`setting.go:62`). Subscription listener default port `2096`; the path settings default to `/sub/`, `/json/`, `/clash/` in the defaults map (`setting.go:194-208`) **but a fresh install randomises all three** to `/<16 random chars>/` (`ResetSettings`, `setting.go:442-455`). Never assume `/sub/` — read `subURI`/`subJsonURI`.
- An optional `DomainValidatorMiddleware` returns **403** for every request whose `Host` does not equal setting `webDomain` (`internal/web/middleware/domainValidator.go:15-30`). If the panel sets a domain, the PHP client must call it by that exact Host name.
- `POST {base}/panel/api/mcp` is a JSON-RPC MCP bridge that 404s unless `mcpEnable` (`api.go:43-49,258`). Ignore it.

## 2. Authentication

Two credential types, both accepted by every `/panel/api/*` route (`api.go:51-94`):

| Type | How | Header/cookie | CSRF needed |
|---|---|---|---|
| Session (browser flow) | `POST {base}/login` with username+password | cookie `3x-ui` | **yes**, `X-CSRF-Token` on every unsafe method |
| Bearer API token | Settings → API tokens, or `x-ui setting -getApiToken` | `Authorization: Bearer <48-char token>` | **no** — middleware short-circuits (`middleware/security.go:41-45`) |

### 2.1 Login request

```
POST {base}/login
Content-Type: application/json      (form-encoded also binds: handler uses c.ShouldBind, both tags present)
X-CSRF-Token: <token from GET {base}/csrf-token>

{"username":"admin","password":"secret","twoFactorCode":"123456"}
```

- Handler `internal/web/controller/index.go:89-163`; form struct `LoginForm{username,password,twoFactorCode}` with `json` and `form` tags (`index.go:20-24`).
- `2FA`: `twoFactorCode` is required only when `twoFactorEnable` is on; wrong code is reported as the same generic failure (`index.go:128-170`).
- Body is capped at 16 KiB (`index.go:51`).
- **Wrong credentials still return HTTP 200** with `{"success":false,"msg":"Wrong username or password"}` (`index.go:92-145`, `pureJsonMsg(c, http.StatusOK, …)` at `controller/util.go:116-121`). The OpenAPI document claims 400 for this route — the code wins: check `success`, not the status line.
- Rate limiting: 5 failures per (IP, username) in 5 minutes triggers a 15-minute block; an address is blocked after 25 failures spread over usernames (`internal/web/controller/login_limiter.go:6-16,58-70`). A blocked attempt returns the same generic 200 failure.

### 2.2 Session cookie

- Name: **`3x-ui`** (`internal/web/session/session.go:20`, installed at `web.go:225`).
- A *client-side* (signed + encrypted, `cookie.NewStore(secret)`) cookie: the session payload lives in the cookie value, so **every response that saves the session returns a new cookie value** and the client must store the latest one (`web.go:213-225`).
- Attributes: `Path={basePath}`, `HttpOnly`, `SameSite=Lax`, `Secure` only when the panel itself terminates HTTPS (`web.go:215-220`). Behind a TLS-terminating proxy the cookie is not `Secure`; that is normal and does not affect an HTTP client.
- Lifetime: `MaxAge = sessionMaxAge * 60` seconds, setting `sessionMaxAge` default **360 minutes** (`web.go:221-223`; `setting.go:79`). Validity is bounded by the cookie Max-Age stamped at the last save, not by an idle counter.
- Server-side invalidation: `LOGIN_USER` (user id) + `LOGIN_EPOCH` are stored in the cookie and compared against the DB row on every request (`session.go:27-38,83-90`). Changing the panel username/password or enabling 2FA increments `users.login_epoch`, which silently invalidates **all** existing cookies (`internal/web/service/panel/user.go:187`; `controller/setting.go:166-169`).

### 2.3 CSRF

- Header `X-CSRF-Token: <token>` or form field `_csrf` (`internal/web/session/csrf.go:15-16,39-42`).
- Token is minted per session by `GET {base}/csrf-token` → `{"success":true,"obj":"<32-byte base64url>"}` and stored **inside the session cookie** (`csrf.go:19-30`; `controller/index.go:186-193`).
- Missing/invalid token on a state-changing request → **403** with an empty body (`middleware/security.go:50-54`). No JSON envelope.
- `POST /login`, `POST /logout`, `POST /getTwoFactorEnable`, every `/panel/*` page and every `/panel/api/*` route run the CSRF middleware (`index.go:51-53`, `spa.go:40`, `api.go:220`). Bearer-token calls skip it because `checkAPIAuth` sets `api_authed` first (`api.go:51-58`, `security.go:42-45`).
- Safe methods (GET/HEAD/OPTIONS/TRACE) are exempt (`security.go:46-49,59-66`).

### 2.4 CRITICAL login sequence detail

`session.SetLoginUser` calls `s.Clear()` before writing the user id and epoch (`session.go:31-37`). **Clear wipes the CSRF token too.** Therefore a CSRF token fetched before login is dead after login, and the PHP client must fetch a fresh one:

```
1. GET  {base}/csrf-token          -> cookie(3x-ui) + obj=token1
2. POST {base}/login               (X-CSRF-Token: token1) -> new cookie, session cleared
3. GET  {base}/csrf-token          -> token2  (same cookie, or a refreshed one)
4. every POST/PUT/PATCH/DELETE     with X-CSRF-Token: token2, plus the newest cookie
```

If a POST ever answers 403, re-run step 3 and retry once — that is exactly what the SPA does (`frontend/src/api/http-init.ts:190-198`).

### 2.5 API tokens (the better mode for a PHP backend)

- Create with `POST {base}/panel/api/setting/apiTokens/create` `{"name":"cmorgh","scope":"admin","expiresAt":0}`; plaintext (48 chars) is returned **once**, only a SHA-256 hash is stored (`internal/web/service/panel/api_token.go:19,82-119,258-278`; model `model.go:186-194`).
- Scopes: `admin` (full), `monitor` (GET-only metrics allowlist), `node-sync`, `node-admin` (`model.go:171-176`; allowlists at `api.go:98-148,161-200`). Use **admin**.
- Header: `Authorization: Bearer <token>`. Verified against `enabled=true` and `expiresAt` (`api_token.go:260-278`). CLI: `x-ui setting -getApiToken true` prints/rotates one token (`main.go:517,638-654`).
- Every token-authenticated call is **impersonated as the lowest-id user** (`api.go:52-55` calls `GetFirstUser`, `internal/web/service/panel/user.go:27-38`). Inbounds are per-`user_id`, so a token sees and creates inbounds of user #1 — fine on the usual single-admin panel, surprising on a multi-user one.
- Bad token: `401` (empty body) when the request carried a `Bearer` header or `X-Requested-With: XMLHttpRequest`; otherwise the API answers **404** to hide its existence (`api.go:81-92`).

### 2.6 Logout

`POST {base}/logout` with the CSRF header → clears the session, expires the cookie (`MaxAge=-1`) and returns `{"success":true}` (`index.go:172-182`; `session.go:165-195`). Bearer tokens cannot be logged out — revoke them with `POST {base}/panel/api/setting/apiTokens/delete/{id}`.

## 3. Inbound endpoints

Base: `{base}/panel/api/inbounds`. Registration `internal/web/controller/inbound.go:78-100`.

| Method | Path | Purpose | Request keys |
|---|---|---|---|
| GET | `/inbounds/list` | all inbounds of the user, `settings`/`streamSettings`/`sniffing` as nested objects, `clientStats[]` per client | — |
| GET | `/inbounds/list/slim` | same but `settings.clients[]` reduced to `{email,enable,comment}` | — |
| GET | `/inbounds/options` | picker projection `{id,remark,tag,protocol,port,tlsFlowCapable,ssMethod}` | — |
| GET | `/inbounds/get/{id}` | one inbound, full detail | — |
| GET | `/inbounds/allLinks` | every share link of every inbound | — |
| GET | `/inbounds/trafficSnapshot` | counters + online/active trees for the nodes view | `?revision` |
| POST | `/inbounds/add` | create | full inbound JSON (§3.1) |
| POST | `/inbounds/update/{id}` | replace config (**clients and enable are ignored**, §3.4) | same shape as add |
| POST | `/inbounds/del/{id}` | delete (also drops that inbound client-stat rows) | — |
| POST | `/inbounds/bulkDel` | delete several, one xray restart max | `{"ids":[1,2]}` |
| POST | `/inbounds/setEnable/{id}` | enable/disable | `{"enable":true}` |
| POST | `/inbounds/{id}/resetTraffic` | zero the inbound counters | — |
| POST | `/inbounds/resetAllTraffics` | zero all inbounds | — |
| POST | `/inbounds/{id}/delAllClients` | detach+delete every client of the inbound | — |
| POST | `/inbounds/import` | import one inbound from an export blob | **form field** `data` (urlencoded) |
| POST | `/inbounds/{id}/subSortIndex` | subscription ordering only | `{"subSortIndex":1}` |
| GET/POST | `/inbounds/{id}/fallbacks` | VLESS/Trojan fallback rules | `{"fallbacks":[…]}` |

### 3.1 Add / update body

The body **is** the `model.Inbound` (`internal/database/model/model.go:53-101`) — JSON tags:

```
{
  "remark":"DE-1", "protocol":"vless", "port":443, "listen":"",
  "tag":"in-443-tcp",                 // globally unique; auto-generated when omitted
  "enable":true, "total":0, "expiryTime":0,   // total = bytes, expiryTime = unix ms
  "settings":{ ... },                 // nested object (preferred) or JSON-encoded string (legacy accepted)
  "streamSettings":{ "network":"tcp", "security":"reality", "realitySettings":{...} },
  "sniffing":{"enabled":true,"destOverride":["http","tls","quic"],"routeOnly":true},
  "trafficReset":"never","trafficResetDay":1,
  "shareAddrStrategy":"node","shareAddr":"","excludeFromSub":false,"subSortIndex":1,
  "nodeId":null,"preserveClientTraffic":false,"disableFlow":false
}
```

- `protocol` enum (validator, `model.go:76`): `vmess vless trojan shadowsocks wireguard hysteria http mixed tunnel tun mtproto amneziawg tuic masque` (constants at `model.go:28-42`).
- On read, `settings`, `streamSettings`, `sniffing` are serialised as **nested JSON**, not as escaped strings (`model.go:206-223`); on write both shapes are accepted and normalised back to the stored JSON text (`model.go:225-246,260-272`). Legacy 2.x clients that assumed a string body must therefore accept an object on read.
- Validation on write: `internal/web/middleware/validate.go` + `InboundService.AddInbound`. `tag` unique, `port` 0-65535, port-vs-panel-listener conflict check, TLS cert/protocol checks (`internal/web/service/inbound.go:2039-2130`).

### 3.2 `settings` per protocol

`settings` is stored verbatim as the xray-core inbound settings object; the panel only reads `settings.clients[]` (plus `decryption` / `method` / `fallbacks` / `version`). The panel writes and expects:

```
vless   {"clients":[{...}], "decryption":"none", "fallbacks":[]}
vmess   {"clients":[{...}]}
trojan  {"clients":[{...}], "fallbacks":[]}
ss      {"method":"2022-blake3-aes-128-gcm","password":"<base64>","clients":[{"password":"<base64>","email":"a"}]}
hysteria{"version":2,"clients":[{"auth":"…","email":"a"}]}
```

Evidence: client fan-out marshals exactly `{"clients":[client]}` into the inbound row (`internal/web/service/client_crud.go:314-318`); per-protocol credential healing on config generation is `model.go:394-448` (ss methods `HealShadowsocksClientMethods`, hysteria `version` forced to 2 at `model.go:274-286`).

### 3.3 Response envelope

Every handler answers **HTTP 200** with

```
{"success":true|false, "msg":"<localised text, may embed the error>", "obj":<payload or null>}
```

`entity.Msg` at `internal/web/entity/entity.go:13-17`; producer `jsonMsgObj` at `internal/web/controller/util.go:77-103`. On failure `msg` becomes `<label> (<error text>)`. HTTP status is 200 even for failures — **only** auth failures (401/404), CSRF failures (403) and scope denials (403, `{"success":false,"msg":"this API token is not permitted…"}`) use non-200 codes (`api.go:172-177`). Payload of `/inbounds/list` is the array itself in `obj`.

### 3.4 Pitfall that will silently eat work: `update/{id}` ignores clients

`InboundService.UpdateInbound` re-reads the stored row and, for non-node callers, calls `keepStoredClients(payload, stored)`: **if the payload clients differ from the stored array, the payload array is replaced by the stored one** (`internal/web/service/inbound.go:2150-2156`; `internal/web/service/inbound_settings_commit.go:146-158`). It also forces `inbound.Enable = stored.Enable` (`inbound.go:2157`). So:

- never add/remove/modify a client through `/inbounds/update/{id}` — use `/panel/api/clients/*`;
- never change `enable` through `/inbounds/update/{id}` — use `/inbounds/setEnable/{id}`;
- `update` is still the correct call for remark, port, streamSettings, settings non-client keys, total, expiryTime, trafficReset, shareAddr*.

## 4. Clients inside an inbound

Storage is unchanged from 2.x — each inbound row still carries a `settings.clients[]` array — but the **API** treats a client as a panel-wide identity (`clients` table) attached to N inbounds (`client_inbounds`). Same client = same email, subId and credentials everywhere.

### 4.1 Client object (`model.Client`, `internal/database/model/model.go:992-1038`)

| Key | Type | Meaning |
|---|---|---|
| `id` | string | UUID for **vless / vmess** (also tuic) — this is the credential |
| `password` | string | **trojan** and **shadowsocks** credential (ss: base64 key; for `2022-blake3-*` the panel generates a valid-length key when yours does not decode to 16/32 bytes) |
| `auth` | string | **hysteria** credential |
| `secret` | string | **mtproto** FakeTLS secret; `adTag` = mtproto ad tag |
| `flow` | string | `xtls-rprx-vision`, only on a *flow-capable* inbound (VLESS over TCP with tls/reality, or XHTTP with VLESS encryption); blanked automatically when the inbound cannot carry it (`clientWithInboundFlow`; the per-inbound value lives in `client_inbounds.flow_override`, read by `EffectiveFlow`) |
| `email` | string | unique identity across the panel; must not be `.`/`..` and must not contain `/`, backslash, spaces or control chars (`client_crud.go:30-47`) |
| `limitIp` | int | concurrent-IP limit, `0` = unlimited; enforced every 10 s by disconnecting the excess IPs and queueing them for fail2ban — the client record is **not** disabled (`internal/web/job/check_client_ip_job.go:63-98,306-420,617-657`) |
| `limitHwid` | int | HWID limit (enforced on the subscription/HWID path only) |
| `totalGB` | int64 | traffic cap **in bytes** despite the name; `0` = unlimited |
| `expiryTime` | int64 | unix epoch **milliseconds**; `0` = never expires |
| `enable` | bool | on create, key omitted means `true`; explicit `false` is respected (`internal/web/service/client.go:101-108`) |
| `subId` | string | subscription id; the server generates a **UUIDv4** when blank (`client_crud.go:240-242`) |
| `tgId` | int64 | telegram user id, `0` = none |
| `reset`, `resetDay`, `resetWeekday`, `resetMax` | int | auto-renew: every N days / on day of month / on weekday (1=Mon..7=Sun) / max renewals (0 = unlimited) (`client_crud.go:100-114`) |
| `trafficReset`, `trafficResetDay` | string,int | per-client reset cycle, independent of the inbound (`client_crud.go:68-80`) |
| `comment`, `group`, `clientHostRuleIds` | | free text / grouping / host-rule bindings |

Units are visible in the shipped examples: `totalGB: 53687091200` (50 GiB, in bytes) and `expiryTime: 1735689600000` (ms) at `internal/web/service/client_paging.go:25-26`; the traffic row shape is `internal/xray/client_traffic.go:5-31`.

### 4.2 Endpoints (`{base}/panel/api/clients`, registered at `client.go:54-109`)

| Method | Path | Purpose | Request keys |
|---|---|---|---|
| GET | `/clients/list` | every client with `inboundIds` + `traffic` | — |
| GET | `/clients/list/paged` | paginated/filtered list | `page,pageSize,search,filter,protocol,inbound,sort,order,expiryFrom,expiryTo,usageFrom,usageTo,group` |
| GET | `/clients/get/{email}` (or `/clients/get?email=`) | one client: `{client,inboundIds,externalLinks,usedTraffic,tunnelAllowedIPs}` | — |
| GET | `/clients/traffic/{email}` | counters for one client | — |
| GET | `/clients/usageHistory/{email}` | archived windows + change log + per-node usage | — |
| GET | `/clients/links/{email}` | **share links of this client across its inbounds** (array of strings) | — |
| GET | `/clients/subLinks/{subId}` | share links for a subscription id | — |
| POST | `/clients/add` | create + attach | `{"client":{…},"inboundIds":[3,5],"traffic":{…}}` |
| POST | `/clients/update/{email}` (or `/clients/update?email=`) | partially update | any subset of client keys; `?inboundIds=3,5` restricts the inbounds touched |
| POST | `/clients/del/{email}` (or `/clients/del?email=`) | delete from all inbounds | `?keepTraffic=1` keeps the stats row |
| POST | `/clients/resetTraffic/{email}` | zero up/down | — |
| POST | `/clients/onlines` | emails currently online | — |

Additional client routes (not needed for the sale flow but present): `GET /clients/export`, `POST /clients/import`, `/clients/delDepleted`, `/clients/delOrphans`, `/clients/ips/{email}`, `/clients/clearIps/{email}`, `/clients/hwids/{email}` (+ `DELETE`, `/block`), `/clients/groups/*`, `/clients/wireguardDevices*`, `/clients/bulkCreate|bulkDel|bulkEnable|bulkDisable|bulkAdjust|bulkResetTraffic|bulkAttach|bulkDetach`, `/clients/renewalPreview`, `/clients/happLink/{id}` (`client.go:54-109`).

`/clients/add` body (`internal/web/service/client.go:68-73,82-109`; `openapi.json` operation `post_panel_api_clients_add`): `client` is the object above, `inboundIds` is `int[]` and **at least one is required** (`client_crud.go:236-238`). An `inboundIds` entry naming a missing inbound rejects the whole call.

### 4.3 Create / update / delete semantics

- **Create** (`ClientService.Create`, `client_crud.go:205-335`): validates email/subId/renewal, generates `subId` (UUID) and the protocol credential when absent (`fillProtocolDefaults`, `client_crud.go:480-525`), reuses stored credentials when the same email is re-added **with its stored subId**, then fans `{"clients":[client]}` into each inbound row, 4 inbounds at a time. Re-adding an email with a *different* subId fails with `email already in use` (`client_crud.go:255-259`).
- **Update is PATCH-like**: omitted keys keep their stored value; keys sent as `0`, empty or `null` clear them — except the credentials (`id`,`password`,`auth`,`secret`,`subId`) and WireGuard `allowedIPs`, which are never cleared (`UpdateByEmailJSON` + `fillAbsentClientFields`, `internal/web/service/client_partial_update.go:12-115`). This differs from 2.x, where `updateClient` demanded the whole client object.
- **Delete** removes the client from every attached inbound, then drops the record and its traffic row unless `keepTraffic=1` (`client.go:318-340`).
- Partial failure: each inbound is applied independently, so `success:false` can still mean “applied to 3 of 4 inbounds”, with one `inbound <id>: <message>` line per failure (documented in `openapi.json` for `/clients/update/{email}`). After any error, re-read the client instead of assuming the old state.

## 5. Traffic, quota and expiry semantics

### 5.1 Units and the meaning of zero

| Field | Unit | `0` means |
|---|---|---|
| `client.totalGB` / `clientStats[].total` / `inbound.total` | **bytes** | unlimited |
| `client.expiryTime` / `inbound.expiryTime` | unix **ms** | never expires |
| `clientStats[].up` / `down` | bytes | — |
| `clientStats[].lastOnline` / `lastSubFetch` | unix ms | never |
| `client.reset` | days | auto-renew disabled |
| `limitIp`, `limitHwid` | count | unlimited |

The counter row is `xray.ClientTraffic` (`internal/xray/client_traffic.go:5-31`): `{id,inboundId,enable,email,uuid,subId,up,down,expiryTime,total,reset,resetDay,resetWeekday,resetMax,resetCount,lastOnline,lastSubFetch}`.

### 5.2 Who enforces the quota — the panel, not Xray

Xray-core has no per-user quota; the panel enforces it. Every 5 s the traffic job pulls deltas from Xray and runs `maintainTrafficLocked` (`internal/web/web.go:308` cadence `@every 5s`; `internal/web/service/inbound_traffic.go:74-123`), which:

1. auto-renews clients whose `reset`/`resetDay`/`resetWeekday` cycle is due (`autoRenewClients`);
2. **disables depleted clients** (`disableInvalidClients`, `internal/web/service/inbound_disable.go:112-224`);
3. disables depleted **inbounds** (`disableInvalidInbounds`, `inbound_disable.go:17-36`).

The depleted predicate (`inbound_disable.go:73-80`) is:

```sql
(total > 0 AND up + down >= total)
OR (expiry_time > 0 AND expiry_time <= now_ms)
OR (total > 0 AND <a master fresh row in client_global_traffics shows up+down >= total>)
```

When it matches, the panel (`inbound_disable.go:160-224,226-285`):

- flips `client_traffics.enable = false` and `clients.enable = false`;
- rewrites the inbound settings JSON so that client entry becomes `"enable": false` (+ `updated_at`);
- calls Xray over gRPC `RemoveUser(tag, email)` on the running instance, so the user is cut off without a restart (`internal/web/service/inbound_traffic_apply.go:134-138`); a restart is only queued when an active session must be torn down (`internal/web/service/xray_depletion_restart.go:28`);
- invalidates the subscription cache so the client drops out of its subscription URL within the same tick (`inbound_disable.go:283`).

Consequences for the sales module: an expired or exhausted client is **not** deleted, it is **disabled in place** and stays visible with `enable:false`; the switch happens within ~5 s of the threshold being crossed, so never sell “instant cut-off”.

### 5.3 Expiry vs traffic reset

- `expiryTime` is absolute and never shifted by a reset; `reset`/`resetDay`/`resetWeekday` only zero `up`/`down`.
- A client already switched off by *expiry* is never revived by a renewal (`quotaDisabledInboundCond` note at `inbound_disable.go:38-40`); a client switched off by *quota* is revived by a renewal that raises total/expiry (`clientRenewalReenable`, `client_crud.go:799`).
- On each close (reset or renewal), usage is archived into `client_traffic_windows{email,at,up,down,reason}` — that is what `/clients/usageHistory/{email}` returns as `windows` (`internal/database/model/client_traffic_window.go`; `internal/web/service/client_usage_history.go:55-94`).

## 6. Server status and system info

`GET {base}/panel/api/server/status` — cached snapshot, refreshed by a 2 s background ticker, so it is always ~0-2 s old (`internal/web/controller/server.go:50-88,92-107,113`; service `internal/web/service/server.go:69-139,233,296`). Envelope `obj` keys (exact JSON tags, `server.go:69-139`):

```
cpu            float  percent, EMA-smoothed
cpuCores       int    physical cores
logicalPro     int    logical processors
cpuSpeedMhz    float
mem            {current,total}   bytes
swap           {current,total}   bytes
disk           {current,total}   bytes
diskIO         {read,write}      bytes/s — rate over the 2 s sample (server.go:764-772)
diskTraffic    {read,write}      cumulative bytes since boot
xray           {state,errorMsg,version}   state = running | stop | error
amneziawg      {configured,running}
panelVersion   string
panelGuid      string
uptime         uint64  seconds (panel process)
loads          [3]float64  load1/5/15
tcpCount       int     open TCP sockets
udpCount       int     open UDP sockets
netIO          {up,down,pktUp,pktDown}          bytes/s + pkt/s rates over the sample interval
netTraffic     {sent,recv,pktSent,pktRecv}      cumulative counters (network_traffic_collect.go:120-160)
publicIP       {ipv4,ipv6}
appStats       {threads,mem,uptime}             panel process
resourceScope  string, unavailableMetrics []string, networkInterface {...}   (omitempty)
```

Note what is **absent**: no online-client count, no per-inbound traffic, no total client count. Those come from other calls (`/clients/onlines`, `/inbounds/list`).

| Method | Path | Returns |
|---|---|---|
| GET | `/server/status` | the object above |
| GET | `/server/getXrayVersion` | array of **installable** Xray tags, e.g. `["v25.10.31",…]` — *not* the running version (that is `status.obj.xray.version`) |
| GET | `/server/getPanelUpdateInfo` | `{currentVersion,latestVersion,…}` for the panel itself |
| GET | `/server/history/{metric}/{bucket}` | 60 buckets of `{t,v}`; metric ∈ `cpu mem swap netUp netDown pktUp pktDown diskRead diskWrite diskUsage tcpCount udpCount online load1 load5 load15` (`internal/web/service/metric_history.go:286-288`) |
| GET | `/server/cpuHistory/{bucket}` | legacy `{t,cpu}` shape (`controller/server.go:150-156`) |
| GET | `/server/overviewHistory/{bucket}` | all metrics at once |
| GET | `/server/xrayMetricsHistory/{metric}/{bucket}` | `xrAlloc xrSys xrHeapObjects xrNumGC xrPauseNs` (`metric_history.go:294-296`) |
| GET | `/server/xrayObservatory`, `/xrayObservatoryHistory/{tag}/{bucket}` | Xray observatory latency/health |
| GET | `/server/getConfigJson` · `/getDb` · `/getNewUUID` · `/getWebCertFiles` | helpers |
| GET | `/server/networkInterfaces`, `/fail2banStatus` | host info |
| POST | `/server/restartXrayService`, `/stopXrayService` | xray control |
| POST | `/server/logs/{count}`, `/xraylogs/{count}` | panel/xray log tails |

`{bucket}` is a **whitelist**: `2 5 30 60 180 360 720 1440 2880 10080` seconds (`server.go:202-213`), anything else returns a `success:false` envelope with `invalid bucket`. `online` in `/server/history` is the only time series of connected-client counts the panel keeps.

## 7. Subscription server

It is a **separate HTTP listener**, not a path on the panel port: started only when `subEnable=true`, on `subListen:subPort` (`internal/web/service/panel_listener.go:32-73`; `internal/sub/sub.go:429-460`). Defaults **in the settings map**: port `2096`, `subPath=/sub/`, `subJsonPath=/json/`, `subClashPath=/clash/`, `subEnable=true`, `subJsonEnable=false`, `subClashEnable=false`, `subEncrypt=true`, `subUpdates=12` hours (`internal/web/service/setting.go:124-138,194-212`). A fresh install replaces the three paths with `/<16 random chars>/` (`setting.go:442-455`), so read `subURI`/`subJsonURI` from `/setting/all` instead of assuming the path.

| Route | Serves | Gate |
|---|---|---|
| `GET {sub}{subPath}{subId}` (default `subPath` is random, see §1) | newline-joined share links, **base64 of the whole body** when `subEncrypt=true` | `subEnable` |
| `HEAD {sub}{subPath}{subId}` | headers only | `subEnable` |
| `GET {sub}{subPath}{subId}/hwid-status` | HWID slot JSON | `subEnable` |
| `GET {sub}{subJsonPath}{subId}` | full Xray **client config** JSON | `subJsonEnable` (route not registered when off: `controller.go:377-381`) |
| `GET {sub}{subClashPath}{subId}`, `{sub}/mihomo/{subId}`, `{sub}/clash-legacy/{subId}` | Clash/Mihomo YAML | `subClashEnable` |

`internal/sub/controller.go:369-403,507-580`.

**Response headers** on every subscription fetch (`internal/sub/controller.go:995-1050`):

```
Subscription-Userinfo: upload=<bytes>; download=<bytes>; total=<bytes>; expire=<unix seconds>
Profile-Update-Interval: 12                 (setting subUpdates, hours)
Profile-Title: base64:<title>                (only when subTitle set)
Support-Url, Profile-Web-Page-Url, Announce (base64), Routing, Routing-Enable, Hide-Settings
Content-Disposition: attachment; filename="subscription.json"   (JSON route only)
```

`expire` is `expiryTime / 1000` — **seconds here, milliseconds everywhere else** (`internal/sub/calendar_expire.go:10-25`).

**subId** is a per-client random UUIDv4 generated on create when omitted (`client_crud.go:240-242`) and never overwritten by updates (`client_crud.go:769-771`). It is *not* secret-protected beyond being unguessable, and it is the only key the subscription route needs. A client attached to 5 inbounds has **one** subId and therefore one subscription URL — that is the stable, sellable artifact.

**Stability of the URL.** `{scheme}://{subDomain or request host}:{subPort}{subPath}{subId}` is built by `SettingService.BuildSubURIBase` (`setting.go:2104-2124`). `POST {base}/panel/api/setting/defaultSettings` returns a **lazily filled, absolute** `subURI`/`subJsonURI`/`subClashURI` (`setting.go:2176-2194`) — that is the value to cache and append `subId` to. `POST {base}/panel/api/setting/all` only echoes whatever is *stored*, which is empty on a panel that never rendered that page, so do not rely on it for the URL. The URL is stable as long as `subDomain`, `subPort`, `subPath` and TLS settings do not change; breaking changes are `subPort`, `subPath`, `subDomain`, enabling subscription TLS and disabling `subEnable`. Per-inbound **Host** overrides change the *content* (address/port/sni of individual links) without changing the URL (`internal/sub/host_sub.go`; `/panel/api/hosts/*`).

TLS for the subscription listener exists only if **both** `subCertFile` and `subKeyFile` are set; then the scheme becomes `https` and `:443` is omitted from the URL (`setting.go:2112-2123`; `internal/sub/sub.go:429-460`).

**Enforcement on this path**: only enabled clients are emitted (`internal/sub/service.go:611-612`), so a depleted/expired client silently loses all nodes; when nothing is left the route answers **404 with an empty body** (`controller.go:42-50`). When `subRateLimitEnable=true`, exceeding `subRateLimit` requests/min per IP returns **429** with `Retry-After` (`internal/sub/rate_limiter.go:135-155`). Exceeding `limitHwid` can return a 404, or a dummy "device limit" node, depending on `subHwidRejectWithConfig` (`internal/sub/hwid_rejection.go:22-40`).

**Subscription import API**: there is none for third parties. `POST /panel/api/inbounds/import` imports a single *inbound* from a **urlencoded form field `data`** (`internal/web/controller/inbound.go:429-467`; `openapi.json` operation `post_panel_api_inbounds_import`), and `POST /panel/api/clients/import` takes `{"data":"<json array of ClientCreatePayload>"}` (`controller/client.go:591-623`). There is no endpoint that ingests a foreign subscription URL into inbounds — outbound subscriptions (`/panel/api/xray/*`, `OutboundSubscription`) are a different feature.

## 8. Multi-inbound specifics and share links

### 8.1 What an inbound can be

Protocols (`model.go:28-42`): `vmess vless trojan shadowsocks wireguard hysteria http mixed tunnel mtproto amneziawg tuic masque`. Transports come from xray `streamSettings.network`: `tcp`, `kcp`, `ws`, `httpupgrade`, `grpc`, `xhttp` (+ `xdrive` storage mode which has no share link, `internal/sub/service.go:1024-1026`). Security: none / `tls` / `reality`.

### 8.2 Reading the connection parameters

`GET {base}/panel/api/inbounds/get/{id}` gives everything needed: `port`, `listen`, `shareAddrStrategy` (`node|listen|custom`), `shareAddr`, `streamSettings` (nested object), and for VLESS `settings.decryption` / encryption. Address resolution order (`internal/sub/service.go:1902-1930`): node address → routable `listen` → `shareAddr` (only for `custom`) → panel detected public host. So a *link* address can differ from `listen`; do not compute it yourself.

### 8.3 Do not re-implement link generation — ask the panel

| Endpoint | Returns |
|---|---|
| `GET {base}/panel/api/clients/links/{email}` | `obj` = array of protocol URLs for that client across all its inbounds (`internal/web/service/inbound_sublink.go:54-79`) |
| `GET {base}/panel/api/clients/subLinks/{subId}` | same, keyed by subId (`inbound_sublink.go:34-40`) |
| `GET {base}/panel/api/inbounds/allLinks` | every link of every inbound (`inbound_sublink.go:42-52`) |

These run through `SubService.GetLink`, i.e. exactly the generator used by the subscription (`internal/sub/service.go:1023-1048`). Prefer this over local reimplementation:

- `vless://{uuid}@{addr}:{port}?type=…&security=…&…#remark` — `genVlessLink` `internal/sub/service.go:1423-1478`; params include `encryption`, `flow` (only when flow-capable), `sni`, `fp`, `alpn`, `pbk`, `sid`, `spx`, `pqv`, `ech`, `vcn`, `pcs`, TLS `cs`;
- `vmess://base64(json)` where json carries `v,ps,add,port,id,aid,scy,net,type,host,path,tls,sni,alpn,fp,…` — `genVmessLink` `1346-1422`, encoder `buildVmessLink:2300-2307`;
- `trojan://{password}@{addr}:{port}?…#remark` — `genTrojanLink:1480-…`;
- `ss://base64(method:password)@{addr}:{port}#remark` (2022 ciphers use the `ss://method:key` form) — `genShadowsocksLink:1582-…`;
- plus `hysteria://` (hysteria2 scheme when `version=2`), `mtproto://`, `wireguard://`, `tuic://`, `amneziawg://` (`GetLink` switch).

Transport/TLS/REALITY parameter mapping is centralised in `applyShareNetworkParams` (`1968-2012`: tcp http-header `path`/`host`; ws/httpupgrade `path`/`host`; grpc `serviceName`→`serviceName`, `authority`, `mode=multi`; xhttp extras), `applyShareTLSParams` (`2075-2114`: `sni`,`alpn`,`fp`,`ech`,`vcn`,`pcs`,`cs`) and `applyShareRealityParams` (`2232-2266`: random `sni` from `serverNames`, `pbk` from `realitySettings.settings.publicKey`, random `sid` from `shortIds`, `fp`, `pqv` from `mldsa65Verify`, deterministic per-client `spx`).

Two behaviours worth knowing: REALITY picks a **random** SNI/shortId per request (so the same client can get different links on two calls), and remark text is rendered from the `remarkTemplate` setting (`internal/sub/remark_vars.go`). Because of the randomisation, cache links only for display, never compare them for equality.

## 9. Errors, limits, pitfalls

### 9.1 Status codes actually used

| Code | When | Body |
|---|---|---|
| 200 | every normal API answer, **including failures** | `{success,msg,obj}` |
| 401 | `/panel/api/*` without session/token when the request has `Bearer` or `X-Requested-With: XMLHttpRequest` | empty |
| 404 | `/panel/api/*` unauthenticated without those headers; unknown subId on the subscription listener | empty |
| 403 | CSRF token missing/wrong; `webDomain` mismatch; API token scope denial (this one has a JSON envelope) | empty / JSON |
| 429 | subscription rate limit | empty + `Retry-After` |
| 5xx | `/csrf-token` failure, panic, subscription service error | mixed |

No 400/422 for business errors — always `200 {success:false,msg:…}` (`controller/util.go:77-103`). An oversized body (over 10 MiB, or over 16 KiB on `/login`) makes binding fail, which also surfaces as a `success:false` envelope, not a 413 (`web.go:187-188`; `index.go:51`). The only hard 4xx/5xx outside auth/CSRF are the subscription routes (`internal/sub/controller.go:958` returns 422 for a bad template/config request).

### 9.2 Pitfalls that will cost real money if missed

1. **`settings` is double-encoded in 2.x, object-shaped now.** On read, `settings`/`streamSettings`/`sniffing` are JSON objects (`model.go:206-223`); on write both object and string are accepted (`model.go:225-246`). A client written for 2.x that expects a string will crash on `json_decode(json_decode(...))`.
2. **`POST /inbounds/update/{id}` ignores `settings.clients` and `enable`** (§3.4). Adding a client by editing the inbound silently does nothing.
3. **Client update is partial, not full-replace.** Sending only `{"expiryTime":…}` keeps everything else — good — but sending an object built from a stale read will overwrite concurrent changes (`client_partial_update.go:12-115`).
4. **Email is a global unique key, not a per-inbound label.** Two products cannot share an email; re-adding an existing email needs its stored `subId` or the call fails (`client_crud.go:255-259`).
5. **`totalGB` is bytes**, `expiryTime` is **ms**, `Subscription-Userinfo expire` is **seconds**. Three units for the same customer.
6. **`success:true` is not “fully applied”** for multi-inbound client ops: one inbound can fail while others commit (§4.3).
7. **Cookies rotate on every save.** Storing the `Set-Cookie` from the login response only is not enough; keep the latest value (`web.go:213-225`).
8. **CSRF token dies at login** (§2.4).
9. **Template `tag` must be unique panel-wide**; a duplicate returns `success:false` with the DB error embedded, and a missing `tag` is auto-generated (`isAutoGeneratedTag`, `internal/web/service/inbound.go:2200-2210`).
10. **Port collisions** with the panel/subscription listeners or another inbound are rejected at save time (`internal/web/service/panel_listener.go:100-124`).
11. **`/server/getXrayVersion` is not the running version** (§6).
12. **`json` variants of the subscription are off by default**; enable `subJsonEnable` before promising a JSON subscription URL.
13. **Disabling a client does not close its existing sessions instantly** — the panel removes the user from the running Xray within the next 5 s tick and may queue a restart (`@every 30s`, `web.go:306-314`).

### 9.3 Rate limits and guards

- Login: 5 failures / 5 min per (IP,username), 15 min cooldown, 25 / IP (`login_limiter.go:6-16`).
- Subscription: optional per-IP requests/min (`subRateLimitEnable`, default off, `subRateLimit=60`) → 429 (`internal/sub/rate_limiter.go`).
- Panel-wide connection caps: `network.NewLimitListener(listener, MaxPanelConns, MaxPanelConnsPerSource)` (`web.go:614`) — a very chatty PHP client can be throttled at TCP level.
- Body cap 10 MiB on all unsafe methods, except `/panel/api/server/importDB` (`web.go:187-188`).
- HTTP server timeouts: read 30 s, write 30 s, idle 120 s (`web.go:647-653`). Batch jobs that walk thousands of clients must paginate (`/clients/list/paged`) instead of one giant request.

## 10. What 3x-ui does NOT expose (do not fabricate these)

| Wanted by a sales dashboard | Reality |
|---|---|
| Per-client **per-day** usage time series | not stored. History exists only per closed window: `client_traffic_windows{email,at,up,down,reason}` (`client_traffic_window.go`), i.e. one row per reset/renewal, not per day. `/clients/usageHistory/{email}` returns these windows, a change log and per-node totals. |
| Per-client **connection/session log** | no per-connection records. You get `onlines` (current emails only), `lastOnline`/`lastSubFetch` (ms), and a deduped IP list per client with **last-seen** timestamps: `POST /clients/ips/{email}` returns `[{ip,timestamp}]` (`model.ClientIpEntry`, `internal/database/model/node_client_ip.go:6-11`; `InboundClientIps` `model.go:122-160`). Sampling interval is the 10 s IP job, so short sessions are invisible. |
| Device/OS breakdown | only if HWID headers are sent by the client app: `client_hwids{deviceOs,osVersion,userAgent,firstSeen,lastSeen,blocked}` (`model.go:1190-1210`), surfaced through `/clients/hwids/{email}`. Empty for plain clients. |
| Per-inbound traffic **history** | only current cumulative `up`/`down` per inbound (`/inbounds/list`). Time series exist only host-wide (`/server/history/*`). |
| Online-client **time series** per inbound | only the global `online` metric in `/server/history/online/{bucket}`. |
| HA / clustering / leader election | nodes exist for **multi-panel management** (a master pushing config to nodes, `/panel/api/nodes/*`), not for failover. There is no shared DB, no quorum, no replica; one panel process owns one SQLite/Postgres DB. |
| Webhooks / event push to your app | no outbound webhook. `{base}/ws` WebSocket and `POST /panel/api/mcp` exist for UI/agent use; notifications go only to Telegram/Discord/SMTP/WeChat. Poll the REST API. |
| Server-side pagination for inbounds | `/inbounds/list` returns everything; only clients have `/clients/list/paged`. |
| A per-client “suspend reason” | `enable:false` is a single boolean; the *reason* (quota vs expiry vs manual) must be inferred from `up+down >= total` / `expiry_time <= now` (`inbound_disable.go:73-80`). |
| Refund / billing / invoice primitives | none. The panel knows nothing about payments. |
| Traffic-shaping / per-client speed limit | not exposed (Xray policy levels exist internally but there is no API surface for per-client rate limits). |

## 11. Cheat sheet of the endpoints the integration needs

`{base}` = `webBasePath` (default `/`); `{sub}` = subscription listener base. Every `/panel/api` call answers `{success,msg,obj}` with HTTP 200.

| # | METHOD path | Purpose | Request keys |
|---|---|---|---|
| 1 | `GET {base}/csrf-token` | mint/refresh CSRF token | — |
| 2 | `POST {base}/login` · `POST {base}/logout` | session auth | `username,password,twoFactorCode` |
| 3 | `POST {base}/panel/api/setting/apiTokens/create` | mint Bearer token (preferred) | `name,scope,expiresAt` |
| 4 | `POST {base}/panel/api/setting/defaultSettings` · `/setting/all` | absolute `subURI`/`subJsonURI` (defaultSettings) · stored settings incl. `subEnable`,`subJsonEnable`,`subDomain`,`subPort`,`subPath` | — |
| 5 | `GET …/inbounds/list` · `/list/slim` · `/get/{id}` · `/options` | read inbounds | — |
| 6 | `POST …/inbounds/add` · `/update/{id}` · `/del/{id}` | manage inbounds (clients+enable ignored on update) | inbound JSON |
| 7 | `POST …/inbounds/setEnable/{id}` · `/{id}/resetTraffic` | toggle / reset inbound | `{"enable":bool}` |
| 8 | `POST …/clients/add` | create client + attach | `{"client":{…},"inboundIds":[…]}` |
| 9 | `POST …/clients/update/{email}` | patch client (expiry/quota/limit/enable) | subset of client keys |
| 10 | `POST …/clients/del/{email}` | delete client | `?keepTraffic=1` |
| 11 | `POST …/clients/{email}/attach` · `/detach` | add/remove inbounds | `{"inboundIds":[…]}` |
| 12 | `GET …/clients/get/{email}` · `/traffic/{email}` | record (incl. `subId`) / counters | — |
| 13 | `POST …/clients/resetTraffic/{email}` · `/onlines` · `/lastOnline` | reset / presence | — |
| 14 | `GET …/clients/links/{email}` · `/subLinks/{subId}` | share links (array of strings) | — |
| 15 | `GET …/clients/usageHistory/{email}` | windows + change log + per-node | — |
| 16 | `GET …/server/status` · `/history/{metric}/{bucket}` | host snapshot / time series | — |
| 17 | `GET …/server/getXrayVersion` · `/getPanelUpdateInfo` | installable xray tags / panel version | — |
| 18 | `GET {sub}{subPath}{subId}` · `{sub}{subJsonPath}{subId}` · `…/hwid-status` | subscription / config / HWID | — |

(`…` = `{base}/panel/api`; the per-area tables in §3, §4, §6, §7, §9 carry the full detail.)

## 12. PHP client pseudocode (exact flow)

```php
final class Xui {
  private string $base;      // https://panel.example.com:2053  (no trailing slash)
  private string $basePath = "";   // webBasePath: "/" -> "", "/xui/" -> "/xui"
  private ?string $cookie = null, $csrf = null, $token = null;
  private function send(string $method, string $url, ?array $json = null): array {
    $h = ["Accept: application/json", "X-Requested-With: XMLHttpRequest"];
    if ($this->token  !== null) $h[] = "Authorization: Bearer " . $this->token;
    if ($this->cookie !== null) $h[] = "Cookie: " . $this->cookie;
    if ($json !== null)         $h[] = "Content-Type: application/json";
    if (!in_array($method, ["GET","HEAD"], true) && $this->token === null && $this->csrf !== null)
      $h[] = "X-CSRF-Token: " . $this->csrf;

    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30,
      CURLOPT_POSTFIELDS => $json === null ? null : json_encode($json)]);
    $raw = curl_exec($ch);
    $status  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($raw, 0, $hdrSize);  $body = substr($raw, $hdrSize);
    curl_close($ch);
    // the session is a CLIENT-SIDE cookie store: it rotates on every save, keep the newest
    if (preg_match_all("/^Set-Cookie:\s*(3x-ui=[^;]+)/mi", $headers, $m) && $m[1]) $this->cookie = end($m[1]);
    return [$status, $body === "" ? null : json_decode($body, true)];
  }
  public function fetchCsrf(): void {
    [$s, $r] = $this->send("GET", $this->url("/csrf-token"));
    if ($s !== 200 || empty($r["obj"])) throw new RuntimeException("cannot mint CSRF token");
    $this->csrf = $r["obj"];
  }
  public function login(string $user, string $pass, string $otp = ""): void {
    $this->fetchCsrf();                       // 1. cookie + token1
    [$s, $r] = $this->send("POST", $this->url("/login"),
      ["username" => $user, "password" => $pass, "twoFactorCode" => $otp]);
    if ($s !== 200 || empty($r["success"])) throw new RuntimeException("login: " . ($r["msg"] ?? $s));
    $this->csrf = null;                       // 2. SetLoginUser clears the session -> token1 is dead
    $this->fetchCsrf();                       // 3. token2, same session
  }

  // 403 on a cookie session means stale CSRF: re-mint once and retry (what the SPA does)
  private function call(string $method, string $path, ?array $json = null): array {
    [$s, $r] = $this->send($method, $this->url($path), $json);
    if ($s === 403 && $this->token === null) { $this->fetchCsrf(); [$s, $r] = $this->send($method, $this->url($path), $json); }
    if ($s === 401) throw new RuntimeException("session expired");
    if ($s >= 400 || $r === null) throw new RuntimeException("HTTP " . $s . " on " . $path);
    if (empty($r["success"])) throw new RuntimeException($path . ": " . ($r["msg"] ?? "failed"));
    return $r;
  }
  public function logout(): void { $this->send("POST", $this->url("/logout")); $this->cookie = $this->csrf = null; }
  public function inbounds(): array { return $this->call("GET", "/panel/api/inbounds/list")["obj"]; }
  public function addClient(array $inboundIds, string $email, int $bytesQuota, int $expiryMs,
                            int $limitIp = 0, string $comment = ""): void {
    // id / password / auth / secret / subId are generated server-side: omit them
    $this->call("POST", "/panel/api/clients/add", ["inboundIds" => $inboundIds, "client" => [
      "email" => $email, "totalGB" => $bytesQuota,   // BYTES, 0 = unlimited
      "expiryTime" => $expiryMs,                     // unix MILLISECONDS, 0 = never
      "limitIp" => $limitIp, "enable" => true, "comment" => $comment,
    ]]);
  }
  public function client(string $email): array {
    return $this->call("GET", "/panel/api/clients/get/" . rawurlencode($email))["obj"] ?? [];
  }
  public function traffic(string $email): array {
    return $this->call("GET", "/panel/api/clients/traffic/" . rawurlencode($email))["obj"] ?? [];
  }

  // renewal: partial body, omitted keys keep their stored value; totalGB is ABSOLUTE
  public function renew(string $email, int $addBytes, int $newExpiryMs): void {
    $t = $this->traffic($email);
    $this->call("POST", "/panel/api/clients/update/" . rawurlencode($email), [
      "totalGB" => (int)($t["total"] ?? 0) + $addBytes,
      "expiryTime" => $newExpiryMs,
      "enable" => true,                       // clears a quota-disable
    ]);
  }
  public function setEnabled(string $email, bool $on): void {
    $this->call("POST", "/panel/api/clients/update/" . rawurlencode($email), ["enable" => $on]);
  }
  public function setLimit(string $email, int $limitIp, int $bytesQuota): void {
    $this->call("POST", "/panel/api/clients/update/" . rawurlencode($email),
      ["limitIp" => $limitIp, "totalGB" => $bytesQuota]);
  }
  public function deleteClient(string $email, bool $keepTraffic = false): void {
    $this->call("POST", "/panel/api/clients/del/" . rawurlencode($email) . ($keepTraffic ? "?keepTraffic=1" : ""));
  }
  public function onlines(): array    { return $this->call("POST", "/panel/api/clients/onlines")["obj"] ?? []; }
  public function lastOnline(): array { return $this->call("POST", "/panel/api/clients/lastOnline")["obj"] ?? []; }
  public function serverStatus(): array { return $this->call("GET", "/panel/api/server/status")["obj"] ?? []; }
  public function onlineHistory(int $bucket = 60): array {
    return $this->call("GET", "/panel/api/server/history/online/" . $bucket)["obj"] ?? [];
  }
  public function shareLinks(string $email): array {
    // ["vless://…","vmess://…"] — never rebuild these locally: REALITY sid/sni/spx are randomised per call
    return $this->call("GET", "/panel/api/clients/links/" . rawurlencode($email))["obj"] ?? [];
  }
  public function subscriptionUrls(string $email): array {
    $subId = $this->client($email)["client"]["subId"] ?? null;
    if (!$subId) throw new RuntimeException("client has no subId");
    // defaultSettings lazily fills absolute subURI/subJsonURI for THIS Host (setting.go:2176-2194);
    // /setting/all only echoes the stored value, which is empty until someone opens that page
    $set = $this->call("POST", "/panel/api/setting/defaultSettings")["obj"];
    return [
      "raw"  => rtrim($set["subURI"], "/") . "/" . $subId,          // https://host:2096/<random-path>/<subId>
      "json" => rtrim($set["subJsonURI"], "/") . "/" . $subId,      // valid only when subJsonEnable
    ];
  }
  public function fetchSubscription(string $subUrl): string {
    [$s, , $body] = $this->send("GET", $subUrl);   // public, no cookie needed (separate listener)
    if ($s === 404) throw new RuntimeException("subscription gone (client disabled or deleted)");
    if ($s !== 200) throw new RuntimeException("subscription HTTP " . $s);
    $plain = base64_decode($body, true);          // subEncrypt defaults to TRUE
    return $plain !== false ? $plain : $body;     // newline-joined vless:// vmess:// …
  }
  private function url(string $path): string { return $this->base . $this->basePath . $path; }
}
```

**Sale flow**: `login()` (or set a Bearer `token`) → `addClient()` → `client()` for `subId` → `shareLinks()` and/or `subscriptionUrls()` → persist `email`, `subId`, URL. Renewal `renew()`; suspension `setEnabled(false)`; churn `deleteClient($email, true)` when the counters must be kept.

## 13. Verification

- Route inventory cross-checked three ways: Go registration (`inbound.go:78-100`, `client.go:54-109`, `server.go:50-88`, `setting.go:83-110`, `index.go:44-54`), the OpenAPI document the panel serves (`frontend/public/openapi.json`, 211 paths), and the in-repo docs (`docs/content/docs/en/reference/api/`).
- Where the generated OpenAPI and a handler disagree, the handler is quoted (§2.1: a failed login is HTTP 200, not 400).
- Nothing here is inferred from 2.x documentation or third-party posts; every claim carries a `path:line` taken from the v3.12.0 tree.
