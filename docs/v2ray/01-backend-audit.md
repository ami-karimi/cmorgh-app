# V2Ray (3x-ui) Sales Module — Backend Audit

- Project root: `/Users/mac/PhpstormProjects/cmorgh-app`
- Audit date: 2026-12-10 · Read-only: no application code, routes or database were modified.
- Method: every statement below was read from the file at the cited `file:line`. Where a capability does **not** exist it is stated explicitly.

---

## 0. Executive summary (what blocks a V2Ray sale today)

| # | Finding | Evidence |
|---|---|---|
| 1 | `accounts` already has V2Ray columns (`uuid_v2ray`, `v2ray_config_uri`, `v2ray_id`, `v2ray_u_id`, `port_v2ray`, `protocol_v2ray`, `remark_v2ray`, `v2ray_transmission`, `v2ray_location`) but **no code reads or writes them** except `protocol_v2ray` in the admin create form, where the value is silently dropped. | `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/2026_01_01_000000_create_legacy_tables.php:20-38`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountCreate.php:57,273`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountProvisioningService.php:69-87` |
| 2 | There is **no 3x-ui/X-UI client at all**: no HTTP client, no inbound model, no credential storage. `VpnManagerService::toggleV2Ray` and `rechargeV2Ray` are empty stubs (`return true;` / empty body). | `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/VpnManagerService.php:106-110,345-353` |
| 3 | `nas` has V2Ray columns (`username_v2ray`, `password_v2ray`, `port_v2ray`, `cdn_address_v2ray`) but the admin server form neither renders nor saves the username/password, so a 3x-ui panel credential cannot be entered. | `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/ServerManager.php:36-37,76-77,142-144`; `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/2026_01_01_000000_create_legacy_tables.php:88-91` |
| 4 | Account creation provisions only WireGuard. For `service_group = v2ray` the account row is created and money is charged, but nothing is provisioned remotely and no config is returned to the user. | `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountProvisioningService.php:156-158`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountCreate.php:272-274` |
| 5 | Service-type migration to/from `v2ray` is rejected by an explicit whitelist. | `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Renewal/RenewalService.php:582-588` |
| 6 | The renewal page enables the V2Ray protocol card using the **L2TP** feature flag (`CREATE_OP_ACCOUNT`), not `CREATE_V2_ACCOUNT`. | `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Renewal/RenewalService.php:96-97` |
| 7 | The reseller (agent) creation form rejects `v2ray` outright: `service_group` rule is `in:wireguard,l2tp_cisco,openvpn`. | `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Agent/AccountCreate.php:100` |
| 8 | No permission/role tables and no policies directory: authorization is inline role-string checks plus 4 `radius.*` gates. | `/Users/mac/PhpstormProjects/cmorgh-app/app/Providers/AppServiceProvider.php:69-72`; no `/Users/mac/PhpstormProjects/cmorgh-app/app/Policies` directory exists |
| 9 | The mobile app uses a bespoke `mobile_tokens` table, not Sanctum; Sanctum serves only the `/api/v2` desktop panel. No V2Ray config endpoint exists. | `/Users/mac/PhpstormProjects/cmorgh-app/routes/api.php:14-32`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Utility/Tokens.php:14-36` |
| 10 | NAS/panel credentials are stored in plaintext; only the Telegram bot token is encrypted. | `/Users/mac/PhpstormProjects/cmorgh-app/config/app.php:98`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/TelegramBotSetting.php:48-53` |

---

## 1. Architecture

**Framework / stack** — `/Users/mac/PhpstormProjects/cmorgh-app/composer.json:8-21`: `php ^8.2`, `laravel/framework ^12.0`, `livewire/livewire ^4.3`, `laravel/sanctum ^4.3`, `nutgram/laravel ^1.7` (Telegram bot), `morilog/jalali ^3.5` (Jalali dates), `evilfreelancer/routeros-api-php`, `phpseclib/phpseclib`, `league/flysystem-{ftp,sftp-v3}`. **No V2Ray/Xray/3x-ui package is installed.**

**Service layer** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/`: flat classes, no interfaces except one contract:
- Domain services: `AccountProvisioningService`, `OrderFulfillmentService`, `StoreCheckoutService`, `VpnManagerService`, `WireguardService`, `MikrotikApiService`, `BankPaymentService`, `BankMessageService`, `PromotionService`, `NotificationService`, `TelegramNotificationService`, `ActivityLogger`, `AccountAuditLogger`.
- Sub-namespaces: `Backup/`, `Dashboard/`, `Mobile/`, `Radius/`, `Reconciliation/`, `Renewal/`, `System/`, `Telegram/`, `WireGuard/`.
- Only binding: `App\Contracts\WireGuardInfoProvider` → `App\Services\WireGuard\MikrotikWireGuardInfoProvider` — `/Users/mac/PhpstormProjects/cmorgh-app/app/Providers/AppServiceProvider.php:50-52`.
- Conventions: static methods for cross-cutting actions (`VpnManagerService::toggleAccount`), instance methods resolved with `app(X::class)` inside Livewire components, results returned as `['status'=>bool,'message'=>string]`.

**Global helpers** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Helper/Helper.php`: `setting($key,$default)` (7), `recon_bytes()` (12), `recon_jalali()` (27). Autoloaded twice: `composer.json:38-40` (`files`) and `AppServiceProvider.php:54-56` (`require_once`). A second, largely dead helper class exists at `/Users/mac/PhpstormProjects/cmorgh-app/app/Utility/Helper.php` (`generateUsername` 20-27, `AccountConfig` 33-130, and a broken `s()` at 140-144 that calls a non-existent `GetSettings()`).

**Settings** — model `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Setting.php`: table `settings` (`key`,`group`,`value`,`type`, no timestamps, 9-13), `get()` caches forever per key (14-26), `set()` updates and forgets the cache (28-35). Keys that matter here: `CREATE_WG_ACCOUNT`, `CREATE_OP_ACCOUNT`, `CREATE_V2_ACCOUNT` (default `0`, written at `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/SiteSettings.php:42-44,68-70`), `MAINTENANCE_MODE`, `SITE_TITLE`, `SITE_LOGO`.

**Providers / middleware** — one provider only. `/Users/mac/PhpstormProjects/cmorgh-app/bootstrap/app.php:8-29`: routes web/api/console, health `/up`, global middleware `ConvertPersianNumbers` + `CheckMaintenanceMode`, aliases `is_admin` (IsAdmin), `is_reseller` (IsReseller), `is_customer` (IsCustomer). Role checks are hard-coded inside the middleware: `/Users/mac/PhpstormProjects/cmorgh-app/app/Http/Middleware/IsAdmin.php:15`, `IsReseller.php:14`, `IsCustomer.php:15` (each also requires `is_active === 1`). `CheckMaintenanceMode` whitelists `login`, `admin*`, `up`, `api/message` (line 30). `CheckAgentDomain` exists (`/Users/mac/PhpstormProjects/cmorgh-app/app/Http/Middleware/CheckAgentDomain.php:9`) but is **never registered or used**.

**Route files**
- `/Users/mac/PhpstormProjects/cmorgh-app/routes/web.php` (186 lines): `/` (10), `/downloads*` (12-14), `/sub/{hash}` public account page (16), `/t/{token}` mobile panel login (20), `/telegram/panel-login/{token}` (26), guest `/login` (31-34), public `/download-wg/{profile}` (38-59), auth group `/logout`+`/dashboard` (63-79), customer prefix (81-97), public `/store` (99), reseller prefix (102-124), admin prefix (127-187).
- `/Users/mac/PhpstormProjects/cmorgh-app/routes/api.php`: `/api/message` bank/SMS webhook (6); `/api/v2` Sanctum desktop (9-21); `/api/mobile` bespoke token API (24-33).
- `/Users/mac/PhpstormProjects/cmorgh-app/routes/telegram.php` (110 lines): **not** listed in `bootstrap/app.php:9-14`; it is loaded by Nutgram because `/Users/mac/PhpstormProjects/cmorgh-app/config/nutgram.php:17` sets `'routes' => true`.
- `/Users/mac/PhpstormProjects/cmorgh-app/routes/console.php` is passed as `commands:` at `bootstrap/app.php:12` and therefore also hosts `Schedule::` definitions (see §10).

**Auth / session / API tokens** — `/Users/mac/PhpstormProjects/cmorgh-app/config/auth.php:40-49`: `web` = session, `api` = sanctum, single `users` eloquent provider (68-72). `.env`: `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database` (`/Users/mac/PhpstormProjects/cmorgh-app/.env:33,41,43`). `User` uses `HasApiTokens` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/User.php:18`); Sanctum tokens are minted in `/Users/mac/PhpstormProjects/cmorgh-app/app/Http/Controllers/Pc/AuthController.php:36` and consumed by `auth:api` (`routes/api.php:14`). The Android app does **not** use Sanctum: `Mobile\AuthController::sign_in` issues rows in `mobile_tokens` via `App\Utility\Tokens` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Utility/Tokens.php:14-36`, 1-hour TTL) and every `/api/mobile/*` call re-validates that token.

## 2. Users and roles

**Role values** — `users.role` enum `manager|admin|agent|sub_agent|customer` (`/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/0001_01_01_000000_create_users_table.php:16`), mirrored as constants `User::ROLE_*` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/User.php:20-24`), Persian labels (27-36), badge CSS (42-52), and enum `App\Enums\Role` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Enums/Role.php:4-21`). `User::hasRole(Role)` compares a single value (240-243). Legacy databases may also contain the value `user`, which chain loops treat as customer-equivalent (e.g. `Group.php:39`).

**`users` columns** (base migration 12-31 + later additions): `id, phone, creator, role, name, email, telegram_id, email_verified_at, password, is_active, discount_percent(5,2), sub_agent_markup(5,2), remember_token, custom_domain, brand_name, brand_logo, domain_status, timestamps`. `username` was dropped in `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/2026_12_05_000015_drop_username_from_users.php`.

**Creator / parent chain** — `User::parentAgent()` = `belongsTo(User,'creator')` (`User.php:64-67`). Other relations: `accounts()` hasMany `Accounts` on `creator` (281-284), `vpnAccounts()` belongsToMany via `user_accounts` (130-132), `store()` (184-187), `bankAccounts()` (190-193), `financials()` hasMany `Financial` on `for` (245-248). `phone()` mutator normalises Persian/Arabic digits to `+98…` (164-169,195-219); `dashboard_url` picks admin/reseller/customer dashboard (222-237). **There are no Eloquent query scopes on `User`.**

**Permissions system** — there is **no** `permissions`/`roles`/`model_has_roles` table, **no** `app/Policies` directory and **no** `Gate::before`. Authorization is:
- 4 gates for the RADIUS center only: `radius.view|manage|audit|tools` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Providers/AppServiceProvider.php:69-72`), consumed via `Gate::authorize` in `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/Radius/RadiusCenter.php:56,123,139…`.
- One plain policy object for reconciliation: `App\Services\Reconciliation\ServerAccessPolicy::authorize()` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Reconciliation/ServerAccessPolicy.php:15`).
- Everywhere else: inline `in_array($user->role, [...])` — e.g. `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/OrderFulfillmentService.php:24-26`, `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/StoreCheckoutService.php:166`, `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Group.php:39,46,72`, `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Renewal/RenewalService.php:132-143`.

**How a reseller is scoped to its own customers** — the network is “self + direct children + grandchildren”, recomputed ad hoc in several places:
- `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Renewal/AccountAccessService.php:66-74` `resellerNetworkIds()`; used by `canManage()` (32-51): reseller ⇒ `account.creator ∈ network`, customer ⇒ membership in `user_accounts`.
- `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Agent/AccountManager.php:104-114` `getAllowedIds()` then `Accounts::whereIn('creator', …)` (114).
- Pricing walks the creator chain upward with a cycle guard — `Group::getFinalPriceFor()` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Group.php:19-34`).
- Per-agent price overrides live in `agent_plan_prices`; per-agent hidden plans in `agent_hidden_groups` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/AgentHiddenGroups.php:7-12`), enforced in `StoreCheckoutService::quote` (17-19), `RenewalService::availableGroups` (124-127) and `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Store/Storefront.php:69`.

## 3. Plans / packages (`groups`)

**Table** — created `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/2026_01_01_000000_create_legacy_tables.php:107-122`; `service_group` added by `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/2026_12_08_000001_add_service_group_to_groups_table.php:16-22`. Columns: `id, first_login(1), sort_order, group_volume (GB; 0 = unlimited), charge_id, group_type ('expire'|'volume', legacy), price, price_reseler, name, expire_type enum(no_expire,minutes,hours,days,month,year), expire_value, multi_login, is_enabled, timestamps, service_group(string 30, indexed)`.

**Columns that do NOT exist but matter for V2Ray:** no `mikrotik_speed`, no `protocol_v2ray`, no inbound/SNI/flow. `Group::getMikrotikSpeedAttribute()` is a computed accessor that derives `"{x}M/{x}M"` from the linked `Charge` row name and defaults to `10M/10M` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Group.php:112-129`).

**Plan types** — `isVolumePlan()` = `group_volume > 0` (191-194), `isUnlimitedPlan()` (196-199), `planType()`/`planTypeLabel()` (201-209), `durationLabel()` (211-234), `startPolicyLabel()` (236-245), `volumeLabel()`/`usersLabel()` (247-259), scope `forPlanType()` (282-287).

**Service groups that exist** — `Group::normalizeServiceGroup()` (`Group.php:135-146`) produces exactly four canonical values: `wireguard` (`wg`), `v2ray` (`xray`), `openvpn` (`ovpn`), `l2tp_cisco` (`l2tp`, `l2tp-cisco`, `cisco`, `radius`). `inferServiceGroupFromName()` (148-167) is the legacy name fallback (Persian “وایرگارد” plus english substrings); `resolvedServiceGroup()` (173-183) prefers the explicit column; `scopeForServiceGroup()` (261-280) matches the column **or** legacy names when empty; `applyLegacyNameFilter()` (289-316) lists the exact LIKE patterns. DNS is a **separate** product line with its own tables (`dns_plans`, `dns_nodes`, …), not rows in `groups`.

**Pricing chain (agent pricing)**
- `getFinalPriceFor(User)` — agent purchase price: starts at `price_reseler`, walks the chain, applies the root node's `discount_percent`, adds parent `sub_agent_markup` for `sub_agent` nodes, then a `plan_discount` promotion quote — `Group.php:15-58`.
- `getBaseSellingPriceFor(?User)` — retail price: `price` for admin/manager; otherwise the first non-zero `agent_plan_prices.selling_price` found walking up the chain, else `price`, floored by the agent's purchase price — `Group.php:68-107`.
- `getSellingPriceFor(?User)` — `getBaseSellingPriceFor` + promotion quote, floored by `getFinalPriceFor` for agent/sub_agent — `Group.php:61-66`.
- `User::getGroupPrice($group)` — older duplicate that reads `agent_plan_prices` only for `$this->parentAgent->id` — `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/User.php:83-100`.
- `agent_plan_prices (id, agent_id, group_id, selling_price)` — created `.../create_legacy_tables.php:336-345`; model `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/AgentPlanPrice.php:7-14`; read via raw `DB::table` in `Group.php:88` and `User.php:94`; written by `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Agent/AgentSettingsManager.php:14,35` (per-plan price tab).

**Where V2Ray plans are created/edited today** — only `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/GroupManager.php`: validation allows `service_group in:wireguard,l2tp_cisco,openvpn,v2ray` (66), `edit()` reads `resolvedServiceGroup()` (47), and `save()` refuses a protocol change when accounts already use the group (72-79). `save()` writes only generic group fields (82-102) — nothing V2Ray-specific. A price change is audited with action `update_group_price` (104-114).

**Plan visibility gate in the creation wizard** — `ManagesAccountCreation::v2rayPlansExist()` searches for an enabled group whose **name** contains `v2ray` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Concerns/ManagesAccountCreation.php:96-107`), and the V2Ray card is admin-only (81-91). It ignores `groups.service_group`, so a correctly tagged V2Ray plan whose name lacks the string never appears.

## 4. Servers (`nas`)

**Model** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Nas.php`: table `nas` (8), `$guarded = []` (10), casts `is_enabled|in_app|unlimited` (12-16), `server_type` accessor/setter tolerating legacy strings and new JSON arrays (19-38), `scopeSupportsProtocol()` = `where('server_type','like','%protocol%')` (41-44), `getUsersOnline()` joins `radacct` on `nasipaddress` (46-49). **No relation to `Accounts`, no V2Ray accessors, no `capacity` attribute.**

**Columns** — `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/2026_01_01_000000_create_legacy_tables.php:73-103`: `mikrotik_server, mikrotik_domain, mikrotik_port, mikrotik_username, mikrotik_password, ssh_username, ssh_password, ssh_port, ssh_server, config, flag, in_app, unlimited, password_v2ray, port_v2ray, username_v2ray, cdn_address_v2ray, openvpn_profile, server_type, name, server_location, server_location_id, l2tp_address, secret, ipaddress, description, is_enabled, timestamps`. The `mikrotik_*` connection columns were re-added idempotently by `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/2026_11_15_000003_add_mikrotik_api_fields_to_nas.php:15-28` (`mikrotik_port` default 443, `mikrotik_password` text).

**Credential storage / encryption** — plaintext. `mikrotik_password` is a `text` column with no cast or mutator, read directly by `MikrotikApiService::__construct` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/MikrotikApiService.php:33-34`). The only encrypted secret in the codebase is the Telegram bot token (`Crypt::encryptString` attribute cast, `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/TelegramBotSetting.php:48-53`), plus backup-file encryption (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Backup/BackupEncryptionService.php:26-62`). App cipher is `AES-256-CBC` (`/Users/mac/PhpstormProjects/cmorgh-app/config/app.php:98`).

**How WireGuard servers differ** — the same `nas` row is reused: `server_type` must contain `wireguard` (`scopeSupportsProtocol`, used in `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountProvisioningService.php:41` and `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Renewal/RenewalService.php:591`), and the router is driven over RouterOS REST by `MikrotikApiService`. Per-client state is **not** on `nas`; it lives in `wireguard_users` (`user_id`→account, `server_id`→nas, `public_key`, `client_private_key`, `user_ip`, `profile_name`, `config_limit`, `rx`, `tx`, `is_enabled` — `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/WireGuardUsers.php:10-20`).

**Reusable pieces for a 3x-ui instance** — a `nas` row with `server_type = ['v2ray']` already provides: panel host (`ipaddress`/`mikrotik_domain`), panel port (`port_v2ray`), panel login (`username_v2ray`/`password_v2ray` — currently uneditable), subscription/CDN host (`cdn_address_v2ray`), `is_enabled`, and `scopeSupportsProtocol('v2ray')` for allocation queries. What is **missing**: panel path (`/panel` vs `/`), API token, TLS-verify flag, inbound definitions, per-instance API version, health/usage sync.

**Server admin UI gap** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/ServerManager.php` declares `public $username_v2ray, $password_v2ray, $port_v2ray, $cdn_address_v2ray` (36-37) and fills them on edit (76-77), but `save()` persists only `port_v2ray` and `cdn_address_v2ray` (142-144). Also `serverCards()` reads a non-existent `capacity` column (`/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Concerns/ManagesAccountCreation.php:236-248`), so capacity silently defaults to 250.

## 5. Accounts / services

**`Accounts` model** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Accounts.php`: table `accounts` (9), `$guarded = []` (10), casts `disabled_at, quota_exhausted_at, archived_at, expire_date, first_login` (12-18). Relations: `group()` (21-24), `panelUser()`/`creatorUser()` both `belongsTo(User,'creator')` (25-33), `wireguardUser()` hasOne `WireGuardUsers` on `user_id` (35-38), `users()` belongsToMany via `user_accounts` (84-87), `customer` accessor = first related user (89-92). Helpers: `formatBytes()` (41-53), used/max/remaining/percentage accessors (54-81), `is_online` via `radacct` (95-106), `public_hash` (108-115), `subscription_url` (120-123).

**`user_accounts` pivot** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/UserAccounts.php` (table `user_accounts`, `$guarded=['id']`); schema `id, user_id, account_id, timestamps, unique(user_id,account_id)` (`.../create_legacy_tables.php:176-184`).

**`accounts` columns** — `.../create_legacy_tables.php:17-69` (relevant subset): `id, wg_server_id, uuid_v2ray, v2ray_config_uri, tg_group_id, limited, flag, config, in_app, phonenumber, group_id, v2ray_location, upload_usage, download_usage, usage, max_usage (default 80e9), v2ray_transmission, port_v2ray, remark_v2ray, protocol_v2ray, v2ray_id, service_group (default 'l2tp_cisco'), creator, is_enabled, name, email(unique), username(20), telegram_id(unique), expire_date, first_login, expire_type enum, expired, v2ray_u_id, role, can_create_wg, can_create_op, can_create_v2, expire_value, exp_val_minute, is_online, expire_set, multi_login, password, incom, default_password, creadit, timestamps, softDeletes`. Lifecycle columns (`disabled_at`, `quota_exhausted_at`, `archived_at`, `public_token`) were added by `2026_12_05_000010/000011` and `2026_12_06_000016`.

**How a V2Ray account is stored today** — exactly like an L2TP row: `service_group='v2ray'`, `username`/`password`, `group_id`, `max_usage`, `expire_*`. The V2Ray columns are **never populated**: `protocol_v2ray|uuid_v2ray|v2ray_config_uri` appear only in `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountCreate.php:57,273,323` and in the dead `/Users/mac/PhpstormProjects/cmorgh-app/app/Utility/Helper.php:36,117`. `prepareAccountData()` builds `configData` with no V2Ray key (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountProvisioningService.php:69-87`), so `$overrides['protocol_v2ray']` from the form is dropped. There is no remote-id link in use (`v2ray_id`, `v2ray_u_id` are legacy integers written nowhere).

**Username generation**
- Default: `'usr_' . strtolower(Str::random(6))`, validated by `/^[A-Za-z0-9_-]{1,20}$/` — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountProvisioningService.php:24-27`.
- UI “random” button: `strtolower(Str::random(6)) . random_int(10,99)` with a uniqueness loop against `accounts.username`; password is 6 digits — `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Concerns/ManagesAccountCreation.php:732-741`.
- Bulk: `prefix . Str::random(5) . random_int(10,99)` with uniqueness loop — `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountCreate.php:308-312`.
- Legacy static generator `prefix + 5 digits` — `/Users/mac/PhpstormProjects/cmorgh-app/app/Utility/Helper.php:20-27`.
- Uniqueness relies on form validation (`unique:accounts,username`, e.g. `AccountCreate.php:91`) plus a **non-unique** index (`2026_12_05_000010_ensure_schema_and_indexes.php:62`) — there is a race window.

**Full purchase / creation flow (step by step)**
1. Entry points: admin `/admin/accounts/create` (`routes/web.php:155`), reseller `/reseller/account/create/{customer_id?}` (`routes/web.php:120`), store purchase `/store` (`routes/web.php:99`) → `StoreCheckoutService`.
2. Wizard state machine in `ManagesAccountCreation`: 4 steps via `stepStates()` (366-405), protocol cards in `protocolDefinitions()` (55-94), `planCards()`/`serverCards()` (211-263), `setServiceGroup()` (692-710), submit gate `primaryAction()` (754-776).
3. Validation + feature-flag map `wireguard→CREATE_WG_ACCOUNT`, `l2tp_cisco|openvpn→CREATE_OP_ACCOUNT`, `v2ray→CREATE_V2_ACCOUNT` — `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountCreate.php:198-209`.
4. Customer resolution: `me` → virtual archive customer created with `firstOrCreate(email='archive_{agent}@local.system')` (226-231); numeric id → existing user; `new` → an **unsaved** `new User([...])` (236-243). Bulk always uses the archive customer (244-250).
5. `DB::beginTransaction()` in the component (line 259), then a loop over 1..N accounts (307-345).
6. `AccountProvisioningService::prepareAccountData()` (`21-100`): normalise protocol, pick a WireGuard server **only** for wireguard (36-62), `max_usage = group_volume * 1024^3`, expiry from `ExpirationPolicy::newAccountValues()` (64-66); returns `['configData'=>…,'userData'=>…]`.
7. `AccountProvisioningService::createFullAccount()` (`105-164`): own `DB::transaction` (107) → create `User` (role `customer`, `creator` = actor) if needed (113-123) → strip `speed_limit` (not an `accounts` column, 129-132) → `Accounts::create` with `creator = user.id` (133-134) → insert `user_accounts` (136-141) → optional cascade debit (145-152) → `provisionWireguard()` **only when** `service_group === 'wireguard'` (156-158) → `ActivityLogger::log` (160).
8. Money: `VpnManagerService::processCascadePayment()` (`166-300`) locks all wallets in sorted id order (231-238), verifies `Financial::lockedBalance()` for customer and each agent (240-258), then writes `financial` rows — customer `minus` at selling price (266-275) and one `minus` per agent at `getFinalPriceFor` (279-297).
9. Success payload: `buildResultAccount()` (`ManagesAccountCreation.php:802-840`) — WireGuard config text/URL/QR and RADIUS hosts only; **no V2Ray branch**.
10. Commit (`AccountCreate.php:347`) or `DB::rollBack()` + `failWithException()` (351-357).

**Order path (store)** — `StoreCheckoutService::create()` writes a `store_orders` row with `fulfillment_state='waiting'` and an `agent_costs` snapshot, then `capture()` for wallet or `BankPaymentService::createRequest()` for bank (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/StoreCheckoutService.php:37-92`); after commit it calls `OrderFulfillmentService::attemptNow()` (91).

**Transaction boundaries**
- Manual creation: outer transaction in the Livewire component (`AccountCreate.php:259`) + inner `DB::transaction` in `createFullAccount` (`AccountProvisioningService.php:107`) → nested transactions are savepoints, so the outer rollback undoes everything.
- External provisioning happens **inside** that DB transaction (WireGuard peer at `AccountProvisioningService.php:157`). The order path deliberately differs: it persists the claim first (`OrderFulfillmentService.php:37-44`) and converts a failure into a state (`84-94`).

**Idempotency**
- Orders: unique `checkout_key` with row reuse (`StoreCheckoutService.php:42-46`; column `2026_11_12_000002:69`), `capture()` returns early when `paid_at` is set (78-79), fulfillment claim check (`OrderFulfillmentService.php:39`).
- Renewal: `request_token` unique column with completed/processing short-circuit (`RenewalService.php:282-298`).
- Manual account creation: **none** — no request token, and `accounts.username` has no unique constraint in the DB, so a double submit can create two accounts.

**Failure handling**
- `provisionWireguard()` deletes the just-created peer when the DB insert fails (`AccountProvisioningService.php:181-202`).
- The component catches `Throwable`, rolls back, reports, and shows a sanitised Persian message with opt-in technical detail (`ManagesAccountCreation.php:876-902`).
- Order fulfillment distinguishes `failed` from `requires_review` and only auto-retries when no external side effect could have occurred (`OrderFulfillmentService.php:84-94`); admin retry is guarded by `StoreOrder::can_retry_fulfillment` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/StoreOrder.php:17-24`).

## 6. Orders / payments / wallet

**Wallet ledger `financial`** — base schema `id, creator, for (indexed), description, type enum(plus,minus,plus_amn,minus_amn), attachment, approved, price, timestamps` (`.../create_legacy_tables.php:146-158`), extended with `store_order_id, entry_kind, bonus_topup_id` and `unique(store_order_id, for, entry_kind)` (`2026_11_12_000002_add_promotions_and_order_payments.php:80-91`), plus `top_up_request_id` unique (`2026_12_05_000010:129-133`). `for` = wallet owner, `creator` = acting user.
- `Financial::lockedBalance(int $userId)` — `lockForUpdate()` read of `plus`/`minus` rows with `approved=1`; **the caller must already hold the user row lock** (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Financial.php:13-17`).
- `User::getBalanceAttribute` — the same sum without locking (250-257); `getDebtBalanceAttribute` uses the `*_amn` types (258-273).

**`store_orders`** — base `.../create_legacy_tables.php:161-173` + `payment_method, original_price, discount_amount, promotion_id, paid_at, agent_costs(json), fulfillment_state, fulfillment_error, fulfillment_started_at, checkout_key(unique)` (`2026_11_12_000002:60-69`). Model `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/StoreOrder.php`: fillable (11-13), `can_retry_fulfillment` (17-24), status/fulfillment labels (26-42), relations `bankPayment()`, `group()`, `user()`, `agent()`, `account()` (54-74).

**Money movement — `StoreCheckoutService`** (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/StoreCheckoutService.php`)
- `quote()` (14-35): hidden-group check, `getBaseSellingPriceFor`, promotion quote, floor = agent final price, drops the coupon when it would eat the margin.
- `create()` (37-73): method whitelist `wallet|bank|receipt`, checkout-key reuse, price-drift guard, bank minimum 1000, `agent_costs` snapshot (151-162), promotion `reserve()`, then `capture()` or `BankPaymentService::createRequest()`.
- `capture()` (76-92): locks order + user, checks `Financial::lockedBalance`, writes a `minus` row with `entry_kind='order_payment'`, sets `paid_at`, redeems the promotion, then `DB::afterCommit(fn () => attemptNow(...))`.
- `approveReceipt()` (94-121): pre-checks every agent's balance, credits the customer with `entry_kind='receipt_credit'`, then `capture()`.
- `rejectReceipt()` (123-132) and `refund()` (134-149): refund writes a `plus` row with `entry_kind='order_refund'` and is refused when an account was issued or fulfillment is `processing`.

**Wallet top-ups / bank** — `topup_requests` (`2026_09_04_091034`), extended with `matched_bank_message_id, matched_at, match_type, settled_at, rejection_reason, active_payable_amount` (`2026_11_12_000001_complete_bank_payment_workflow.php:26-63`) and `purpose, store_order_id(unique), bonus_amount, bonus_promotion_id, expected_account_number` (`2026_11_12_000002:72-78`). `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/BankPaymentService.php`: `createRequest` (16), `cancelRequest` (65), `approve` (80), `reject` (89), `match` (106), `withinPaymentWindow` (135), `processMessage` (146), `processPending` (183), `credit` (209 — writes the `plus` financial row), `audit` (242 — writes `audit_logs` for entity `topup_request`). Bank messages are deduplicated by `deduplication_key` (`2026_12_05_000010:135-142`); the webhook is `POST /api/message` (`routes/api.php:6`).

**`Charge` name collision** — `App\Models\Charge` is a **RADIUS bandwidth profile**, not a wallet charge: tables `charge_lists` + `charge_role` (`.../create_legacy_tables.php:125-144`), model with `$timestamps=false` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/Charge.php:9-17`). Admin “charge” pages edit these lists (`routes/web.php:150,178`).

**Agent cascading payment** — `VpnManagerService::processCascadePayment()` (`166-300`) is the single implementation used by creation and renewal; the order path replays the `agent_costs` JSON snapshot instead (`OrderFulfillmentService.php:60-74`) so a later price change cannot alter an already-paid order.

**Promotions** — `promotions` + `promotion_redemptions` (`2026_11_12_000002:30-51`); `PromotionService::quote|reserve|redeem|release` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/PromotionService.php:19,60,71,79`); redemption keyed by `(promotion_id, context, reference_id)` with context `order` (`StoreCheckoutService`) and `plan_discount` (`Group.php:56,64`).

**Refunds** — only order refunds exist (`StoreCheckoutService::refund`). Renewal and manual creation have **no** refund path: wallet debits and the account update share one DB transaction, so a failure rolls back, and a failed renewal is recorded as a `renewal_operations` failure row.

## 7. Renewal / migration

**Files** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Renewal/RenewalService.php` (1142 lines), `ExpirationPolicy.php`, `AccountAccessService.php`, `FirstLoginActivationService.php`; model `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/RenewalOperation.php` over `renewal_operations` (`account_id, actor_id, actor_role, type(renewal|migration), status(processing|completed|failed|rolled_back), request_token(unique), from/to_group_id, from/to_service_group, from/to_expire_date, price, payload json, failure_reason, completed_at`).

**UI** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Shared/RenewServicePage.php`, mounted at `routes/web.php:92` (customer), `:122` (reseller), `:156` (admin).

**Quote** (`RenewalService::quote`, 154-261) — re-validates access (`canManage`), group enabled, requested protocol/plan-type match (173-181), hidden groups (183-186), migration permission (188-190), migration feasibility (192-205), `multi_login` vs existing WireGuard peers (207-213), pricing (215) and expiration preview (220). Returns `allowed / errors / warnings / operation / requires_confirmation / pricing / expiry / comparison`.

**Execute** (`274-424`) — `request_token` idempotency (282-298) → quote outside the transaction (301-310) → migration requires `confirm_migration` (312-318) → inside `DB::transaction`: re-lock the account (325), re-quote (326), `beginOperation()` (336 → 1098-1130), dispatch to `executeRenewal` or `executeMigration` (338-342), mark the operation completed (346-350), `ActivityLogger::log` (352-359), `AccountAuditLogger::renewal` (361-369). On `Throwable`: a `renewal_operations` row with `failed|rolled_back` (383-408) plus an audit row `account.renewal_failed|account.migration_failed` (410-420).

**Normal renewal** (`executeRenewal`, 426-438): `charge()` → `ExpirationPolicy::apply($account,$group,false)` → `$account->service_group = $group->resolvedServiceGroup()` (a same-protocol renewal still rewrites the protocol) → `VpnManagerService::applyRechargeToServer()` → `VpnManagerService::toggleAccount($account,true)`.

**Migration** (`executeMigration`, 447-551) — two-phase with compensation:
1. Target WireGuard: `provisionWireguardForAccount()` on the least-loaded server (456-459, `610-635`). Otherwise: remove **every** old WireGuard peer with `removeClientVerified()` and abort if any removal fails (461-477).
2. `charge()` (479), then rotate `password`/`default_password` when leaving WireGuard (481-486).
3. `ExpirationPolicy::apply(..., true)`, persist `service_group` (488-490), retire the old identity — `retireRadiusIdentity()` deletes `radcheck`/`radreply` rows (637-652) or deletes `wireguard_users` rows and closes `radacct` sessions (492-497, 654-666).
4. On any throw: remove the new peer, rebuild the removed ones (`rebuildClient`), then throw `MigrationRollbackException` carrying `compensated` + `compensationErrors` (506-550).

**Where V2Ray is stubbed / blocked in renewal**
- `migrationFeasibility()` whitelists only `wireguard|l2tp_cisco|openvpn` and otherwise returns “تغییر نوع سرویس به این پروتکل در حال حاضر پشتیبانی نمی‌شود.” — `582-588`.
- `applyRechargeToServer('v2ray')` → `rechargeV2Ray()`, an **empty method with TODO comments** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/VpnManagerService.php:345-353`.
- `connectionDetails()` has only a WireGuard branch plus a RADIUS fallback (`668-707`), so a V2Ray service would be handed L2TP hosts as its “connection details”.
- `availableProtocols()` lists `v2ray` (92) but derives `enabled` from `CREATE_OP_ACCOUNT` for every non-WireGuard protocol (96-97).
- `groupProtocol()`/`accountProtocol()` already normalise `v2ray` correctly (45-58) and `config/renewal.php:30-35` already labels it — only the layers below the quote are missing.

## 8. `VpnManagerService` — exact stubs and call sites

File: `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/VpnManagerService.php` (505 lines), a static facade over all protocol side-effects.

| Method | Lines | State |
|---|---|---|
| `toggleAccount(Accounts,$status=null)` | 26-64 | Real dispatcher on `service_group`: `wireguard`, `v2ray`, `l2tp\|openvpn`, else `true`. Persists `is_enabled` and writes `ActivityLogger`. |
| `toggleWireguard()` (private) | 69-104 | Real — finds the `wireguard_users` row by `user_id`, toggles the peer on the router, mirrors `is_enabled`. |
| `toggleV2Ray()` (private) | 106-110 | **STUB** — a comment plus `return true;`. No HTTP call, no state change. |
| `toggleRadius()` (private) | 112-116 | **STUB** — a comment plus `return true;`. |
| `applyRechargeToServer()` | 119-127 | Dispatcher: `wireguard→rechargeWireguard`, `v2ray→rechargeV2Ray`, `l2tp\|l2tp_cisco\|openvpn→rechargeRadius`. |
| `rechargeAccount()` | 129-164 | Legacy wrapper → `RenewalService::execute(..., source:'legacy')`; refuses protocol changes with `requires_confirmation` (144-150). |
| `processCascadePayment()` | 166-300 | Real (wallet locking + ledger). |
| `rechargeWireguard()` (private) | 310-332 | Real — resets `rx/tx`, rewrites `config_limit`, pushes the speed to the router. |
| `rechargeRadius()` (private) | 337-340 | **EMPTY BODY**. |
| `rechargeV2Ray()` (private) | 345-353 | **STUB** — only comments describing the intended 3x-ui steps (get connection, `POST /xui/API/inbounds/updateClient`, reset up/down, GB→bytes, expiry→ms). |
| `changeWireguardServer()` | 367-375 | Delegates to `WireGuardServerMigrationService`. |
| `deleteAccount()` | 404-504 | Real for WireGuard; for any other protocol it logs `حذف اکانت با پروتکل غیر وایرگارد … فقط از دیتابیس` and deletes DB rows only (442-444). |

**Call sites (complete)**
- `toggleAccount`: `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Renewal/RenewalService.php:435`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Console/Commands/DisableExpiredAccounts.php:38`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Console/Commands/SyncWireguardUsage.php`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountDetails.php`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Agent/AccountDetail.php`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Agent/AccountManager.php`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Telegram/Handlers/AdminAccountActionHandler.php`; `/Users/mac/PhpstormProjects/cmorgh-app/app/Telegram/Handlers/AgentAccountActionHandler.php`.
- `rechargeAccount`: `Admin/AccountDetails.php`, `Agent/AccountDetail.php`, `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Customer/Dashboard.php`, both Telegram renewal conversations, `Telegram/Handlers/AdminAccountActionHandler.php`.
- `processCascadePayment`: `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountProvisioningService.php:147`, `RenewalService.php:565`.
- `applyRechargeToServer`: `RenewalService.php:434` only.
- `deleteAccount`: `/Users/mac/PhpstormProjects/cmorgh-app/app/Jobs/DeleteExpiredUsersJob.php`.

Consequence: for a `v2ray` account, `toggleAccount` returns `true` and flips `is_enabled`, `applyRechargeToServer` does nothing, and `deleteAccount` never touches a panel — **the panel is never contacted anywhere in the codebase**.

## 9. Notifications

**In-app** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/NotificationService.php`: `send()` (8-12), `audience()` (13-17), `admins()` (18-21), `event()` = user + admins (22-26). Table `user_notifications` (`type, audience, title, message, action_url, data`) + `user_notification_reads`; `UserNotification::scopeVisibleTo()` maps role → audience (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/UserNotification.php:12-23`). Bell UI: `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Shared/NotificationBell.php`.

**Account lifecycle alerts already wired** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Observers/AccountObserver.php:13-40` fires `account.status`, `account.username`, `account.password`, `account.volume_finished`, `account.expired` to admins, owner and creator (42-48). A V2Ray account inherits all of them automatically.

**Telegram** — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/TelegramNotificationService.php` (593 lines): `notify()` (132), `recipientsFor(TelegramNotificationEvent)` (116), `ensureEventSettings()` (514) seeding `telegram_notification_settings`, `sendLog()` with retries (259), `retryLog()` (499). Low-level client `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Telegram/TelegramClient.php` (connect timeout 5, per-request timeout, throws `TelegramApiException`). Config `/Users/mac/PhpstormProjects/cmorgh-app/config/telegram-notifications.php`: master switch, `queue` (default), `tries 4`, `backoff [30,120,600]`, timeouts, log retention.

**How to plug a new alert** — two established patterns:
1. Domain event + listener, registered explicitly in `/Users/mac/PhpstormProjects/cmorgh-app/app/Providers/AppServiceProvider.php:90-100` (e.g. `StoreOrderChanged` → `SendOrderTelegramNotification`).
2. Direct `NotificationService::event(...)` for in-app, plus a `TelegramNotificationEvent` case and its `telegram_notification_settings` row for the bot channel.
Natural V2Ray hooks (all currently absent): panel provisioning failure, panel unreachable during sync, quota/usage mismatch after sync.

## 10. Jobs / queues / scheduler

- `QUEUE_CONNECTION=database` in both `/Users/mac/PhpstormProjects/cmorgh-app/.env:41` and `/Users/mac/PhpstormProjects/cmorgh-app/.env.example:38`; `jobs`, `job_batches`, `failed_jobs` exist (`0001_01_01_000002_create_jobs_table.php`).
- 13 jobs in `/Users/mac/PhpstormProjects/cmorgh-app/app/Jobs/`: `BackupDatabaseJob`, `BackupMikroTikJob`, `CleanupOldBackupsJob`, `DeleteExpiredUsersJob`, `FulfillStoreOrder`, `ProcessBankMessages`, `ProcessCleanupJob`, `RunServerReconciliationJob`, `ScanExpiredServicesJob`, `SendBackupToTelegramJob`, `SendTelegramNotificationJob`, `VerifyReconciliationResultJob`.
- `FulfillStoreOrder` exists but is **not** dispatched by checkout: `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/StoreCheckoutService.php:91` uses `DB::afterCommit(... attemptNow())`; the durable safety net is `orders:fulfill-paid` scheduled every minute (`routes/console.php:24`; command `/Users/mac/PhpstormProjects/cmorgh-app/app/Console/Commands/FulfillPaidOrders.php:14-31`, which also flags orders stuck in `processing` > 30 min).
- Scheduler (`/Users/mac/PhpstormProjects/cmorgh-app/routes/console.php`): `vpn:sync-wg-usage` every 5 min (18-22), `orders:fulfill-paid` every minute (24), `backups:dispatch-due` (26), `bank:sync-payment` (32), `vpn:sync-radius-usage` (39), `vpn:clear-radius` every 6 h (46), daily backup closure (52-77), `CleanupOldBackupsJob` (79), `backups:prune-telegram-staging` (87), `vpn:disable-expired` daily 00:00 (93), `reconciliation:run` 02:30 (96), `cleanup:scan` 03:15 (103), stale-run marker hourly (110-112). All use `withoutOverlapping()` + `onOneServer()`.
- **Convention:** heavy/guaranteed work is a dedicated artisan command (`app/Console/Commands/*`) driven by `Schedule::command`, *not* a queued job; queued jobs are used for backups and Telegram fan-out. A V2Ray usage sync should be `vpn:sync-v2ray-usage`, and provisioning should stay synchronous inside the existing creation/checkout transaction boundary as the other protocols do.

## 11. Audit / logging — what to reuse for V2Ray operations

| Mechanism | Storage | How to use it |
|---|---|---|
| `ActivityLogger::log($accountId,$content,$adminView,$agentView)` | `users_activity` (`by`=current user, `user_id`=account id, content, view flags) — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/ActivityLogger.php:11-22`, model `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/UserActivity.php:7-25`, viewer `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/ActivityLogManager.php` (`routes/web.php:154`) | Human-readable timeline; already written by create / toggle / delete / renew. |
| `AccountAuditLogger::write($actor,$action,$accountId,$old,$new)` | `audit_logs` (`action, entity='account', entity_id, old_value json, new_value json, ip`) — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountAuditLogger.php:115-135`; never throws (131-134) | Structured before/after; `renewal()` writes `account.renewal` / `account.migration` (89-112). Add `account.v2ray.provision\|update_client\|disable` actions here. |
| `ServiceLifecycleEvent::record()` | `service_lifecycle_events` — `/Users/mac/PhpstormProjects/cmorgh-app/app/Models/ServiceLifecycleEvent.php:24-36`; enum `App\Enums\Reconciliation\LifecycleEventType` (Created/Renewed/ServerChanged/Disabled/Enabled/QuotaExhausted/Archived/CleanedUp/Restored) | Written automatically by `/Users/mac/PhpstormProjects/cmorgh-app/app/Observers/ServiceLifecycleObserver.php:41-78` on `Accounts` create/update; stores `source`, `metadata` json, `wireguard_user_id`, `server_id` (the column is generic, so a V2Ray server id fits). |
| `AuditLog::create()` directly | `audit_logs` | Used for settings-like events, e.g. group price change in `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/GroupManager.php:104-114`. |
| `Log::error\|warning\|info` | `laravel.log` | Every server operation logs failures (e.g. `VpnManagerService.php:39,61,78`; `WireguardService.php:38`). |

**Gap:** nothing correlates a database account with a remote panel object. `accounts.v2ray_id` / `v2ray_u_id` are unused integers and `renewal_operations.payload` is the only free-form JSON slot. Idempotent retries and reconciliation need either `v2ray_operations` (remote id + request token) or explicit `accounts.v2ray_client_uuid` + `v2ray_inbound_id` + `v2ray_server_id` columns.

## 12. Existing APIs and HTTP-client conventions

**Own APIs** (`/Users/mac/PhpstormProjects/cmorgh-app/routes/api.php`)
- `POST /api/message` → `Webhook\MessagesController@get`, `throttle:30,1` (6) — bank/SMS webhook.
- `/api/v2/*` (desktop panel, Sanctum `auth:api`): `login` (guest), `accounts`, `user`, `servers`, `logout` (9-21).
- `/api/mobile/*` (`throttle:30,1`, bespoke `mobile_tokens`): `sign-in`, `config`, `servers`, `notifications`, `get-ip` (24-29) and `POST /api/mobile/wireguard-config` with `throttle:10,1` (30-32) → `/Users/mac/PhpstormProjects/cmorgh-app/app/Http/Controllers/Mobile/WireGuardConfigController.php`.
- **No V2Ray endpoint exists** — no subscription/URI/config route, and the string `v2ray` appears in no route definition under `/Users/mac/PhpstormProjects/cmorgh-app/routes/`.

**Outbound panel clients — the conventions to copy**
| Client | Transport | Timeouts | Retry | Logging | Return shape |
|---|---|---|---|---|---|
| `MikrotikApiService` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/MikrotikApiService.php`) | `Http::withoutVerifying()->withBasicAuth()` against `https://{host}:{port}/rest{cmd}` (50-64) | `timeout = 8` default; `setTimeout()` (14-25) | none | `Log::error('Mikrotik API Error: …')` (77-83) | `['code'=>int,'data'=>?array]` or `['code'=>0,'data'=>null,'error'=>msg]` |
| `WireguardService` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/WireguardService.php`) | wraps the above; `setTimeout(config('reconciliation.probe.timeout_seconds',8))` (17-22) | inherited | none | `Log::error` (36-40) | `['status'=>bool,'message'=>string]` everywhere |
| `MikroTikRestService` (backup) (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Backup/MikroTikRestService.php`) | `withBasicAuth` + `connectTimeout(15)` + config timeout (75-85) | config-driven | none | yes | array |
| `RadiusAdminClient` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Radius/RadiusAdminClient.php`) | `Http::withToken()->timeout(config('services.radius.timeout',3))` (72-75) | 3 s (`/Users/mac/PhpstormProjects/cmorgh-app/config/services.php:31-35`) | none | yes | typed |
| `TelegramClient` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Telegram/TelegramClient.php`) | `Http::timeout()->connectTimeout()` (86-87,166-167) | 5 s connect | retries live in the job layer (4 tries, backoff 30/120/600) | yes | array or throws |

**Recommended for 3x-ui:** a `XuiPanelClient` shaped like `RadiusAdminClient` — token/session login, `connectTimeout` + short `timeout`, results as `['status'=>bool,'message'=>string,'data'=>array]` like `WireguardService`, `Log::error` on exception, no in-client retry (retry belongs to the job/command).

**Secrets at rest** — `/Users/mac/PhpstormProjects/cmorgh-app/config/app.php:98` sets `cipher = AES-256-CBC`; `APP_KEY` is present (`/Users/mac/PhpstormProjects/cmorgh-app/.env:3`). Only `TelegramBotSetting` encrypts a credential (`/Users/mac/PhpstormProjects/cmorgh-app/app/Models/TelegramBotSetting.php:48-53`). A 3x-ui password/token must be encrypted explicitly (`Crypt::encryptString`) or via an `encrypted` cast column — **no such column exists today**.

## 13. Migrations (42) and what they provide

| # | Migration (under `/Users/mac/PhpstormProjects/cmorgh-app/database/migrations/`) | Purpose |
|---|---|---|
| 1 | 0001_01_01_000000_agent_stores_table.php | `agent_bank_accounts` + `agent_stores` (idempotent, also a guarded users-column callback) |
| 2 | 0001_01_01_000000_announcements_table.php | `announcements`, `service_statuses` |
| 3 | 0001_01_01_000000_create_sms_logs_table.php | `sms_logs` |
| 4 | 0001_01_01_000000_create_users_table.php | `users`, `password_reset_tokens`, `sessions` |
| 5 | 0001_01_01_000000_tutorial_table.php | `tutorials` |
| 6 | 0001_01_01_000001_create_cache_table.php | `cache`, `cache_locks` |
| 7 | 0001_01_01_000002_create_jobs_table.php | `jobs`, `job_batches`, `failed_jobs` |
| 8 | 2026_01_01_000000_create_legacy_tables.php | 22 legacy tables: `accounts`, `nas`, `groups`, `charge_lists`, `charge_role`, `financial`, `store_orders`, `user_accounts`, `users_activity`, `users_last`, `accounts_back`, `settings`, `radcheck`, `radreply`, `radpostauth`, `radacct`, `mobile_tokens`, `blog`, `agent_hidden_groups`, `agent_plan_prices`, `agent_stores`, `agent_bank_accounts` |
| 9 | 2026_08_02_104753_add_attachment_to_tutorials_table.php | `tutorials.attachment` |
| 10 | 2026_08_06_001641_create_personal_access_tokens_table.php | Sanctum `personal_access_tokens` |
| 11 | 2026_08_07_201737_add_telegram_id_to_users_table.php | `users.telegram_id` unique |
| 12 | 2026_08_31_162856_create_system_health_tables.php | `system_health_checks`, `system_health_issues`, `system_maintenance_logs` |
| 13 | 2026_09_04_091034_create_topup_requests_table.php | `topup_requests` |
| 14 | 2026_09_04_092154_create_bank_messages_table.php | `bank_messages` |
| 15 | 2026_09_04_111346_create_audit_logs_table.php | `audit_logs` |
| 16 | 2026_11_12_000001_complete_bank_payment_workflow.php | bank matching columns on `topup_requests` (`matched_bank_message_id`, `match_type`, `settled_at`, `active_payable_amount`) + `financial.top_up_request_id` + `bank_messages.deduplication_key` |
| 17 | 2026_11_12_000002_add_promotions_and_order_payments.php | `promotions`, `promotion_redemptions`; `store_orders` payment/fulfillment columns; `financial.store_order_id\|entry_kind`; `topup_requests.purpose\|store_order_id` |
| 18 | 2026_11_15_000003_add_mikrotik_api_fields_to_nas.php | `nas.mikrotik_domain\|port\|username\|password` |
| 19 | 2026_11_15_000004_create_user_notifications_table.php | `user_notifications` |
| 20 | 2026_11_15_000005_create_user_notification_reads_table.php | `user_notification_reads` |
| 21 | 2026_11_15_000006_create_dns_game_infrastructure_tables.php | DNS product line: `dns_plans`, `dns_nodes`, `dns_game_domains`, `dns_subscriptions`, `dns_subscription_ips` |
| 22 | 2026_11_16_000007_create_download_center_tables.php | `download_categories`, `download_items` |
| 23 | 2026_11_16_000008_create_support_center_tables.php | `support_categories`, `support_faqs`, `support_tickets`, `support_messages`, `support_attachments` |
| 24 | 2026_11_17_000001_create_backup_settings_table.php | `backup_settings` |
| 25 | 2026_11_17_000002_create_backups_table.php | `backups` |
| 26 | 2026_11_17_000009_fix_support_order_foreign_key.php | fix `support_tickets.order_id` foreign-key type |
| 27 | 2026_11_18_000003_create_device_backup_settings_table.php | `device_backup_settings` |
| 28 | 2026_11_18_000004_add_storage_columns_to_backup_settings_table.php | backup storage columns |
| 29 | 2026_12_05_000010_ensure_schema_and_indexes.php | idempotent index/column repairs (accounts/orders/radacct indexes, `financial.top_up_request_id`, bank dedupe, topup status enum→string) |
| 30 | 2026_12_05_000011_add_public_token_to_accounts.php | `accounts.public_token` (public `/sub/{hash}` page) |
| 31 | 2026_12_05_000012_normalize_nas_server_types.php | normalise legacy `nas.server_type` strings into JSON arrays |
| 32 | 2026_12_05_000013_add_radacct_session_indexes.php | `radacct` session indexes |
| 33 | 2026_12_05_000014_create_telegram_panel_login_tokens.php | `telegram_panel_login_tokens` |
| 34 | 2026_12_05_000015_drop_username_from_users.php | drop `users.username` |
| 35 | 2026_12_06_000016_reconcile_production_schema.php | production-schema repair incl. creating `wireguard_users` (line 112) and unique indexes |
| 36 | 2026_12_06_000017_create_telegram_notification_tables.php | `telegram_bot_settings`, `telegram_recipients`, `telegram_notification_settings`, `telegram_notification_logs` |
| 37 | 2026_12_07_000001_create_reconciliation_tables.php | `reconciliation_runs\|server_scans\|issues\|actions\|server_access`, `cleanup_candidates`, `service_lifecycle_events` (line 227) |
| 38 | 2026_12_07_000002_repair_wireguard_account_servers.php | backfill `accounts.wg_server_id` from `wireguard_users` (data repair) |
| 39 | 2026_12_07_000003_create_wireguard_key_history.php | `wireguard_key_history` |
| 40 | 2026_12_08_000001_add_service_group_to_groups_table.php | `groups.service_group` + backfill (the protocol binding) |
| 41 | 2026_12_08_000002_create_renewal_operations_table.php | `renewal_operations` |
| 42 | 2026_12_09_000001_create_backup_telegram_deliveries_table.php | `backup_telegram_deliveries` |

**Schema-level verdict**
- Reuse as-is: `accounts`, `groups`, `nas`, `user_accounts`, `financial`, `store_orders`, `topup_requests`, `promotions`, `promotion_redemptions`, `agent_plan_prices`, `agent_hidden_groups`, `renewal_operations`, `service_lifecycle_events`, `audit_logs`, `users_activity`, `user_notifications`, `settings`.
- Must add: a 3x-ui client mapping (inbound + client UUID per account), encrypted panel credentials/token, a usage-sync cursor, and an operation log with remote ids. The existing `accounts.v2ray_*` columns are **not sufficient** — no inbound id, no written client UUID, no server id (only `wg_server_id`), no protocol/flow/SNI.

## Reusable vs New

| Concern | Reuse (existing table / class) | Must create |
|---|---|---|
| Plan catalogue | `groups` (+ `service_group='v2ray'`), `Group::normalizeServiceGroup\|resolvedServiceGroup\|scopeForServiceGroup`, `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/GroupManager.php` | V2Ray plan attributes (panel inbound id, protocol, flow/SNI) — new columns on `groups` or a `group_v2ray_settings` side table |
| Pricing / agent margins | `groups.price\|price_reseler`, `agent_plan_prices`, `Group::getFinalPriceFor\|getSellingPriceFor\|getBaseSellingPriceFor`, `PromotionService` | — (nothing) |
| Panel inventory | `nas` row (`server_type=['v2ray']`, `ipaddress`, `port_v2ray`, `username_v2ray`, `password_v2ray`, `cdn_address_v2ray`), `scopeSupportsProtocol('v2ray')` | Editable V2Ray credentials in `ServerManager`, an encrypted token column, panel-path / verify-TLS columns, a `nas`↔inbound relation or table |
| Provisioning | `AccountProvisioningService::prepareAccountData/createFullAccount`, its `DB::transaction` wrapper | `XuiPanelClient` + a `V2RayProvisioner` (create client, build URI/subscription), branch in `createFullAccount` and in `buildResultAccount()` |
| Account storage | `accounts` (`username`, `password`, `service_group`, `max_usage`, `usage`, `expire_*`, `expire_set`, `multi_login`), `user_accounts`, `Accounts` model | A reliable remote link: `accounts.v2ray_client_uuid` / `v2ray_inbound_id` / `v2ray_server_id` (the legacy `v2ray_id\|v2ray_u_id` ints are unused), or a `v2ray_clients` table |
| Enable / disable | `VpnManagerService::toggleAccount` dispatch, `accounts.is_enabled`, `AccountObserver` alerts | Real body for `toggleV2Ray()` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Services/VpnManagerService.php:106-110`) |
| Renewal / recharge | `RenewalService::execute/quote`, `ExpirationPolicy`, `renewal_operations` idempotency | `rechargeV2Ray()` implementation (reset traffic, set `totalGB`, `expiryTime`), a `v2ray` branch in `connectionDetails()`, and removal/adjustment of the `migrationFeasibility()` whitelist |
| Cross-protocol migration | `executeMigration` two-phase + `MigrationRollbackException` compensation, `AccountAccessService` | V2Ray branch in both directions (create/delete 3x-ui client) and identity-retirement rules for the old protocol |
| Wallet / payments | `financial`, `Financial::lockedBalance`, `VpnManagerService::processCascadePayment`, `store_orders`, `StoreCheckoutService`, `topup_requests`, `BankPaymentService`, `promotions` | — (nothing) |
| Order fulfillment | `OrderFulfillmentService` (claim → provision → state machine), `agent_costs` snapshot, `orders:fulfill-paid`, retry guards | V2Ray provisioning inside the same claim/compensate envelope |
| Notifications | `NotificationService`, `AccountObserver`, Telegram events/listeners, `TelegramNotificationSetting` | Panel-specific alerts (provision failed, panel unreachable, quota mismatch) |
| Audit | `users_activity` (`ActivityLogger`), `audit_logs` (`AccountAuditLogger`), `service_lifecycle_events` (observer + enum) | `account.v2ray.*` audit actions; optionally `v2ray_operations` with remote id + request token |
| Background sync | `routes/console.php` scheduling pattern (`withoutOverlapping`/`onOneServer`), `QUEUE_CONNECTION=database` | `vpn:sync-v2ray-usage` command (3x-ui `GET /inbounds` → `accounts.usage/upload/download`) and reconciliation rules for V2Ray drift |
| Mobile / API | `routes/api.php` throttle+token conventions, `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/Mobile/AccountProtocolResolver.php`, `/Users/mac/PhpstormProjects/cmorgh-app/app/Http/Controllers/Mobile/WireGuardConfigController.php` as a template | `/api/mobile/v2ray-config` (or a subscription URL) endpoint; `AccountProtocolResolver::typeFor()` currently returns `OTHER` for v2ray (`AccountProtocolResolver.php:20-43`) |
| Feature flags | `settings` + `setting()` + `CREATE_V2_ACCOUNT` (already exists, default `0`) | Consistent use of `CREATE_V2_ACCOUNT` in `RenewalService` (`RenewalService.php:96-97,193-195` today read `CREATE_OP_ACCOUNT`) |
| Reseller access | `Agent\AccountCreate`, `AccountAccessService`, `agent_hidden_groups`, `nas.server_type` scoping | Allow `v2ray` in the reseller validation rule (`/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Agent/AccountCreate.php:100`) and in `protocolDefinitions()` for the agent panel |

---

### Explicit “does not exist” list

- No 3x-ui / X-UI / Sanaei API client, config, or credential model (`grep -ri 'xui|3x-ui|inbound'` matches only the TODO comments at `VpnManagerService.php:108,343,349` and Blade `<x-ui.*>` UI components).
- No `v2ray_clients` / `inbounds` / `subscriptions` table, and no `v2ray` branch in server allocation (only `wireguard` is allocated — `/Users/mac/PhpstormProjects/cmorgh-app/app/Services/AccountProvisioningService.php:36-62`).
- No V2Ray route, Livewire component, or mobile endpoint.
- No permission/role tables, no `app/Policies`, no `Gate::before`.
- No refund path for renewals or manual creations.
- No `nas.capacity` column, although it is read (`/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Concerns/ManagesAccountCreation.php:236-248`).
- No `groups.mikrotik_speed` or any per-plan speed column (speed is derived from the `Charge` name).
- No `protocol_v2ray` / `uuid_v2ray` write path; `/Users/mac/PhpstormProjects/cmorgh-app/app/Utility/Helper.php:116` references a non-existent `volume_v2ray` column and a non-existent `GetSettings()` method (dead code).
