# گزارش معماری و نقشه اتصال ماژول V2Ray (3x-ui) به پنل آرتا

> وضعیت: پیش‌نویس مبنا (پس از audit بک‌اند و بررسی سورس 3x-ui v3.12.0). این سند مرجع فاز ۱ است و قبل از هر کدنویسی تکمیل/تأیید می‌شود.
> تاریخ: 2026-12-10 — مسیر پروژه: `PhpstormProjects/cmorgh-app` (Laravel 12 + Livewire 4)

---

## ۰) خلاصه اجرایی

| موضوع | یافته |
|---|---|
| وضعیت فعلی V2Ray در آرتا | فقط ستون‌های قدیمی در `accounts` و `nas` و چند فیلد فرم وجود دارد؛ **هیچ کد ارتباط با 3x-ui وجود ندارد**. `VpnManagerService::toggleV2Ray()` و `rechargeV2Ray()` استاب هستند و کل پنل هرگز با ۳x-ui صحبت نمی‌کند. |
| داده واقعی | ۱۶ پلن با `service_group=v2ray` تعریف شده، اما فقط ۱ اکانت v2ray (تست) وجود دارد → عملاً greenfield است و نیازی به مهاجرت انبوه نیست. |
| 3x-ui هدف | نسخه پایدار جاری `v3.12.0` (commit `0ed4e03`) با API جدید `/panel/api/clients/*`، توکن Bearer با scope، `lastOnline`، تاریخچه مصرف و سابسکریپشن عمومی. |
| مسیر پیشنهادی | ماژول مستقل `app/Modules/V2ray` + ۱۲ جدول جدید + اتصال به چرخه‌های موجود (پلن/سفارش/کیف پول/تمدید) بدون ساخت سیستم مالی یا پلن موازی. |
| بزرگ‌ترین ریسک | تفاوت API نسخه‌های v2.x و v3.x؛ راه‌حل: لایه Integration با تشخیص capability و دو آداپتور (modern/legacy). |

---

## ۱) وضعیت فعلی آرتا (خلاصه audit)

### ۱.۱ پشته فنی
- Laravel `^12`, Livewire `^4.3`, Sanctum (فقط `/api/v2`), Nutgram (ربات تلگرام), Morilog Jalali, Tailwind 4 + Vite، Chart.js از قبل در layoutها بارگذاری می‌شود.
- سرویس‌ها به‌صورت کلاس‌های flat در `app/Services` با قرارداد `['status'=>bool,'message'=>string]`؛ تنظیمات با `setting('KEY')`.
- صف: `QUEUE_CONNECTION=database`؛ کارهای سنگین معمولاً artisan command + `Schedule::command(...)->withoutOverlapping()->onOneServer()` هستند (نه Job).

### ۱.۲ کاربران و دسترسی
- نقش‌ها: `manager | admin | agent | sub_agent | customer` (بدون جدول Permission/Policy)؛ فقط ۴ Gate مربوط به RADIUS در `AppServiceProvider`.
- مالکیت نماینده: شبکه «خود + فرزندان + نوه‌ها» که در چند جا به‌صورت ad-hoc محاسبه می‌شود (`AccountAccessService::resellerNetworkIds`, `Agent\AccountManager::getAllowedIds`).
- نتیجه: برای ماژول V2Ray باید Gateهای مستقل + یک Policy سطح رکورد (`XuiAccessPolicy`) اضافه شود.

### ۱.۳ پلن‌ها (`groups`)
- ستون‌ها: `group_volume` (GB، ۰=نامحدود)، `group_type` (volume/expire)، `expire_type/expire_value`، `price`, `price_reseler`, `multi_login`, `is_enabled`, `sort_order`, `service_group`.
- قیمت‌گذاری نماینده در `agent_plan_prices` + `discount_percent` + `sub_agent_markup` + `PromotionService`؛ متدهای `getFinalPriceFor` / `getSellingPriceFor` / `getBaseSellingPriceFor`.
- **کمبود برای V2Ray**: protocol، اتصال به سرور/Inbound، تعداد دستگاه مستقل، اجازه تمدید، انتخاب سرور توسط کاربر.

### ۱.۴ سرورها (`nas`)
- ستون‌های v2ray: `username_v2ray`, `password_v2ray`, `port_v2ray`, `cdn_address_v2ray` — اما فرم مدیریت سرور فقط `port_v2ray` و `cdn_address_v2ray` را ذخیره می‌کند و اعتبارنامه‌ها قابل ورود نیستند.
- اعتبارنامه‌ها **plaintext** ذخیره می‌شوند (تنها استثنا: توکن ربات تلگرام با cast رمزنگاری‌شده).
- `nas.capacity` در کد خوانده می‌شود ولی ستون وجود ندارد.

### ۱.۵ اکانت‌ها و چرخه ایجاد
- `accounts`: `username, password, group_id, service_group, max_usage, usage, upload_usage, download_usage, expire_date, expire_type/value, exp_val_minute, expire_set, is_enabled, multi_login, creator` + ستون‌های قدیمی v2ray که هیچ‌جا نوشته نمی‌شوند.
- مسیر ایجاد: Wizard چهار مرحله‌ای (`ManagesAccountCreation`) → `AccountProvisioningService::createFullAccount()` داخل `DB::transaction` → `Accounts::create` → `user_accounts` → `processCascadePayment` (کسر آبشاری کیف پول‌ها با lock) → فقط برای WireGuard فراخوانی سرور.
- مسیر فروشگاه: `StoreCheckoutService::create()` با `checkout_key` یکتا → پرداخت → `OrderFulfillmentService` که claim را قبل از عملیات خارجی ذخیره می‌کند (الگوی درست برای V2Ray).
- **حفره idempotency**: ایجاد دستی اکانت توکن درخواست ندارد و `accounts.username` unique نیست.

### ۱.۶ مالی
- دفتر کل `financial` (`plus/minus/plus_amn/minus_amn`, `approved`, `entry_kind`, `store_order_id`) + `Financial::lockedBalance()`.
- سفارش `store_orders` با `fulfillment_state`, `agent_costs` (snapshot), `paid_at`؛ پرداخت بانکی و کیف پول در `StoreCheckoutService` و `BankPaymentService`.
- **قانون پروژه**: هیچ عملیات مالی توسط 3x-ui انجام نمی‌شود؛ فقط آرتا.

### ۱.۷ تمدید
- `RenewalService` (quote → execute) با `request_token` یکتا، `renewal_operations`، `ExpirationPolicy`، دو فاز migration با compensation.
- migration به/از v2ray صریحاً مسدود است (`migrationFeasibility` whitelist) و `connectionDetails()` شاخه v2ray ندارد.

### ۱.۸ جمع‌بندی آماده/نیازمند توسعه/جدید

| بخش | وضعیت | اقدام |
|---|---|---|
| کاربر/نقش/مالکیت | آماده | فقط افزودن Gate/Policy |
| پلن‌ها و قیمت‌گذاری | آماده | ستون/جدول جانبی برای ویژگی‌های فنی V2Ray |
| کیف پول، سفارش، پرداخت، پروموشن | آماده | استفاده مجدد بدون تغییر |
| تمدید | آماده | افزودن شاخه v2ray در applyRecharge/connectionDetails |
| سرورها | نیمه‌آماده | جدول مستقل `xui_servers` (رمزنگاری‌شده) به‌جای توسل به `nas` |
| اتصال به 3x-ui | غایب | لایه Integration کامل (جدید) |
| ایجاد/حذف/تعلیق اکانت روی پنل | غایب | Provisioner + اتصال به VpnManagerService |
| Subscription | غایب | جدول توکن + endpoint عمومی + QR |
| عملیات گروهی | غایب | Batch + preview + audit |
| داشبورد/مانیتورینگ | غایب | متریک سرور + نمودار + هشدار |

---

## ۲) 3x-ui: آنچه واقعاً وجود دارد (نسخه v3.12.0)

منبع: کلون shallow در `/tmp/3x-ui-audit` (tag `v3.12.0`, commit `0ed4e03`). هر ادعا از سورس Go قابل ردیابی است.

### ۲.۱ تفاوت مهم v3 با v2
- API جدید کلاینت مستقل از Inbound: `POST /panel/api/clients/add`, `POST /panel/api/clients/update/{email}`, `POST /panel/api/clients/del/{email}` و ده‌ها endpoint کمکی.
- توکن API با scope (`admin|monitor|node-sync|node-admin`) روی هدر `Authorization: Bearer` — بدون CSRF.
- `POST /panel/api/clients/lastOnline` و `GET /panel/api/clients/usageHistory/{email}` و `GET /panel/api/clients/links/{email}`.
- سورس‌های v2.x فقط `inbounds/addClient` و `getClientTraffics/{email}` دارند → آداپتور legacy لازم است.

### ۲.۲ احراز هویت
دو مسیر:
1. **توکن (ترجیحی، v3)**: `POST /panel/api/setting/apiTokens/create` با `{name, scope:"admin", expiresAt}` → پاسخ یک‌باره توکن؛ سپس `Authorization: Bearer <token>`.
2. **Session (سازگار با همه نسخه‌ها)**: `GET /csrf-token` (کوکی سشن `3x-ui`) → `POST /login` با form `username,password` و هدر `X-CSRF-Token` → **توکن CSRF بعد از login عوض می‌شود**، باید دوباره `GET /csrf-token` گرفت → کوکی سشن در کش نگه داشته شود.
- پاسخ خطای احراز: 401 برای Bearer نامعتبر، 404 برای درخواست بدون احراز (نه 403).

### ۲.۳ endpointهای کلیدی (تأییدشده)

| متد و مسیر | کاربرد |
|---|---|
| `GET /panel/api/inbounds/list` | لیست Inboundها + `clientStats` (up/down/total/expiry) |
| `GET /panel/api/inbounds/get/{id}` | یک Inbound + تنظیمات stream/settings |
| `POST /panel/api/inbounds/setEnable/{id}` | فعال/غیرفعال Inbound |
| `POST /panel/api/inbounds/{id}/resetTraffic` | ریست ترافیک Inbound |
| `GET /panel/api/clients/get/{email}` | کلاینت با ایمیل |
| `POST /panel/api/clients/add` | ساخت کلاینت: `{client:{...}, inboundIds:[...]}` |
| `POST /panel/api/clients/update/{email}` | ویرایش (JSON؛ فقط فیلدهای ارسالی) |
| `POST /panel/api/clients/del/{email}` | حذف |
| `GET /panel/api/clients/traffic/{email}` | آمار مصرف |
| `POST /panel/api/clients/resetTraffic/{email}` | ریست مصرف |
| `POST /panel/api/clients/onlines` | کاربران آنلاین |
| `POST /panel/api/clients/lastOnline` | آخرین اتصال (v3) |
| `GET /panel/api/clients/links/{email}` | لینک‌های اتصال آماده (vless://, vmess://, ...) |
| `GET /panel/api/clients/subLinks/{subId}` | لینک‌های اشتراک |
| `GET /panel/api/server/status` | CPU/RAM/Disk/Uptime/Load/Xray/PanelVersion |
| `POST /panel/api/setting/all` | تنظیمات از جمله `subEnable`, `subPath`, `subDomain`, `subURI` (POST است، نه GET) |
| `POST /panel/api/setting/apiTokens/create` | ساخت توکن API |

### ۲.۴ مدل Client و واحدها
- فیلدها: `email` (یکتا در پنل)، `id` (UUID/پسورد)، `password` (trojan/ss)، `flow`, `security`, `limitIp`, `totalGB` (**بایت**، نه گیگ)، `expiryTime` (**میلی‌ثانیه**، ۰=بدون انقضا)، `enable`, `subId`, `reset`, `comment`.
- `POST clients/add` اگر همان `email` با همان `subId` وجود داشته باشد، عملیات را تکرارپذیر انجام می‌دهد (اعتبارنامه قبلی را نگه می‌دارد) → پایه idempotency.
- `totalGB=0` یعنی نامحدود؛ منقضی/تمام‌حجم → پنل هر ۵ ثانیه کلاینت را در Xray غیرفعال می‌کند (کلاینت حذف نمی‌شود، `enable:false` می‌ماند).
- `POST /panel/api/inbounds/update/{id}` فیلدهای `settings.clients` و `enable` را **نادیده می‌گیرد**؛ هر تغییر کلاینت فقط با `/panel/api/clients/*`.
- `POST /panel/api/clients/update/{email}` رفتار PATCH دارد (فیلدهای ارسال‌نشده حفظ می‌شوند).
- خطای عملیات چند-Inbound می‌تواند «نیمه‌اعمال» باشد؛ بعد از خطا وضعیت را دوباره بخوانید.

### ۲.۵ وضعیت سرور (فقط داده واقعی)
`cpu`, `cpuCores`, `mem{current,total}`, `swap`, `disk{current,total}`, `diskIO`, `xray{state,version,errorMsg}`, `panelVersion`, `uptime`, `loads[3]`, `netIO`, `netTraffic`, `tcpCount`, `udpCount`, `publicIP`.
در محیط Docker ممکن است برخی متریک‌ها `unavailableMetrics` باشند — داشبورد باید همان‌ها را «ناموجود» نشان دهد، نه صفر.

### ۲.۶ Subscription در 3x-ui
- سرویس سابسکریپشن روی یک **listener جداگانه** اجرا می‌شود (پیش‌فرض پورت `2096`، مستقل از پورت پنل) و فقط وقتی `subEnable=true` باشد بالا می‌آید؛ آدرس کامل در `subURI` تنظیمات است.
- مسیرها: `{subURI}{subId}`، `/json/{subId}` (فقط با `subJsonEnable`)، `/clash/{subId}`؛ **`subPath` ممکن است تصادفی باشد** و باید از `setting/all` خوانده شود.
- endpoint عمومی است (بدون auth)؛ بدنه با `subEncrypt=true` به‌صورت base64 برمی‌گردد و هدرهای `Subscription-Userinfo` (expire به **ثانیه**)، `Profile-Update-Interval`, `Profile-Title` دارد.
- کلاینت غیرفعال/منقضی از سابسکریپشن حذف می‌شود؛ اگر هیچ نودی نماند پاسخ `404` خالی است.
- `subId` فیلد کلاینت است و یکتا؛ می‌تواند توسط ما تولید شود (UUIDv4 پیشنهادی).

### ۲.۷ چیزهایی که 3x-ui نمی‌دهد
- تاریخچه مصرف per-client به‌صورت روزانه (فقط v3 `usageHistory` محدود دارد).
- رزرو ظرفیت / HA / قفل هم‌زمانی بین دو اپراتور.
- تعریف «پلن» یا مالی؛ مدیریت پلن باید در آرتا بماند.

---

## ۳) معماری هدف

### ۳.۱ اصل تفکیک
- **آرتا**: مشتری، نماینده، پلن، قیمت، سفارش، کیف پول، تمدید، دسترسی، گزارش مالی، مالکیت داده.
- **3x-ui**: Inbound، کلاینت فنی، UUID/پسورد، ترافیک فنی، انقضا در سطح Xray، لینک/سابسکریپشن فنی.
- **لایه Integration**: تنها نقطه‌ای که با 3x-ui حرف می‌زند؛ هیچ Livewire/Controller مستقیماً HTTP به پنل نمی‌زند.

### ۳.۲ ساختار ماژول
```
app/Modules/V2ray/
  Integration/
    XuiPanelClient.php        // HTTP + auth + envelope + timeout/retry/log
    XuiSessionAuth.php        // cookie jar + CSRF
    XuiCapabilities.php       // تشخیص نسخه و وجود clients API
    XuiResponse.php
    Exceptions/XuiException.php
  Models/                     // XuiServer, XuiInbound, XuiClient, ...
  Services/
    ServerRegistry.php        // resolve/health/capacity/priority
    InboundCatalog.php        // sync + saleable inbounds
    PlanCatalog.php           // گروه‌های v2ray + ویژگی‌های فنی
    Provisioner.php           // create/update/delete/toggle remote client
    SyncService.php           // usage/traffic sync
    SubscriptionService.php   // token + content + revoke
    BulkService.php
    MonitoringService.php
  Support/ (units, email, link helpers)
  Console/Commands/ (vpn:xui-sync, vpn:xui-poll, vpn:xui-cleanup, vpn:xui-alerts)
  Http/Controllers/SubscriptionController.php
  V2rayServiceProvider.php    // gates, routes, commands, migrations
```
UI (Livewire) طبق قرارداد پروژه در `app/Livewire/Admin/V2ray`, `Agent/V2ray`, `Customer/V2ray` و ویوهای متناظر در `resources/views/livewire/**/v2ray`.

### ۳.۳ جریان داده
```
خرید/تمدید (Livewire) → RenewalService/StoreCheckout → Provisioner
   → XuiPanelClient → 3x-ui (clients/add|update)
   → xui_clients (mapping) + accounts (usage/expiry/enabled)
Sync (command هر ۵ دقیقه) → inbounds/list+clientStats → accounts.usage + xui_server_metrics
Subscription (/sub/{token}) → SubscriptionService → content from panel links/proxy
```

---

## ۴) مدل داده جدید

| جدول | نقش | ستون‌های اصلی |
|---|---|---|
| `xui_servers` | هر نمونه 3x-ui | `name, nas_id?, base_url, panel_path, auth_mode(token|session), username_enc, password_enc, api_token_enc, verify_tls, timeout, version, capabilities json, is_enabled, is_saleable, capacity, priority, region, note, last_ok_at, last_error_at, last_error` |
| `xui_inbounds` | Inboundهای همگام‌شده | `xui_server_id, remote_id, tag, remark, protocol, port, network, security, settings json, stream_settings json, total/up/down, enable, is_saleable, clients_count, synced_at` + unique(server,remote_id) |
| `xui_clients` | اتصال اکانت آرتا به کلاینت پنل | `account_id unique, xui_server_id, xui_inbound_id, email uniq, client_uuid, password, sub_id uniq, protocol, flow, limit_ip, sync_state, sync_error, remote_enable, provisioned_at, last_synced_at, last_online_at` |
| `xui_subscriptions` | لینک اشتراک تجاری | `account_id, token uniq, enabled, revoked_at, last_access_at, access_count, created_by` |
| `xui_operations` | لاگ عملیات ریموت | `xui_server_id, account_id?, type, status, request_token, request json(redacted), response json, duration_ms, error, actor_id` |
| `xui_bulk_operations` | دسته عملیات گروهی | `type, amount, filters json, previewed_count, processed, succeeded, failed, status, created_by, confirmed_at, started_at, finished_at` |
| `xui_bulk_items` | نتیجه هر رکورد | `bulk_id, account_id, before json, after json, status, error, attempts` |
| `xui_server_metrics` | نمونه وضعیت سرور | `server_id, captured_at, cpu, mem_used/total, disk_used/total, uptime, load1/5/15, xray_state, xray_version` |
| `xui_usage_snapshots` | نمودار مصرف روزانه | `server_id, account_id?, date, up, down` + unique |
| `xui_alerts` | هشدارها | `server_id?, account_id?, type, severity, title, message, data, resolved_at, notified_at` |
| `xui_group_settings` | ویژگی فنی پلن | `group_id uniq, protocol, flow, limit_ip, allow_renew, allow_user_server_choice, strategy, note` |
| `xui_group_inbounds` | پلن ↔ Inbound مجاز | `group_id, xui_inbound_id, priority` + unique |

نکته: `accounts` منبع حقیقت مالی/تجاری می‌ماند (usage, expiry, is_enabled)؛ `xui_clients` فقط نگاشت و متادیتای فنی است.

---

## ۵) قرارداد لایه Integration

```php
final class XuiPanelClient {
  public function __construct(XuiServer $server);
  public function test(): XuiResult;                      // login/version/capabilities
  public function status(): XuiResult;                    // /server/status
  public function inbounds(): XuiResult;                  // /inbounds/list
  public function createClient(int $inboundId, array $client): XuiResult;
  public function updateClient(string $email, array $changes, int $inboundId = null): XuiResult;
  public function deleteClient(string $email): XuiResult;
  public function client(string $email): XuiResult;
  public function resetTraffic(string $email): XuiResult;
  public function traffic(string $email): XuiResult;
  public function links(string $email): XuiResult;
  public function onlines(): XuiResult;
  public function lastOnline(array $emails): XuiResult;
  public function settings(): XuiResult;
}
```
- خروجی یکسان: `['ok'=>bool,'message'=>string,'data'=>array|null,'http'=>int,'duration_ms'=>int]`.
- `connectTimeout=3`, `timeout=8` (قابل تنظیم per server)؛ retry فقط برای GET idempotent (۲ بار، backoff 200/600ms)؛ POST هرگز خودکار retry نمی‌شود.
- همه خطاها در `xui_operations` و لاگ `xui` ثبت می‌شوند؛ پسورد/توکن در لاگ redact می‌شود.
- تشخیص capability: بعد از اتصال، `POST /clients/onlines` یا `GET /clients/get/{email}` آزمایشی؛ 404 ⇒ legacy mode (v2) با پیاده‌سازی `inbounds/addClient`.

---

## ۶) جریان ایجاد اکانت (Idempotent)
1. اعتبارسنجی پلن/سرور/Inbound از `xui_group_inbounds` + ظرفیت.
2. تولید هویت قطعی: `email = arta-{account_id}-{username}`، `uuid`, `password`, `subId` (پیش از تماس ریموت و ذخیره در `xui_clients`).
3. اگر کلاینت با همان email/subId از قبل موجود باشد (timeout قبلی) → adopt؛ وگرنه `clients/add`.
4. ذخیره mapping + به‌روزرسانی `accounts` (expiry/usage/is_enabled) در همان تراکنش.
5. شکست: rollback مالی/دیتابیس + تلاش delete ریموت؛ اگر delete شکست خورد، command `vpn:xui-cleanup` با اسکن کلاینت‌های پیشوند `arta-` که mapping ندارند، پاک‌سازی می‌کند.
6. عملیات در `xui_operations` + `ActivityLogger` + `AccountAuditLogger` ثبت می‌شود.

---

## ۷) تمدید/تغییر/حذف/عملیات گروهی
- تمدید: `RenewalService::executeRenewal` → `applyRechargeToServer('v2ray')` → `Provisioner::applyPlan()` (absolute expiry/limit)؛ سپس toggle enable.
- تغییر حجم/تاریخ/تعلیق: Provisioner با `updateClient` و ثبت before/after در `audit_logs`.
- حذف: فقط با تأیید مدیر + `deleteClient` + soft-delete اکانت + ثبت در `xui_operations`.
- عملیات گروهی: فیلتر → پیش‌نمایش (تعداد + نمونه قبل/بعد) → `xui_bulk_operations` → Job دسته‌ای ۵۰تایی → آیتم‌ها با status/error → Retry موارد failed.

---

## ۸) Subscription
- `xui_subscriptions.token` = ۴۸ کاراکتر تصادفی (`random_bytes`)، قابل ابطال/چرخش.
- `GET /sub/{token}` عمومی با throttle: ابتدا محتوای `/sub/{subId}` پنل (server-side fetch) و pass-through هدر `Subscription-Userinfo`؛ در صورت غیرفعال بودن ساب در پنل، از `clients/links/{email}` لیست لینک ساخته و base64 برمی‌گردانیم.
- `GET /sub/{token}/json` برای پلن‌های JSON (اختیاری).
- هیچ شناسه داخلی/آدرس پنل در لینک دیده نمی‌شود؛ فقط توکن آرتا.
- QR: کتابخانه QR سبک آفلاین در `public/js` (vendor)، تولید سمت کلاینت.

---

## ۹) UI
- **Admin** (`/admin/v2ray`): داشبورد، سرورها، Inboundها، اکانت‌ها، پلن‌ها، سفارش‌ها، سابسکریپشن‌ها، عملیات گروهی، گزارش‌ها (مصرف/فروش/خطا)، وضعیت همگام‌سازی، تنظیمات. گروه منوی جدید در `adminMenuGroups`.
- **Reseller** (`/reseller/v2ray`): داشبورد محدود، سرویس‌های خودش، خرید/تمدید، نمایش لینک/QR؛ بدون دسترسی به سرور/توکن/عملیات گروهی سراسری.
- **Customer**: تب سرویس‌های V2Ray در داشبورد + صفحه جزئیات (مصرف، انقضا، لینک، QR، راهنما).
- الگوهای UI موجود: `admin-menu-*` sidebar، جدول‌های Tailwind، `wire:navigate`، Jalali datepicker، Chart.js، مودال تأیید.

---

## ۱۰) دسترسی‌ها
| Gate | admin | manager | agent | sub_agent | customer |
|---|---|---|---|---|---|
| v2ray.servers.manage | ✔ | ✖ | ✖ | ✖ | ✖ |
| v2ray.inbounds.manage | ✔ | ✔ | ✖ | ✖ | ✖ |
| v2ray.plans.manage | ✔ | ✔ | ✖ | ✖ | ✖ |
| v2ray.accounts.view | ✔ | ✔ | مالکیت | مالکیت | مالکیت |
| v2ray.accounts.create | ✔ | ✔ | ✔ (پلن مجاز) | ✔ | خرید |
| v2ray.accounts.delete | ✔ | ✖ | ✖ | ✖ | ✖ |
| v2ray.bulk.run | ✔ | ✔ | ✖ | ✖ | ✖ |
| v2ray.reports.view | ✔ | ✔ | فقط خود | ✖ | ✖ |
| v2ray.settings.manage | ✔ | ✖ | ✖ | ✖ | ✖ |

---

## ۱۱) مانیتورینگ و هشدار
- `vpn:xui-poll` هر ۱–۲ دقیقه: `server/status` → `xui_server_metrics` + وضعیت online.
- `vpn:xui-sync` هر ۵ دقیقه: `inbounds/list` (+`clientStats`) → `accounts.usage`, `xui_usage_snapshots`.
- `vpn:xui-alerts` هر ۱۵ دقیقه: قطع سرور، خطای API، CPU/RAM/Disk بالا، نزدیک انقضا/حجم، اختلاف همگام‌سازی → `xui_alerts` + `NotificationService`.
- داشبورد: کارت‌ها از DB؛ نمودارها از metric/snapshot؛ «ناموجود» برای متریک‌های Docker.

---

## ۱۲) امنیت
- اعتبارنامه پنل: cast `encrypted` (AES-256-CBC با APP_KEY)؛ هرگز در پاسخ Livewire/JSON/View.
- توکن سابسکریپشن مستقل از `accounts.public_token` و قابل ابطال.
- همه فراخوانی‌ها server-side؛ verify TLS پیش‌فرض روشن (خاموش‌کردن per-server با هشدار).
- throttle روی endpoint سابسکریپشن، لاگ بدون secret، منع بازتاب خطای خام پنل به کاربر.

---

## ۱۳) سازگاری و ریسک‌ها
| ریسک | اثر | کاهش |
|---|---|---|
| نسخه سرور v2.x بدون clients API | شکست ایجاد | capability detection + آداپتور legacy |
| تغییر `subPath` | لینک اشتباه | خواندن از `setting/all` و cache |
| timeout روی create | اکانت تکراری/یتیم | idempotency email+subId + اسکن orphan |
| پنل پشت Cloudflare/self-signed | خطای TLS | گزینه verify_tls + connect timeout کوتاه |
| هم‌زمانی sync و bulk | مقدار قدیمی | قفل per-account در job |

---

## ۱۴) فازبندی پیاده‌سازی
1. **F1 – Integration**: مدل‌ها/مایگریشن‌ها + `XuiPanelClient` + تست اتصال/نسخه + CRUD سرور (UI ادمین).
2. **F2 – Provisioning**: Sync Inboundها، ویژگی فنی پلن، ایجاد/تعلیق/حذف اکانت، اتصال به VpnManagerService و RenewalService.
3. **F3 – Subscription**: توکن، endpoint عمومی، QR، نمایش در پنل مشتری/نماینده.
4. **F4 – Sync & Monitoring**: دستورات sync/poll/alerts + داشبورد اختصاصی + نمودار.
5. **F5 – Bulk**: پیش‌نمایش/تأیید/Job/گزارش/Retry.
6. **F6 – گزارش‌ها و سخت‌سازی**: گزارش فروش/خطا/همگام‌سازی، تست‌ها، مستند بهره‌برداری.

---

## ۱۵) راهبرد تست
- Unit: envelope/normalize، واحدها (GB/bytes/ms)، capability detection، لینک/سابسکریپشن builder.
- Feature: Livewire admin CRUD سرور/پلن، Provisioner با HTTP fake (موفق/تایم‌اوت/وجود قبلی/depleted)، bulk preview+run، permissionها.
- Integration (اختیاری، env-gated): اتصال واقعی به یک 3x-ui sandbox با توکن.

---

## پیوست A — قواعد عملیاتی تأییدشده از سورس 3x-ui v3.12.0

1. Base path: کل API زیر `{basePath}/panel/api/...` است؛ `basePath` از تنظیم `webBasePath` می‌آید (پیش‌فرض `/`). هرگز `/panel/api` را hard-code نکنید؛ در `xui_servers.panel_path` ذخیره شود.
2. Domain validator: اگر `webDomain` تنظیم شده باشد، هر درخواست با Host متفاوت `403` می‌گیرد؛ درخواست باید دقیقاً با همان دامنه ارسال شود.
3. توکن API: scope آن `admin` است و هر درخواست به‌عنوان «کاربر با کمترین id» اجرا می‌شود (در پنل تک‌کاربره مشکلی نیست). توکن در دیتابیس hash می‌شود و فقط یک‌بار نمایش داده می‌شود.
4. Session: کوکی سمت‌کلاینت `3x-ui` با هر save عوض می‌شود؛ همیشه آخرین `Set-Cookie` ذخیره شود. توکن CSRF بعد از login باطل می‌شود → `GET /csrf-token` دوباره.
5. پاسخ‌ها: همه در HTTP 200 با `{success, msg, obj}`؛ خطای کسب‌وکار با `success:false` می‌آید. فقط 401/403/404/429 در سطح HTTP هستند.
6. سابسکریپشن: listener جدا (پورت پیش‌فرض 2096)؛ آدرس پایه از `subURI`؛ بدنه base64؛ هدر `Subscription-Userinfo`. سابسکریپشن ما باید این محتوا را server-side واکشی و pass-through کند (نه اینکه آدرس پنل را به مشتری بدهد).
7. لینک‌ها: از `GET /clients/links/{email}` یا `/clients/subLinks/{subId}` بگیرید؛ REALITY در هر فراخوانی SNI/shortId تصادفی می‌دهد → لینک‌ها را فقط برای نمایش کش کنید.
8. واحدها: `totalGB` و `clientStats.total` بایت؛ `expiryTime` میلی‌ثانیه؛ `Subscription-Userinfo.expire` ثانیه.
9. اعمال quota: پنل هر ۵ ثانیه وضعیت را بررسی و کلاینت را disable می‌کند؛ «قطع فوری» وجود ندارد.
10. محدودیت‌های واقعی: تاریخچه روزانه per-client وجود ندارد (فقط windows در زمان reset/renewal و `usageHistory`)، لاگ session per-client وجود ندارد، webhook ندارد، HA ندارد، سرعت per-client ندارد.
11. نرخ‌ها: login ۵ خطا/۵ دقیقه؛ سابسکریپشن rate-limit اختیاری؛ بدنه حداکثر ۱۰MiB؛ `/clients/list/paged` برای پیمایش زیاد.

## پیوست B — تصمیم‌های طراحی (نهایی برای فاز ۲)

- جدول مستقل `xui_servers` به‌جای توسل به `nas`: اعتبارنامه رمزنگاری‌شده، capacity، priority، version، capabilities. (اتصال اختیاری `nas_id` برای گزارش‌های یکپارچه.)
- `xui_clients` 1:1 با `accounts` به‌عنوان نگاشت فنی؛ `accounts` منبع حقیقت تجاری باقی می‌ماند.
- یک اکانت = یک کلاینت = یک یا چند Inbound روی یک سرور (3x-ui اجازه می‌دهد یک کلاینت به چند Inbound وصل شود). انتخاب سرور توسط استراتژی پلن انجام می‌شود؛ چند سرور برای یک اکانت در فاز بعد.
- Subscription از پنل پروکسی می‌شود تا با v2rayNG/Hiddify و همه transportها سازگار باشد؛ fallback: ساخت از `clients/links`.
- عملیات گروهی همیشه ابتدا remote و بعد DB (تا ناسازگاری ایجاد نشود)، با ثبت before/after و retry.
- همه دسترسی‌ها Gate مستقل + بررسی مالکیت؛ منو بدون فیلتر است، پس در `mount()` هم چک شود.

## پیوست C — فهرست فایل‌های تولیدی فاز F1

- `database/migrations/2026_12_10_000001_create_v2ray_tables.php`
- `app/Modules/V2ray/V2rayServiceProvider.php`
- `app/Modules/V2ray/Models/{XuiServer,XuiInbound,XuiClient,XuiSubscription}.php`
- `app/Modules/V2ray/Integration/{XuiPanelClient,XuiResult,XuiException,XuiCapabilities}.php`
- `app/Modules/V2ray/Support/{Units,ClientEmail}.php`
- `app/Livewire/Admin/V2ray/ServerList.php` + `View`
- `tests/Unit/V2ray/UnitsTest.php`, `tests/Feature/V2ray/ServerManagementTest.php`
