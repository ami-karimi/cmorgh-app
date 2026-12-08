# اعلان‌های تلگرام مدیران (Cmorgh App)

این سند راه‌اندازی، معماری، امنیت و بهره‌برداری از سیستم اعلان تلگرام مدیران را توضیح می‌دهد.

## ۱. نمای کلی

هر رخداد مهم در یک Event کلاسیک لاراول ثبت می‌شود. یک Listener اختصاصی، داده‌های قابل نمایش را آماده می‌کند و `App\Services\TelegramNotificationService` را صدا می‌زند. این سرویس:

1. فعال بودن کل اعلان‌ها، ربات و همان نوع رویداد را بررسی می‌کند.
2. گیرندگان فعال (یا گیرندگان اختصاصی همان رویداد) را انتخاب می‌کند.
3. قالب پیام را رندر و مقادیر را بر اساس Parse Mode امن‌سازی می‌کند.
4. برای هر گیرنده یک ردیف `telegram_notification_logs` با کلید یکتای Idempotency می‌سازد.
5. `SendTelegramNotificationJob` را در Queue قرار می‌دهد.

اگر Telegram در دسترس نباشد، فقط Job ناموفق می‌شود؛ ثبت سفارش، تیکت یا پرداخت تحت تأثیر قرار نمی‌گیرد. تمام خطاها در Listener و سرویس گرفته می‌شوند.

### جریان داده

```text
Domain action (order/ticket/payment/user/backup)
        │
        ▼
Domain Event  ──►  Listener (data + dedupe key)
        │
        ▼
TelegramNotificationService.notify()
        │  (event/bot/recipient checks, template render)
        ▼
telegram_notification_logs  ──►  Queue Job  ──►  Telegram Bot API
                                      │
                                      ├─ retry/backoff (4 tries)
                                      └─ failed/error recorded
```

## ۲. فایل‌های اصلی

| مسیر | نقش |
| --- | --- |
| `config/telegram-notifications.php` | تنظیمات اتصال، Queue، Retry و محدودیت طول پیام |
| `app/Support/TelegramNotificationEvent.php` | فهرست رسمی رویدادها، برچسب، قالب پیش‌فرض و متغیرها |
| `app/Services/TelegramNotificationService.php` | سرویس مرکزی: بررسی تنظیمات، رندر، Dedupe، ثبت Log، تست اتصال و ارسال |
| `app/Services/Telegram/TelegramClient.php` | تنها لایه‌ای که مستقیماً با Bot API ارتباط دارد |
| `app/Jobs/SendTelegramNotificationJob.php` | ارسال غیرهم‌زمان، Retry/Backoff و احترام به 429 |
| `app/Events/*` و `app/Listeners/*` | رویدادها و Listenerهای دامنه |
| `app/Observers/*` | تبدیل تغییرات مدل‌ها به رویدادهای دامنه |
| `app/Livewire/Admin/NotificationSettings.php` | صفحه تنظیمات پنل مدیریت |
| `resources/views/livewire/admin/notification-settings.blade.php` | رابط کاربری Responsive |
| `database/migrations/2026_12_06_000017_create_telegram_notification_tables.php` | چهار جدول اعلان |
| `app/Console/Commands/TestTelegramNotifications.php` | تست اتصال/ارسال/فایل از خط فرمان |
| `app/Services/Backup/BackupFileDeliveryService.php` | کانال مستقل ارسال فایل بکاپ (مرحله‌بندی، محدودیت حجم، Retry، پاک‌سازی) |
| `app/Jobs/SendBackupToTelegramJob.php` | ارسال غیرهم‌زمان فایل بکاپ به یک Chat ID |
| `app/Models/BackupTelegramDelivery.php` | وضعیت مستقل هر ارسال فایل (وضعیت، تلاش، خطا، message_id) |
| `database/migrations/2026_12_09_000001_create_backup_telegram_deliveries_table.php` | جدول Tracking ارسال فایل + ستون‌های تنظیمات بکاپ |
| `app/Console/Commands/PruneBackupTelegramStaging.php` | پاک‌سازی فایل‌های موقت ارسال بکاپ |

## ۳. راه‌اندازی روی سرور

### ۳.۱. نصب اسکیمای جدید

```bash
php artisan migrate --force
php artisan optimize:clear
```

مهاجرت فقط جدول اضافه می‌کند و هیچ جدول یا ستون موجودی را تغییر نمی‌دهد. `down()` فقط چهار جدول جدید را حذف می‌کند.

### ۳.۲. متغیرهای محیطی (اختیاری)

توکن را می‌توان مستقیماً در پنل مدیریت ثبت کرد (توصیه‌شده). در غیر این صورت از توکن محیطی استفاده می‌شود:

```dotenv
# ربات اختصاصی اعلان‌ها (پیشنهادی)
TELEGRAM_NOTIFICATION_BOT_TOKEN=

# اگر خالی باشد از TELEGRAM_TOKEN استفاده می‌شود
# آدرس Bot API؛ در صورت خالی بودن از TELEGRAM_API_URL و سپس پروکسی پیش‌فرض پروژه استفاده می‌شود
# TELEGRAM_API_URL=https://api.telegram.org

TELEGRAM_NOTIFICATION_QUEUE=default
TELEGRAM_NOTIFICATION_TIMEOUT=10
TELEGRAM_NOTIFICATION_CONNECT_TIMEOUT=5
TELEGRAM_NOTIFICATIONS_ENABLED=true
```

> **لینک ورود پنل از داخل ربات:** اگر `APP_URL` روی `http://localhost` باشد، لینک یک‌کلیکی ربات به localhost اشاره می‌کند و روی موبایل باز نمی‌شود. دامنه عمومی را جداگانه تنظیم کنید:
>
> ```dotenv
> TELEGRAM_PANEL_URL=https://arta20.top
> ```
>
> این مقدار در `config/telegram.php` خوانده می‌شود و روی لینک‌های `/telegram/panel-login/{token}` اعمال می‌گردد.

اگر توکن در پنل ذخیره شود، بر مقدار محیطی اولویت دارد. توکن پنل با `APP_KEY` رمزنگاری می‌شود؛ بنابراین تغییر یا گم شدن `APP_KEY` باعث غیرقابل‌خواندن شدن توکن ذخیره‌شده می‌شود (در این حالت توکن محیطی یا ثبت مجدد توکن استفاده کنید).

### ۳.۳. Queue Worker

پیش‌فرض پروژه `QUEUE_CONNECTION=database` است و اعلان‌ها روی صف `default` قرار می‌گیرند تا همان Worker فعلی آن‌ها را بردارد. حداقل یک Worker دائمی لازم است:

```bash
php artisan queue:work --queue=default --tries=5 --timeout=60
```

نمونه Supervisor:

```ini
[program:cmorgh-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /path/to/cmorgh-app/artisan queue:work --queue=default --sleep=2 --tries=5 --timeout=60
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/cmorgh-queue.log
stopwaitsecs=3600
```

اگر Worker اختصاصی با صف دیگری دارید، `TELEGRAM_NOTIFICATION_QUEUE` را برابر نام همان صف قرار دهید و Worker را با `--queue=<name>` اجرا کنید. بدون Worker، ردیف‌ها در وضعیت «در انتظار ارسال» می‌مانند.

### ۳.۴. باز کردن تنظیمات

با یکی از نقش‌های `admin` یا `manager` وارد پنل شوید و به مسیر زیر بروید:

`/admin/notification-settings`

در منوی دسکتاپ: «سیستم و زیرساخت ← تنظیمات اعلان‌ها» و در منوی موبایل: «بیشتر ← زیرساخت و سیستم ← تنظیمات اعلان‌ها».

## ۴. ساخت ربات و توکن

1. در تلگرام به `@BotFather` پیام دهید.
2. دستور `/newbot` را بزنید و نام و Username ربات را انتخاب کنید.
3. توکن دریافتی (شبیه `123456789:AA...`) را در تب «اتصال ربات» پنل وارد و ذخیره کنید.
4. دکمه «تست اتصال» را بزنید. نام ربات و زمان آخرین تست در همان صفحه نمایش داده می‌شود.
5. با دکمه «ارسال پیام تست» اتصال واقعی را بررسی کنید.

برای دریافت اعلان در گروه/کانال، ربات را عضو کنید و در صورت نیاز ادمین کنید. برای ارسال به کاربر شخصی، کاربر ابتدا باید به ربات `/start` بدهد؛ در غیر این صورت خطای `chat not found` یا `Forbidden` ثبت می‌شود.

## ۵. افزودن Chat ID

در تب «گیرندگان»:

1. نام/عنوان (مثلاً «مدیر فنی») را وارد کنید.
2. Chat ID را وارد کنید.
3. دکمه «افزودن گیرنده» را بزنید.

فرمت‌های مجاز:
* عددی: `123456789`
* گروه/کانال: `-1001234567890`
* نام کاربری کانال عمومی: `@my_channel`

### پیدا کردن Chat ID

* به ربات `/start` بدهید و از یک ابزار معتبر (مثل `@userinfobot`) شناسه عددی خود را بگیرید.
* برای گروه: ربات را عضو کنید، یک پیام بفرستید و از `getUpdates` استفاده کنید. توکن را در URL مرورگر یا Log قرار ندهید.
* در کانال: ربات را ادمین کنید و شناسه منفی کانال را ثبت کنید.

Chat IDها فقط در پنل مدیریتی (Middleware `is_admin`) نمایش داده می‌شوند و در هیچ پاسخ عمومی یا API عمومی قرار نمی‌گیرند.

## ۶. رویدادهای متصل

| کلید | رویداد | پیش‌فرض |
| --- | --- | --- |
| `ticket.created` | ثبت تیکت جدید (اولویت بالا با علامت هشدار) | فعال |
| `ticket.replied` | پاسخ جدید مشتری/نماینده روی تیکت | فعال |
| `ticket.status_changed` | تغییر وضعیت تیکت | غیرفعال (کم‌سر‌و‌صدا) |
| `ticket.closed` | بسته شدن تیکت | فعال |
| `order.created` | ثبت سفارش جدید فروشگاه | فعال |
| `order.paid` | پرداخت موفق سفارش (کیف پول/بانک/فیش) | فعال |
| `order.payment_failed` | رد پرداخت یا فیش سفارش | فعال |
| `order.cancelled` | لغو سفارش | فعال |
| `order.status_changed` | سایر تغییرهای وضعیت سفارش | غیرفعال |
| `order.requires_review` | خطای صدور خودکار یا نیاز به بررسی دستی | فعال |
| `payment.topup_succeeded` | شارژ موفق کیف پول (غیر از پرداخت مستقیم سفارش) | فعال |
| `payment.topup_failed` | رد درخواست شارژ کیف پول | فعال |
| `payment.needs_review` | تراکنش بانکی مبهم یا دارای خطا | فعال |
| `user.registered` | ثبت‌نام مشتری/نماینده جدید | فعال |
| `user.blocked` | غیرفعال شدن حساب کاربر | فعال |
| `user.role_changed` | تغییر نقش دسترسی کاربر | فعال |
| `system.backup_failed` | خطای پشتیبان‌گیری خودکار | فعال |
| `system.backup_file` | ارسال فایل کامل بکاپ به‌صورت سند تلگرام (کانال مستقل) | غیرفعال |

هر رویداد در پنل:
* فعال/غیرفعال مستقل
* قالب پیام اختصاصی (`{{ placeholder }}`)
* Parse Mode: `HTML` (پیشنهادی)، `Markdown`، `MarkdownV2` یا متن ساده
* گیرندگان اختصاصی؛ در صورت خالی بودن، به همه گیرندگان فعال ارسال می‌شود

> **ارسال فایل بکاپ:** رویداد `system.backup_file` یک کانال جداگانه و اختیاری است که فایل واقعی بکاپ را
> بعد از آپلود (یا حتی در صورت شکست آپلود) به‌صورت سند ارسال می‌کند. کلیدهای محلی `server`، `type`،
> `filename`، `size`، `created`، `upload_status`، `upload_error`، `remote_path`، `telegram_status`،
> `url` و `time` در قالب این رویداد قابل استفاده‌اند و طول Caption به ۱۰۲۴ نویسه محدود می‌شود.
> جزئیات کامل در [BACKUP_TELEGRAM_DELIVERY.md](BACKUP_TELEGRAM_DELIVERY.md).

**چرا هر تراکنش مالی اعلان ندارد؟** جدول `financial` در جریان عادی فروش بسیار پرتردد است. اعلان «هر تراکنش جدید» باعث نویز مدیریتی می‌شود؛ بنابراین رخدادهای معنادار (پرداخت موفق سفارش، شارژ کیف پول، تراکنش بانکی نیازمند بررسی) پوشش داده شده‌اند. برای افزودن اعلان هر تراکنش، می‌توانید یک رویداد جدید با `defaultEnabled() === false` تعریف کنید تا در صورت نیاز از پنل فعال شود.

مقادیر متغیرها قبل از قرار گرفتن در قالب، بر اساس Parse Mode امن‌سازی می‌شوند؛ بنابراین نام کاربر یا موضوع تیکت نمی‌تواند ساختار HTML/Markdown پیام را خراب کند. طول نهایی پیام به ۴۰۰۰ نویسه محدود می‌شود (سقف تلگرام ۴۰۹۶ است).

## ۷. Queue، Retry و Idempotency

* هر ارسال یک ردیف در `telegram_notification_logs` دارد: `pending`، `sent`، `failed` یا `skipped`.
* کلید یکتا: `(event, dedupe_key, chat_id)`. اگر یک Listener دو بار اجرا شود یا Event تکرار شود، ردیف دوم ساخته نمی‌شود.
* Job با `tries=4` و Backoff `30, 120, 600` ثانیه اجرا می‌شود.
* در پاسخ `429` مقدار `retry_after` تلگرام رعایت می‌شود (حداکثر ۹۰۰ ثانیه).
* در تلاش آخر، متد `failed()` ردیف را `failed` می‌کند و متن خطا را ذخیره می‌کند.
* دکمه «تلاش مجدد» در تب «گزارش ارسال» ردیف را به `pending` برمی‌گرداند و Job جدید می‌سازد.
* خطاها قبل از ذخیره، توکن را با `***` جایگزین می‌کنند تا در DB/Log نشت نکند.

### دستورهای عیب‌یابی Queue

```bash
php artisan queue:failed
php artisan queue:retry all
php artisan queue:flush
```

## ۸. امنیت

* توکن در جدول `telegram_bot_settings` با `APP_KEY` رمزنگاری می‌شود؛ ستون از Serialization پنهان است.
* در HTML/پاسخ Livewire فقط ماسک توکن (چهار نویسه آخر) نمایش داده می‌شود. توکن کامل هرگز در Frontend یا پاسخ API قرار نمی‌گیرد.
* توکن در Logها، پیام خطا و رکوردهای `telegram_notification_logs` ثبت نمی‌شود؛ لایه HTTP نیز توکن را از Exception پاک می‌کند.
* صفحه فقط برای `admin`/`manager` و با Middleware موجود `is_admin` در دسترس است.
* توکن فایل `.env` را Commit نکنید. در سرور مجوز فایل را محدود کنید (`chmod 600 .env`).
* از ارسال رمز عبور، توکن، کانفیگ خصوصی کاربران و اطلاعات حساس در قالب‌ها خودداری کنید. قالب‌های پیش‌فرض فقط نام، شناسه، مبلغ، وضعیت و زمان را می‌فرستند.
* اگر توکن لو رفت، در `@BotFather` دستور `/revoke` را بزنید و توکن جدید را در پنل ثبت کنید.

## ۹. تست

```bash
php artisan test tests/Feature/TelegramNotificationServiceTest.php
php artisan test tests/Feature/TelegramNotificationEventsTest.php
php artisan test tests/Feature/TelegramSettingsPageTest.php

# تست واقعی اتصال
php artisan telegram:test

# ارسال به یک Chat ID مشخص
php artisan telegram:test --chat=123456789

# ارسال به همه گیرندگان فعال
php artisan telegram:test --send

# حذف گزارش‌های قدیمی (پیش‌فرض ۹۰ روز)
php artisan telegram:prune-logs --days=90
```

تست‌های خودکار شامل: ارسال به چند گیرنده، غیرفعال بودن رویداد، Idempotency، رندر/امن‌سازی قالب، رمزنگاری و عدم نشت توکن، Retry، خطای Telegram و ادامه یافتن ثبت سفارش، محدودیت دسترسی و رفتار صفحه تنظیمات است.

## ۱۰. عیب‌یابی سریع

| نشانه | بررسی |
| --- | --- |
| «توکن ربات تنظیم نشده است» | توکن را در پنل ذخیره کنید یا `TELEGRAM_NOTIFICATION_BOT_TOKEN` / `TELEGRAM_TOKEN` را تنظیم کنید. |
| `Unauthorized` / `Not Found` | توکن اشتباه یا ربات حذف شده است؛ توکن جدید بگیرید. |
| `chat not found` | کاربر باید `/start` داده باشد؛ برای گروه ربات باید عضو باشد. |
| `Forbidden: bot is not a member` | ربات را به کانال/گروه اضافه و ادمین کنید. |
| ردیف‌ها `pending` می‌مانند | Queue Worker اجرا نیست یا روی صف اشتباه گوش می‌دهد. |
| خطای `429` | محدودیت ارسال تلگرام؛ Job خودکار با `retry_after` تلاش می‌کند. |
| «اعلان‌ها غیرفعال هستند» | کلید اصلی در تب اتصال و تنظیم همان رویداد را بررسی کنید. |
| بعد از تغییر `APP_KEY` توکن خوانده نمی‌شود | توکن را دوباره در پنل ثبت کنید یا از توکن محیطی استفاده کنید. |

## ۱۱. افزودن رویداد جدید

1. یک Case جدید به `TelegramNotificationEvent` (برچسب، دسته، قالب و Placeholderها) اضافه کنید.
2. یک Event کلاسیک در `app/Events` و Listener مربوطه بسازید (یا به Listener دامنه اضافه کنید).
3. در `AppServiceProvider` آن را با `Event::listen(...)` ثبت کنید.
4. اگر رویداد از تغییر مدل می‌آید، در Observer با `wasChanged()` و `getOriginal()` آن را Dispatch کنید.
5. `php artisan test` و در صورت نیاز `php artisan migrate` را اجرا کنید. تنظیمات رویداد جدید به‌صورت Lazy با قالب پیش‌فرض ساخته می‌شود.

## ۱۲. بازگشت تغییرات

مهاجرت جدید فقط جدول‌های اعلان را می‌سازد. در صورت نیاز به حذف (فقط با تأیید و پس از تهیه Backup):

```bash
php artisan migrate:rollback --step=1
```

این کار `telegram_notification_logs`، `telegram_notification_settings`، `telegram_recipients` و `telegram_bot_settings` را حذف می‌کند. تنظیمات و تاریخچه ارسال از بین می‌رود.