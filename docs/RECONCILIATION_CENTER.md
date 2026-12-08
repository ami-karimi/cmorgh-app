# مرکز بررسی مغایرت و پاکسازی سرویس‌ها

**System Reconciliation & Cleanup Center — پیاده‌سازی مرحله اول (WireGuard)**

این سند گزارش معماری فعلی، طراحی انجام‌شده، فایل‌ها، نحوه اجرا، تست‌ها و دستورالعمل استقرار را در یک جا جمع می‌کند. همه تغییرات افزایشی (additive) هستند و جریان فروش، تمدید و مدیریت کاربران موجود دست‌نخورده مانده است.

> اصل حاکم: شناسایی خودکار است، اما هیچ حذف خودکار و غیرقابل‌بازگشتی در نسخه اول فعال نیست. حذف Peer فقط با اقدام صریح مدیر، تطبیق دوباره با دیتابیس و ثبت Audit انجام می‌شود.

---

## ۱. خلاصه اجرایی

- دو صفحه مدیریتی اضافه شد: **بررسی مغایرت‌ها** در `/admin/reconciliation` و **پاکسازی سرویس‌های قدیمی** در `/admin/cleanup`.
- یک موتور مقایسه دوطرفه بین `wireguard_users` و Peerهای واقعی RouterOS ساخته شد که با Public Key و IP تطبیق می‌دهد، نه نام کاربری.
- ۲۱ نوع مغایرت مستقل، شش دسته اصلی، Severity، Action Policy و Fingerprint پایدار دارد.
- اقدامات حساس قبل از اجرا وضعیت سرور را دوباره می‌خوانند، Lock می‌گیرند، Dry Run دارند، نتیجه هر آیتم را جدا گزارش می‌کنند و Audit Log می‌سازند.
- اسکن پاکسازی روزانه کاندید می‌سازد؛ پاکسازی واقعی فقط پس از تأیید مدیر انجام می‌شود. Peer حذف/غیرفعال و رکورد سرویس آرشیو می‌شود؛ حذف فیزیکی وجود ندارد.
- چهار Job، چهار Command، Scheduler روزانه و خروجی CSV (سازگار با Excel) اضافه شد.

---

## ۲. گزارش Audit معماری فعلی

### ۲.۱ دیتابیس و موجودیت‌ها

| جدول | نقش | نکته مهم |
|---|---|---|
| `users` | حساب‌های پنل (مدیر، نماینده، مشتری) | نقش‌ها: admin/manager/agent/sub_agent/customer |
| `accounts` | سرویس VPN | ستون `service_group` نوع سرویس را تعیین می‌کند (`wireguard`, `l2tp_cisco`, ...) |
| `wireguard_users` | رکورد Peer و کلیدها | `user_id` در واقع به `accounts.id` اشاره می‌کند، نه `users.id` |
| `user_accounts` | ارتباط چندبه‌چند کاربر و سرویس | منبع اصلی مالکیت کاربر |
| `nas` | سرورها و اطلاعات MikroTik | `server_type` آرایه JSON یا رشته قدیمی است |
| `groups` | پلن‌ها | `group_volume` (GB)، `expire_type/value`، `mikrotik_speed` |
| `store_orders` | سفارش‌های فروشگاه | `account_id`, `paid_at`, `status` |
| `financial` | تراکنش کیف پول | `for`, `type`, `description` |
| `users_activity` | رخدادهای اکانت | منبع تکمیلی شواهد تمدید |
| `audit_logs` | Audit عمومی | برای اقدامات ما هم استفاده می‌شود |

### ۲.۲ ساختار WireGuard

- `wireguard_users` ستون‌های کلیدی دارد: `profile_name`، `user_id` (اکانت)، `server_id`، `public_key`، `client_private_key`، `user_ip`، `config_limit`، `rx/tx/last_rx/last_tx`، `is_enabled`.
- Peer روی RouterOS با `.id`، `public-key`، `allowed-address`، `disabled`، `last-handshake`، `rx/tx` شناخته می‌شود. برنامه در Peer هیچ `comment` یا نام کاربری ثبت نمی‌کند؛ بنابراین **نام کاربری روی سرور وجود ندارد**.
- اینترفیس مقصد در کد فعلی `ROS_WG_USERS` هاردکد شده و رنج IP در `findAvailableIp` هاردکد `12.11.10.2..254` است. این موضوع در Provider به‌صورت قابل تنظیم (`reconciliation.wireguard.interface`) مدل شد، اما رنج IP فعلی تغییر نکرده تا جریان صدور مختل نشود.
- ایجاد Peer در `WireguardService::createClient` و بازسازی در `rebuildClient` انجام می‌شود. حذف و تغییر وضعیت در `removeClient` و `toggleClientStatus` است. همه از `MikrotikApiService` استفاده می‌کنند.

### ۲.۳ منبع معتبر شناسایی Peer

به ترتیب اولویت:

1. **Public Key** (پایدارترین شناسه؛ در دیتابیس و سرور موجود است).
2. **آدرس IP اختصاص‌یافته** (`user_ip` در برابر `allowed-address`).
3. **شناسه رکورد دیتابیس** (`wireguard_users.id`) برای مسیرهای داخلی.
4. **سرور** (`server_id`) برای محدودکردن دامنه تطبیق.

نام کاربری، `profile_name` و `comment` هرگز به‌تنهایی مبنای حذف نیستند. اگر هیچ‌کدام از Public Key یا IP قابل تطبیق نباشد، Peer «ناشناس» تلقی می‌شود و حذف آن مسدود است.

### ۲.۴ حجم، انقضا و تمدید

- WireGuard به‌صورت ذاتی Accounting استاندارد ندارد. منبع عدد مصرف در این پروژه **Queue ساده MikroTik** است: `GET /queue/simple` و فیلد `bytes` به شکل `upload/download`.
- Command `vpn:sync-wg-usage` هر ۵ دقیقه Delta مصرف Queue را در `wireguard_users.rx/tx` و سپس `accounts.usage/upload_usage/download_usage` جمع می‌کند. اگر حجم از سقف بگذرد، `VpnManagerService::toggleAccount` صدا زده می‌شود.
- انقضا در دیتابیس با `expire_date` و Command `vpn:disable-expired` (روزانه) مدیریت می‌شود. سرور WireGuard مفهوم تاریخ انقضا ندارد؛ فقط `disabled` دارد. بنابراین مغایرت انقضا بر اساس «Peer فعال + سرویس منقضی در دیتابیس» سنجیده می‌شود، نه مقایسه تاریخ روی سرور.
- تمدید در `VpnManagerService::rechargeAccount` انجام می‌شود: ریست مصرف، به‌روزرسانی `max_usage` و `expire_date`، تغییر Queue speed و فعال‌سازی مجدد.

### ۲.۵ یافته‌های مهم Audit (بدون تغییر در این مرحله)

1. `toggleWireguard` وقتی `toggleClientStatus` سرور شکست بخورد، به‌جای برگرداندن شکست، `true` برمی‌گرداند و وضعیت سرور و دیتابیس می‌تواند واگرا شود. این دقیقاً یکی از مغایرت‌هایی است که مرکز جدید شناسایی می‌کند.
2. `changeWireguardServer` در حذف از سرور قدیم، `profile_name` را به `removeClient` می‌داد در حالی که این متد `public_key` انتظار دارد. این مورد در همین تغییرات اصلاح شد تا Action «تغییر سرور» امن باشد.
3. روی `wireguard_users` محدودیت Unique برای `public_key` و `user_ip` وجود ندارد؛ به همین دلیل تشخیص تکراری‌بودن بخشی از موتور است.
4. فایل‌های کانفیگ در `public/configs/*.conf` ذخیره می‌شوند و مسیر `download-wg/{profile}` بدون احراز هویت است. این ریسک امنیتی از قبل وجود دارد و در این تغییرات دست نخورده است؛ پیشنهاد می‌شود در تسک جداگانه به `storage` منتقل شود.
5. تاریخ دقیق «اتمام حجم» و «غیرفعال‌شدن» در دیتابیس تاریخی وجود نداشت. ستون‌های `quota_exhausted_at` و `disabled_at` اضافه شد و Observer از این پس آن‌ها را پر می‌کند. برای داده تاریخی، پاکسازی با `REQUIRES_REVIEW` و Confidence پایین رفتار می‌کند.
6. انتقال سرور WireGuard در `changeWireguardServer` قدیمی، ابتدا Peer قدیم را حذف می‌کرد و بعد Peer جدید می‌ساخت؛ در صورت خطا، کاربر بدون سرویس می‌ماند. همچنین `accounts.wg_server_id`، `config_limit`، `last_rx/last_tx` و وضعیت فعال/غیرفعال بودن Peer جدید به‌درستی به‌روزرسانی نمی‌شد و تراکنش/rollback نداشت. در دیتابیس فعلی ۵۸ اکانت تک‌کانفیگ با سرور اشتباه پیدا شد. سرویس جدید و Migration ترمیم اضافه شد.

---

## ۳. مدل داده جدید

### جداول

| جدول | کاربرد |
|---|---|
| `reconciliation_runs` | هر اجرای بررسی/اسکن/پاکسازی/بازبینی؛ نوع، وضعیت، پیشرفت، آمار، خطاها |
| `reconciliation_server_scans` | نتیجه Probe هر سرور در هر Run؛ `ok` یا `failed` (CHECK_FAILED) |
| `reconciliation_issues` | مغایرت‌ها با Fingerprint یکتا، وضعیت، شواهد، Public Key/IP، Handshake، یادداشت |
| `reconciliation_actions` | تاریخچه هر اقدام، قبل/بعد، Dry Run، خطا، درخواست تکراری |
| `cleanup_candidates` | کاندیدهای پاکسازی با دلیل، Anchor، روزهای گذشته، آخرین تمدید، وضعیت Peer |
| `service_lifecycle_events` | رخدادهای Created/Renewed/Disabled/Quota/CleanedUp برای شواهد تمدید |
| `reconciliation_server_access` | محدودکردن مدیر به سرورهای مشخص (اختیاری) |

### ستون‌های اضافه‌شده به `accounts`

- `disabled_at`: زمان غیرفعال‌شدن (برای قانون ۳۰ روز).
- `quota_exhausted_at`: زمان رسیدن مصرف به سقف.
- `archived_at`, `archived_by`, `archive_reason`: آرشیو کنترل‌شده به‌جای حذف فیزیکی.

همه Migrationها guarded هستند و در صورت وجود جدول/ستون، دوباره اجرا نمی‌شوند. `down()` برای جلوگیری از حذف تاریخچه، عملیات مخرب انجام نمی‌دهد.

---

## ۴. انواع مغایرت

| کد | عنوان | Severity | اقدام پیشنهادی |
|---|---|---|---|
| `SERVER_ONLY_PEER` | Peer فقط روی سرور | بحرانی | حذف از سرور پس از تطبیق کامل |
| `DATABASE_ONLY_PEER` | Peer فقط در دیتابیس | بحرانی | ایجاد مجدد با همان کلید/IP |
| `DATABASE_DISABLED_SERVER_ACTIVE` | دیتابیس غیرفعال، سرور فعال | بحرانی | غیرفعال‌سازی Peer (نه فعال‌سازی مجدد) |
| `DATABASE_ACTIVE_SERVER_DISABLED` | دیتابیس فعال، سرور غیرفعال | هشدار | فعال‌سازی پس از اعتبارسنجی |
| `PUBLIC_KEY_MISMATCH` | اختلاف Public Key | بحرانی | غیرفعال‌سازی/بررسی دستی (بدون بازنویسی کورکورانه) |
| `IP_MISMATCH` | اختلاف IP | هشدار | همگام‌سازی کنترل‌شده دیتابیس از سرور |
| `ALLOWED_IPS_MISMATCH` | Allowed IPs متفاوت | هشدار | بررسی دستی / غیرفعال‌سازی |
| `PEER_ON_WRONG_SERVER` | Peer روی سرور اشتباه | بحرانی | غیرفعال‌سازی، حذف، یا انتقال رکورد دیتابیس به سرور واقعی |
| `SUPERSEDED_SERVER_PEER` | Peer قدیمی/جایگزین‌شده | هشدار | حذف کانفیگ قدیمی، بررسی یا نادیده گرفتن |
| `MISSING_PEER_METADATA` | نبود کلید/IP برای ساخت | هشدار | بررسی دستی |
| `INVALID_PEER_DATA` | کلید/IP نامعتبر | هشدار | بررسی دستی |
| `DUPLICATE_PUBLIC_KEY` | Public Key تکراری | بحرانی | بررسی و انتخاب رکورد معتبر |
| `IP_CONFLICT` | تداخل IP | بحرانی | بررسی دستی |
| `MULTIPLE_PEERS_SAME_IDENTITY` | چند Peer برای یک سرویس | هشدار | بررسی دستی |
| `ORPHANED_DATABASE_PEER` | رکورد بدون اکانت/مالک | بحرانی | بررسی مدیریتی (بدون حذف خودکار) |
| `SERVICE_WITHOUT_OWNER` | سرویس بدون کاربر | بحرانی | بررسی مدیریتی |
| `EXPIRED_SERVICE_PEER_ACTIVE` | منقضی با Peer فعال | بحرانی | غیرفعال/حذف Peer |
| `QUOTA_EXHAUSTED_PEER_ACTIVE` | حجم تمام‌شده با Peer فعال | بحرانی | غیرفعال/حذف Peer |
| `QUOTA_AVAILABLE_PEER_DISABLED` | حجم موجود ولی Peer غیرفعال | هشدار | فعال‌سازی پس از بررسی پرداخت/انقضا |
| `INVALID_USAGE_VALUE` | حجم منفی/نامعتبر | هشدار | بررسی دستی |
| `USAGE_MISMATCH` | اختلاف آمار دیتابیس و Queue | اطلاعاتی | بررسی دستی (منبع: Queue) |
| `SPEED_LIMIT_MISMATCH` | محدودیت سرعت قدیمی | هشدار | اصلاح Queue و مقدار دیتابیس |

نکته مهم: رنج IP در همه سرورها تکرار می‌شود (`12.11.10.x`)، بنابراین IP فقط در محدوده همان سرور یکتاست و هویت سراسری فقط با Public Key سنجیده می‌شود. این اصل هم در تشخیص «Peer روی سرور اشتباه» و هم در مجوز حذف اعمال شده است.

Fingerprint هر مغایرت از `protocol + server_id + issue_type + identity` ساخته می‌شود. Identity برای Peerهای دیتابیس `wg:{id}` و برای Peerهای ناشناس `key:{publicKey}` یا `ip:{ip}` است. این باعث می‌شود اجرای دوباره، رکورد تکراری نسازد.

---

## ۵. معماری سرویس‌ها

- **`InventoryProvider`**: قرارداد خواندن موجودی سرور. پیاده‌سازی فعلی `WireGuardInventoryProvider` است. افزودن OpenVPN/L2TP فقط با ساخت Provider جدید و ثبت در `InventoryProviderRegistry` انجام می‌شود.
- **`PeerOperator`**: قرارداد عملیات نوشتن روی سرور. پیاده‌سازی `WireGuardPeerOperator` تمام عملیات را به `WireguardService` موجود می‌سپارد؛ Controllerها هیچ دسترسی مستقیمی به سرور ندارند.
- **`ReconciliationEngine`**: برای هر سرور، Lock، Probe با Retry، بارگذاری Snapshot دیتابیس، ساخت Index سراسری Public Key/IP، اجرای Detectorها، ذخیره/به‌روزرسانی مغایرت‌ها و Resolve خودکار موارد از بین رفته.
- **Detectorها**: `PresenceDetector`, `IdentityDetector`, `DuplicateDetector`, `OwnershipDetector`, `StateDetector`.
- **`ReconciliationActionService`**: اعتبارسنجی Action، Lock، Probe دوباره، تطبیق هویت، اجرای Operator، بازبینی پس از عمل، Audit.
- **`CleanupScanner` / `CleanupProcessor`**: شناسایی و اجرای کنترل‌شده پاکسازی.
- **Query Services**: `ReconciliationQuery` و `CleanupQuery` برای فیلتر، آمار و Export.

### رفتار در خطای سرور

- Probe ناموفق = `reconciliation_server_scans.status = failed` و Run `failed/partial` می‌شود.
- هیچ مغایرتی برای آن سرور Resolve نمی‌شود؛ داده قبلی حفظ می‌شود.
- در UI به‌صورت «سرور ناموفق» و `CHECK_FAILED` دیده می‌شود؛ مغایرت قطعی جدید ساخته نمی‌شود.

---

## ۵.۱. انتقال سرور WireGuard (Change Server)

مسیر جدید `WireGuardServerMigrationService` اصولی کار می‌کند:

1. Lock روی همان کانفیگ برای جلوگیری از انتقال هم‌زمان.
2. بررسی اتصال و وضعیت هر دو سرور مبدأ و مقصد پیش از هر تغییر.
3. ساخت Peer جدید روی سرور مقصد **قبل از** حذف Peer قدیم؛ اگر ساخت مقصد شکست بخورد، سرویس قبلی دست‌نخورده می‌ماند.
4. تأیید وجود Peer جدید، یکتا بودن IP و عدم تداخل با Peerهای سرور مقصد.
5. فعال یا غیرفعال کردن Peer جدید طبق وضعیت واقعی سرویس (منقضی/غیرفعال/اتمام حجم).
6. به‌روزرسانی اتمیک در دیتابیس: `server_id`، `public_key`، `client_private_key`، `user_ip`، `profile_name`، `config_limit`، `last_rx`، `last_tx`، `is_enabled` و در صورت تک‌کانفیگ بودن، `accounts.wg_server_id`.
7. حذف Peer قدیم از سرور مبدأ بعد از موفقیت دیتابیس؛ در صورت شکست، سرویس جدید کار می‌کند و هشدار ثبت می‌شود.
8. آرشیو فایل کانفیگ قدیم و ثبت Audit و Lifecycle Event.

اگر هر مرحله قبل از Commit دیتابیس شکست بخورد، Peer جدید و فایل کانفیگ آن حذف می‌شوند و سرویس قبلی بدون تغییر باقی می‌ماند. مشتری باید کانفیگ جدید را دریافت کند.

---

## ۵.۲. بررسی و ترمیم کلیدهای WireGuard

Command اختصاصی:

```bash
# فقط گزارش
php artisan vpn:audit-wg-keys --csv=storage/app/wg-key-audit.csv

# اصلاح فقط مواردی که با کلید خصوصی قابل اثبات هستند
php artisan vpn:audit-wg-keys --repair-safe
```

برای تغییر سرور، تاریخچه کلید قدیمی در جدول `wireguard_key_history` ثبت می‌شود. بنابراین Peerهای باقی‌مانده از کانفیگ قبلی در اسکن بعدی به‌جای `SERVER_ONLY_PEER` با نوع `SUPERSEDED_SERVER_PEER` و اتصال به اکانت/کاربر نمایش داده می‌شوند. این جدول از این پس از «کانفیگ هست، یوزر نیست» جلوگیری می‌کند. برای Peerهای قدیمی قبل از افزودن این جدول، تاریخچه‌ای وجود ندارد و باید از Backup قدیمی بازیابی یا توسط مدیر پاک‌سازی شوند.

قاعده: **Public Key سرور به‌تنهایی منبع اعتبار نیست.** فقط وقتی کلید خصوصی دیتابیس یا فایل کانفیگ، همان Public Key سرور را تولید کند، اجازه همگام‌سازی خودکار وجود دارد. دسته‌ها:

- `OK`: کلید خصوصی، Public Key و Peer سرور هم‌خوان‌اند.
- `SAFE_UPDATE_PUBLIC_FROM_SERVER`: Public Key دیتابیس اشتباه است، اما کلید خصوصی اثبات می‌کند که کلید سرور درست است؛ امن برای اصلاح.
- `SAFE_UPDATE_KEYS_FROM_CONFIG`: کلید خصوصی فایل کانفیگ با سرور هم‌خوان است؛ امن برای اصلاح.
- `SAFE_UPDATE_PRIVATE_FROM_FILE`: Public Key دیتابیس درست است و کلید خصوصی از فایل قابل بازیابی است.
- `DB_KEYPAIR_VALID_SERVER_PEER_FOREIGN`: جفت کلید دیتابیس معتبر است، اما Peer موجود در IP دیتابیس متعلق به کلید دیگری است؛ معمولاً تداخل IP یا Peer اشتباه است و باید از Reconciliation اصلاح شود، نه با overwrite کردن Public Key.
- `MANUAL_REVIEW` / `NO_PRIVATE_KEY`: نمی‌توان با اطمینان تشخیص داد؛ اگر سرویس فعال است، کلید/کانفیگ را rotate کنید یا از فایل اصلی کاربر بازیابی کنید.
- `NO_SERVER_PEER`: سرویس در دیتابیس هست ولی Peer متناظر روی سرور نیست.

در وضعیت فعلی دیتابیس محلی: ۳۲۷ مورد سالم، ۳ مورد با اثبات کلید خصوصی اصلاح شد، ۳۲ مورد جفت‌کلید معتبر ولی Peer سرور غریبه، ۶۴ مورد نیازمند بررسی دستی، ۱۵ مورد بدون کلید خصوصی و ۵ مورد بدون Peer. CSV کامل: `storage/app/wg-key-audit.csv`.

---

## ۶. Actions و قوانین امنیتی

| اقدام | توضیح |
|---|---|
| `DELETE_SERVER_PEER` | فقط پس از Probe مجدد، تطبیق Public Key و بررسی اینکه Peer به رکورد دیگری در دیتابیس تعلق ندارد |
| `RECREATE_SERVER_PEER` | فقط برای DATABASE_ONLY؛ بررسی تداخل Key/IP در دیتابیس و نبود Peer روی سرور؛ استفاده از همان کلید/کانفیگ |
| `DISABLE_SERVER_PEER` | با تطبیق `.id` و Public Key؛ پیش‌فرض ایمن برای دیتابیس غیرفعال/سرور فعال |
| `ENABLE_SERVER_PEER` | فقط اگر سرویس فعال، منقضی‌نشده، دارای حجم، پلن فعال و بدون سفارش Pending باشد |
| `DISABLE_DATABASE_SERVICE` | فقط دیتابیس؛ Peer سرور دست‌نخورده می‌ماند |
| `SYNC_DATABASE_METADATA` | همگام‌سازی IP از سرور با بررسی تداخل؛ برای Public Key استفاده نمی‌شود |
| `UPDATE_SPEED_LIMIT` | اصلاح Queue و `config_limit` |
| `SYNC_DATABASE_SERVER` | انتقال رکورد `wireguard_users` به سروری که Peer واقعاً روی آن است؛ با بررسی تداخل Public Key/IP |

برای مغایرت `PEER_ON_WRONG_SERVER`، سه اقدام اصلی وجود دارد: غیرفعال‌سازی Peer، حذف Peer، یا انتقال رکورد دیتابیس به سرور واقعی. تا زمانی که Peer روی سرور دیگری **فعال** باشد، پاکسازی خودکار آن سرویس مسدود می‌شود تا سرویس منقضی‌شده همچنان قابل استفاده نماند.
| `CHANGE_SERVER` | انتقال سرویس DATABASE_ONLY به سرور دیگر با ساخت کلید/کانفیگ جدید؛ نیازمند تأیید صریح |
| `MARK_FOR_REVIEW` / `IGNORE_ISSUE` / `RESOLVE_MANUALLY` / `RESTORE_ISSUE` | مدیریت وضعیت بررسی |

قوانین پیاده‌شده:

1. Probe مجدد قبل از هر Action؛ تغییر وضعیت = توقف و پیام State Changed.
2. Lock سراسری Cache برای هر Issue و هر Server Mutation؛ جلوگیری از Race.
3. Dry Run برای همه Actionها؛ عملیات گروهی بدون Dry Run اجرا نمی‌شود.
4. Idempotency با `request_key`؛ درخواست تکراری عملیات دوباره نمی‌سازد.
5. نتیجه هر آیتم در عملیات گروهی جدا ثبت می‌شود.
6. همه اقدامات در `reconciliation_actions` و `audit_logs` و در صورت وجود اکانت در `users_activity` ثبت می‌شوند.
7. هیچ Private Key یا Secretی در شواهد، Audit، CSV یا پاسخ صفحه قرار نمی‌گیرد.
8. بازبینی خودکار پس از عمل؛ اگر مغایرت باقی بماند، Issue باز می‌ماند.

---

## ۷. پاکسازی سرویس‌های قدیمی

### قواعد شناسایی (پیش‌فرض ۳۰ روز، قابل تغییر با ENV)

- `EXPIRED_NOT_RENEWED`: انقضا بیش از ۳۰ روز، بدون تمدید موفق و بدون سرویس جایگزین فعال.
- `QUOTA_EXHAUSTED_NOT_RENEWED`: حجم تمام‌شده بیش از ۳۰ روز، بدون تمدید/خرید و بدون جایگزین. اگر تاریخ اتمام ثبت نشده باشد، Status = `REQUIRES_REVIEW`.
- `INACTIVE_OLD_SERVICE`: غیرفعال بیش از ۳۰ روز. اگر `disabled_at` ثبت نشده باشد، از `updated_at` به‌عنوان تخمین استفاده می‌شود و `REQUIRES_REVIEW` می‌شود.
- `ORPHANED_NO_OWNER` / `ORPHANED_OWNER_DELETED` / `ORPHANED_NO_OPERATIONAL_STATE`: دسته جدا و همیشه نیازمند بررسی.

### منابع شواهد تمدید

1. `service_lifecycle_events` (رخداد Renewed).
2. `store_orders` با وضعیت paid/approved و `paid_at` بعد از تاریخ مرجع.
3. `financial` (برداشت کیف پول با توضیح شامل نام کاربری).
4. `users_activity` با الگوهای مشخص تمدید.

وجود هر یک از این شواهد باعث خروج کاندید از صف می‌شود. وجود سرویس فعال دیگر برای همان کاربر نیز مانع پاکسازی سرویس قدیمی است؛ بنابراین سرویس فعال دیگر کاربر هرگز هدف قرار نمی‌گیرد.

### چرخه وضعیت

`PENDING` → `APPROVED` → `PROCESSING` → `COMPLETED` / `FAILED`؛ همچنین `IGNORED` و `REQUIRES_REVIEW`.

### عملیات پاکسازی

1. بازبینی مجدد تمدید، سفارش، جایگزین فعال.
2. Probe سرور؛ اگر در دسترس نباشد هیچ تغییری در دیتابیس انجام نمی‌شود.
3. تطبیق Public Key/IP؛ فقط Peer تأییدشده حذف یا غیرفعال می‌شود (پیش‌فرض: delete).
4. تأیید حذف توسط Operator (خواندن مجدد سرور).
5. آرشیو اکانت: `archived_at`، `archived_by`، `archive_reason`، `is_enabled=0`؛ رکورد و کاربر حذف فیزیکی نمی‌شوند.
6. ثبت Lifecycle Event، Action History و Audit.

حذف فیزیکی رکورد یا کاربر در این نسخه **پیاده‌سازی نشده** و `allow_physical_delete` پیش‌فرض false است.

---

## ۸. Jobها، Commandها و Scheduler

| Job | کار |
|---|---|
| `RunServerReconciliationJob` | بررسی یک سرور در یک Run؛ Lock سرور، سقف هم‌زمانی، WithoutOverlapping |
| `ScanExpiredServicesJob` | اسکن روزانه کاندیدهای پاکسازی |
| `ProcessCleanupJob` | اجرای پاکسازی گروهی تأییدشده |
| `VerifyReconciliationResultJob` | بازبینی سرور/نتیجه اصلاح |

| Command | کار |
|---|---|
| `reconciliation:run [--server=] [--sync]` | اجرای بررسی |
| `reconciliation:verify [--server=] [--issue=]` | بازبینی و Resolve خودکار |
| `cleanup:scan [--sync]` | ساخت کاندیدها |
| `cleanup:process [--candidates=*] [--all] [--dry-run] [--actor=]` | پاکسازی کنترل‌شده |
| `reconciliation:access {user} [--allow=*] [--deny=*]` | محدودکردن مدیر به سرورها |

### Scheduler (`routes/console.php`)

- `reconciliation:run` روزانه ۰۲:۳۰
- `cleanup:scan` روزانه ۰۳:۱۵
- پاکسازی خودکار عمداً زمان‌بندی نشده است.

برای کارکرد Queue:

```bash
php artisan queue:work --queue=default --tries=1 --timeout=900
```

اگر `RECONCILIATION_QUEUE` را تغییر دادید، همان نام را به Worker بدهید.

---

## ۹. رابط کاربری

### بررسی مغایرت‌ها — `/admin/reconciliation`

- ۸ کارت آماری: سرورهای بررسی‌شده، Peer دیتابیس/سرور، کل مغایرت‌ها، بحرانی، نیازمند بررسی، قابل اصلاح، آخرین بررسی.
- جدول با Checkbox، نوع سرویس، سرور، کاربر، نوع مغایرت، وضعیت دیتابیس ↔ سرور، شدت، زمان شناسایی، Handshake و عملیات.
- فیلترها: سرور، نوع مغایرت، شدت، وضعیت بررسی، بازه تاریخ، کاربر/یوزرنیم/IP/کلید، فقط قابل اصلاح.
- Drawer جزئیات با شواهد، پیشنهاد اصلاح، اقدامات مجاز، یادداشت و تاریخچه.
- Modal تأیید برای اقدامات حساس؛ نمایش نتیجه هر آیتم در عملیات گروهی؛ Dry Run.
- تب تاریخچه اجراها با درصد پیشرفت، آمار، خطاها.
- CSV با BOM برای Excel.

### تنظیمات ماژول — `/admin/reconciliation/settings`

- تمام مقادیر از پنل قابل تغییر هستند: فعال بودن زمان‌بندی، نام صف، سقف بررسی هم‌زمان، Timeout، Retry، اجازه حذف Peer، فعال بودن اسکن پاکسازی، رفتار Peer و سه آستانه ۳۰ روزه.
- مقادیر در جدول `settings` ذخیره می‌شوند و بر `.env` اولویت دارند؛ `.env` فقط Fallback است.
- تغییرات پس از ذخیره بلافاصله در همان Process اعمال می‌شوند و از درخواست بعدی نیز از طریق `AppServiceProvider::booted` روی Config اعمال می‌شوند.
- دکمه «بازگشت به پیش‌فرض .env» تنظیمات پنل را حذف می‌کند.
- هر تغییر با `AuditLog` ثبت می‌شود. تغییر نام صف نیازمند ری‌استارت Worker است.

### پاکسازی سرویس‌های قدیمی — `/admin/cleanup`

- ۶ کارت آماری؛ جدول کاندیدها با دلیل، انقضا، روزهای گذشته، آخرین تمدید، وضعیت Peer و وضعیت.
- فیلترها و Drawer جزئیات؛ تأیید، بررسی مجدد، پاکسازی، نادیده گرفتن، بازگرداندن، یادداشت و تاریخچه.
- Dry Run گروهی؛ Modal تأیید پاکسازی؛ خروجی CSV.

هر دو صفحه Responsive هستند و در موبایل به کارت‌های مستقل تبدیل می‌شوند.

---

## ۱۰. فایل‌های ایجاد/تغییر یافته

### Backend جدید

- `app/Enums/Reconciliation/*` — انواع Issue، Severity، Action، Run، Cleanup، Lifecycle.
- `app/Support/Reconciliation/*` — DTOهای ServerPeer، PeerQueue، DatabasePeer، DetectedIssue، DetectionContext، CleanupEligibility.
- `app/Services/Reconciliation/*` — Provider/Operator Registry، Engine، Detectorها، Matcher، Lock، Action، Run، Verifier، Dispatcher، Query، Access Policy.
- `app/Services/Reconciliation/Cleanup/*` — Renewal Resolver، Replacement Resolver، Eligibility، Scanner، Processor، Query.
- `app/Models/ReconciliationRun.php`، `ReconciliationServerScan.php`، `ReconciliationIssue.php`، `ReconciliationAction.php`، `CleanupCandidate.php`، `ServiceLifecycleEvent.php`، `ReconciliationServerAccess.php`.
- `app/Jobs/RunServerReconciliationJob.php`، `ScanExpiredServicesJob.php`، `ProcessCleanupJob.php`، `VerifyReconciliationResultJob.php`.
- `app/Console/Commands/RunReconciliationCommand.php`، `VerifyReconciliationCommand.php`، `ScanCleanupCandidatesCommand.php`، `ProcessCleanupCommand.php`، `ReconciliationServerAccessCommand.php`.
- `app/Livewire/Admin/ReconciliationCenter.php`، `CleanupCenter.php` و `ReconciliationSettingsPage.php`.
- `app/Services/Reconciliation/ReconciliationSettings.php` (Settings DB + override config).
- `app/Http/Controllers/Admin/ReconciliationExportController.php`.
- `app/Observers/ServiceLifecycleObserver.php`.
- `config/reconciliation.php`.
- `database/migrations/2026_12_07_000001_create_reconciliation_tables.php`.
- `database/migrations/2026_12_07_000002_repair_wireguard_account_servers.php` (ترمیم یک‌باره ۵۸ اکانت تک‌کانفیگ).
- `database/migrations/2026_12_07_000003_create_wireguard_key_history.php` (تاریخچه کلید قدیمی در تغییر سرور).
- `app/Models/WireGuardKeyHistory.php`.

### فرانت‌اند

- `resources/views/livewire/admin/reconciliation-center.blade.php`
- `resources/views/livewire/admin/cleanup-center.blade.php`
- `resources/views/livewire/admin/reconciliation-settings.blade.php`
- `resources/views/layouts/partials/admin/sidebar.blade.php` (دو آیتم منو)
- `app/Mobile/MobileNavigation.php` (منوی موبایل)

### تغییرات افزایشی در کد موجود

- `app/Services/WireguardService.php`: متدهای `probeInventory`، `deletePeerVerified`، `setPeerEnabledVerified` (بدون تغییر متدهای قبلی).
- `app/Services/VpnManagerService.php`: `changeWireguardServer` به سرویس امن انتقال سرور واگذار شد.
- `app/Services/WireGuardServerMigrationService.php`: ایجاد Peer مقصد، تأیید، به‌روزرسانی اتمیک دیتابیس، حذف Peer قدیم، Rollback و آرشیو کانفیگ.
- `app/Services/WireGuardKeyAuditService.php`: دسته‌بندی کلیدها و اصلاح فقط موارد قابل اثبات.
- `app/Console/Commands/AuditWireGuardKeysCommand.php`: `vpn:audit-wg-keys`.
- `app/Models/Accounts.php`: Cast ستون‌های چرخه عمر.
- `app/Providers/AppServiceProvider.php`: ثبت Observer چرخه عمر.
- `app/Helper/Helper.php`: توابع نمایش بایت و تاریخ شمسی.
- `routes/web.php`، `routes/console.php`، `.env.example`.

### تست‌ها

- `tests/Feature/ReconciliationDetectionTest.php`
- `tests/Feature/ReconciliationActionTest.php`
- `tests/Feature/CleanupCenterTest.php`
- `tests/Feature/ReconciliationLivewireTest.php`
- `tests/Feature/ReconciliationAccessTest.php`
- `tests/Feature/ReconciliationExportTest.php`
- `tests/Feature/ReconciliationCenterSmokeTest.php`
- `tests/Feature/ReconciliationSettingsTest.php`
- `tests/Feature/WireGuardServerMigrationTest.php`
- `tests/Feature/WireGuardKeyAuditTest.php`
- `tests/Feature/ReconciliationTestCase.php` و `tests/Support/FakeWireGuardProvider.php`، `FakeWireGuardOperator.php`.

---

## ۱۱. گزارش تست‌ها

تست‌های ماژول: **۵۰ تست / ۱۴۹ Assertion — همه Pass**.

پوشش سناریوهای الزامی:

| سناریو | تست |
|---|---|
| Peer فقط روی سرور | `ReconciliationDetectionTest::test_server_only_peer_is_detected` |
| Peer فقط در دیتابیس | `test_database_only_peer_is_detected` |
| دیتابیس غیرفعال/سرور فعال | `test_database_disabled_server_active_is_detected` |
| دیتابیس فعال/سرور غیرفعال | `test_database_active_server_disabled_is_detected` |
| Public Key متفاوت | `test_public_key_mismatch_is_detected_with_ip_identity` |
| IP تکراری | `test_duplicate_ip_is_detected` |
| سرویس منقضی و Peer فعال | `test_expired_service_with_active_peer_is_detected` |
| حجم تمام‌شده و Peer فعال | `test_quota_exhausted_with_active_peer_is_detected` |
| سرور در دسترس نیست | `test_unreachable_server_keeps_previous_issues_and_marks_run_partial` |
| پس از اصلاح رفع شود | `test_resolved_issue_is_auto_resolved_when_peer_disappears` و Action tests |
| حذف ناشناس مسدود شود | `test_delete_refuses_when_a_database_owner_appears` |
| Dry Run | `test_dry_run_does_not_mutate_server_or_database` |
| Lock هم‌زمانی | `test_action_is_skipped_when_issue_lock_is_held` |
| عملیات گروهی بخشی موفق/ناموفق | `test_bulk_action_shows_per_item_success_and_failure` |
| کاربر قبل از پاکسازی تمدید می‌کند | `test_renewal_between_detection_and_processing_cancels_cleanup` |
| چند سرویس و فقط یکی قدیمی | `test_active_replacement_service_blocks_cleanup_of_old_service` |
| پاکسازی بدون حذف فیزیکی | `test_processing_archives_account_and_deletes_verified_peer` |

اجرای کل تست‌ها: `php artisan test` — نتیجه نهایی **۲۴۵ Pass / ۴ Fail**. چهار Fail مربوط به تست‌های قبلی Migration rollback و وبهوک بانک هستند و قبل از این تغییرات هم Fail بودند؛ هیچ تست جدیدی Fail نمی‌شود. یک بررسی واقعی read-only نیز روی یکی از سرورهای WireGuard انجام شد و موتور، مغایرت‌های واقعی (از جمله اختلاف سرعت Queue و مصرف) را بدون تغییر روی سرور گزارش کرد.

---

## ۱۲. استقرار و فعال‌سازی

1. از دیتابیس و فایل‌ها Backup بگیرید.
2. کد را Deploy کنید و در صورت نیاز `composer dump-autoload` بزنید.
3. `php artisan migrate --force` (فقط جداول/ستون‌های جدید؛ هیچ ردیفی حذف نمی‌شود).
4. `php artisan config:clear` سپس در صورت استفاده `php artisan config:cache` و `php artisan route:cache`.
5. Worker صف را ری‌استارت کنید: `php artisan queue:restart` و Worker با `--tries=1 --timeout=900` اجرا شود.
6. Cron سرور باید `php artisan schedule:run` را هر دقیقه اجرا کند.
7. ابتدا یک سرور را دستی تست کنید: `php artisan reconciliation:run --sync --server=<ID>`.
8. صفحه `/admin/reconciliation` را باز کنید و نتیجه را بررسی کنید. در صورت نیاز `php artisan cleanup:scan --sync` بزنید.
9. برای اولین پاکسازی، از Dry Run استفاده کنید و سپس یک کاندید را تأیید و پاکسازی کنید.
10. در صورت تمایل `CLEANUP_PEER_ACTION=disable` را برای غیرفعال‌سازی به‌جای حذف تنظیم کنید.

### محدودکردن مدیر به سرورها

```bash
php artisan reconciliation:access admin@example.com --allow=58 --allow=59
php artisan reconciliation:access admin@example.com --deny=59
```
اگر برای هیچ مدیری رکوردی ثبت نشود، رفتار قبلی (دسترسی همه) حفظ می‌شود. Admin همیشه همه سرورها را می‌بیند.

---

## ۱۳. محدودیت‌ها و توسعه بعدی

- مرحله اول فقط WireGuard را شناسایی و اصلاح می‌کند. برای OpenVPN/L2TP باید `InventoryProvider` و `PeerOperator` جدید ساخته و در Registryها ثبت شود؛ UI و مدل داده آماده است.
- Accounting فقط از Queue MikroTik می‌آید. اگر سروری Queue ندارد، `USAGE_MISMATCH` ساخته نمی‌شود و عدد تخمینی ثبت نمی‌شود.
- تاریخ اتمام حجم برای داده قدیمی وجود ندارد؛ این موارد `REQUIRES_REVIEW` می‌شوند و به‌صورت خودکار پاک نمی‌شوند.
- تغییر سرور مقصد پیاده‌سازی شده اما چون کلید و کانفیگ جدید می‌سازد، فقط برای DATABASE_ONLY، با تأیید صریح و Dry Run پیشنهاد می‌شود. حذف فیزیکی رکورد/کاربر در این نسخه ارائه نشده است.
- فایل‌های کانفیگ قدیمی در `public/configs` باقی می‌مانند؛ پاکسازی آن‌ها نیازمند تصمیم جداگانه و بررسی دسترسی عمومی است.
- سقف هم‌زمانی سرورها با Cache Slot کنترل می‌شود؛ در محیط چندسروری از Cache مشترک (Redis) استفاده کنید.

---

## ۱۴. نکات امنیتی باقی‌مانده در پروژه

- دسترسی عمومی به فایل‌های کانفیگ WireGuard و مسیر `download-wg` یکی از ریسک‌های موجود است و باید جداگانه اصلاح شود.
- `toggleWireguard` در صورت خطای سرور، وضعیت دیتابیس را تغییر می‌دهد؛ مرکز مغایرت این واگرایی را پیدا می‌کند اما اصلاح منطق اصلی نیازمند تسک جداگانه و تست regression است.
- رمز MikroTik در جدول `nas` به‌صورت متن ذخیره می‌شود؛ پیشنهاد استفاده از رمزنگاری در لایه مدل/تنظیمات.
- همه Actionهای حساس علاوه بر Audit اختصاصی، در `audit_logs` عمومی هم ثبت می‌شوند.

---

## ۱۵. نتیجه

اکنون مدیر می‌تواند از پنل، دیتابیس و Peerهای واقعی WireGuard را دوطرفه مقایسه کند، مغایرت‌ها را با شواهد فنی ببیند، عملیات کنترل‌شده را با Dry Run و تأیید اجرا کند و سرویس‌های قدیمی را با بررسی تاریخچه تمدید، آرشیو و پاک‌سازی کند. هیچ مرحله‌ای بدون ثبت تاریخچه و بدون امکان بازبینی انجام نمی‌شود.

