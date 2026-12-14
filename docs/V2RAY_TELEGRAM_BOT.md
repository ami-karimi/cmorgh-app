# مدیریت و فروش سرویس‌های V2Ray در Telegram Bot

این سند پیاده‌سازی مدیریت سرویس V2Ray در ربات تلگرام را برای چهار نقش Admin/Manager، Agent، Sub-Agent و Customer در سورس اصلی پروژه توضیح می‌دهد. همه عملیات از بک‌اند و ماژول موجود V2Ray (3x-ui) استفاده می‌کنند و منطق تجاری در ربات تکرار نشده است.

## ۱. معماری و یکپارچگی با ماژول V2Ray موجود

- **ماژول اصلی:** App\Modules\V2ray (کلاس‌های Provisioner، PlanCatalog، SubscriptionService، XuiPanelClient، مدل‌های XuiServer/XuiInbound/XuiClient/XuiSubscription و دستورهای sync/poll/alerts/cleanup) مرجع واقعی ساخت/حذف/تمدید/فعال‌سازی و خواندن مصرف است. ربات هیچ کانفیگ یا UUID موازی نمی‌سازد.
- **لایه واسط ربات:** App\Services\V2Ray\V2RayService فقط وضعیت/کانفیگ (لینک اشتراک)، وضعیت نود، محدودیت دسترسی و ابزارهای نمایش را از روی همین ماژول می‌خواند. کانفیگ کاربر همان لینک اشتراک XuiSubscription است و لینک‌های مستقیم در صورت درخواست از SubscriptionService::links گرفته می‌شوند.
- **ایجاد سرویس:** AccountProvisioningService::prepareAccountData/createFullAccount مثل قبل کاربر و اکانت را می‌سازد و پرداخت را از processCascadePayment می‌گیرد؛ سپس Provisioner::provision کلاینت را روی Inbound انتخاب‌شده (از PlanCatalog) می‌سازد و اشتراک را صادر می‌کند. یک پارامتر اختیاری v2rayInboundId به createFullAccount اضافه شد تا ربات بتواند سرور/Inbound انتخاب‌شده در پنل را به Provisioner بدهد (بدون تغییر رفتار فراخوانی‌های قبلی).
- **تمدید/افزایش حجم/تاریخ انقضا:** RenewalService و VpnManagerService::rechargeV2Ray مثل قبل applyPlan/resetUsage/ toggle را روی پنل اجرا می‌کنند. V2RayManagementService و V2RayAddonService پس از تغییر حجم/انقضا/وضعیت، از همان Provisioner::applyPlan استفاده می‌کنند تا پنل 3x-ui بلافاصله هم‌گام شود؛ در صورت خطای پنل تراکنش دیتابیس Rollback می‌شود.
- **تغییر سرور:** متد جدید Provisioner::migrate اضافه شد: کلاینت جدید روی Inbound مقصدِ مجاز پلن ساخته می‌شود، سپس کلاینت قبلی حذف می‌شود و در صورت شکست حذف، کلاینت جدید حذف و عملیات لغو می‌شود. لینک اشتراک کاربر تغییر نمی‌کند.
- **مالکیت و دسترسی:** AccountAccessService (از جمله applyVisibleToReseller و مالکیت بر اساس مشتری متصل) و V2RayAccountService (Query محدودشده + فیلتر/صفحه‌بندی سمت سرور) مبنای دسترسی هستند.
- **اعلان‌ها/لاگ:** V2RayAudit در audit_logs و users_activity؛ V2RayNotifier در NotificationService و TelegramNotificationService (رویدادهای جدید V2Ray با تنظیمات/قالب/گیرندگان موجود).

## ۲. تغییرات دیتابیس و تنظیمات

- **Migration افزایشی:** database/migrations/2026_12_14_000001_add_v2ray_enabled_to_users_table.php
  - ستون users.v2ray_enabled (boolean، پیش‌فرض 1) برای فعال/غیرفعال کردن فروش و تمدید V2Ray در سطح هر نماینده؛ مقدار NULL/خالی به معنی فعال است. با hasColumn محافظت شده و غیرمخرب است.
  - پرچم نماینده به زیرنماینده‌ها و مشتریان زیرمجموعه او ارث می‌رسد و در سرویس‌های ایجاد/تمدید/ترافیک اضافه اعمال می‌شود.
- **بدون جدول جدید V2Ray و بدون تغییر ساختار accounts/xui_***.
- تنظیم V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB در settings (تنظیمات سایت پنل مدیریت) یا env؛ کلیدهای جدید در config/v2ray.php: extra_traffic_price_per_gb، near_expiry_days، low_volume_ratio، bot_per_page.
- وابستگی جدید composer: endroid/qr-code ^5.1 برای تولید PNG QR در ربات.
- .env.example به‌روزرسانی شد (V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB و کلیدهای اختیاری).

## ۳. سرویس‌ها و APIهای جدید/تغییرکرده

### سرویس‌های جدید (App\Services\V2Ray)

| کلاس | مسئولیت | متدهای کلیدی |
|---|---|---|
| V2RayService | واسط خواندن وضعیت/نود/کانفیگ از ماژول V2ray | saleableServers(), allServers(), serversForPlan(), serversForAccount(), inboundForServer(), findServerForPlan(), connection(), directLinks(), qrPng(), status(), v2rayAccessEnabled(), v2rayResellerChainEnabled(), extraTrafficPricePerGb() |
| V2RayCreationService | ایجاد سرویس برای همه نقش‌ها با اعتبارسنجی سمت سرور | availablePlans(), quotePrice(), canCreate(), create(), archiveCustomer(), canSelectCustomer() |
| V2RayAccountService | Query/جستجو/فیلتر/صفحه‌بندی/گزارش/تاریخچه | visibleQuery(), findVisible(), canManage(), paginate(), count(), stats(), statsForReseller(), priceMargins(), history() |
| V2RayManagementService | عملیات مدیریتی همگام با پنل | renew(), adjustVolume(), setExpiry(), addDays(), changeNode(), setStatus(), deleteAccount(), renameLabel() |
| V2RayAddonService | خرید ترافیک اضافه با کسر اتمیک و همگام‌سازی پنل | quote(), purchase(), validateGb(), costForAgent(), debtsFor() |
| V2RayIdempotency | جلوگیری از تکرار عملیات حساس | run() با Cache Lock |
| V2RayAudit | ثبت در audit_logs و users_activity | record() |
| V2RayNotifier | اعلان create/renew/addon/error/expiry/quota | serviceCreated(), serviceRenewed(), trafficAdded(), provisionFailed(), serviceExpiring(), quotaExhausted() |

### تغییرات در فایل‌های موجود

- app/Services/AccountProvisioningService.php: پارامتر اختیاری v2rayInboundId در createFullAccount؛ اعتبارسنجی Inbound مجاز پلن و پاس دادن آن به Provisioner::provision؛ مقدار پیش‌فرض wg_server_id به 0 (رفع خطای NOT NULL برای پروتکل‌های غیر WireGuard).
- app/Modules/V2ray/Services/Provisioner.php: متد migrate(Accounts, XuiInbound) برای تغییر سرور با جبران خطا.
- app/Services/ActivityLogger.php: پارامتر اختیاری $by برای ثبت عامل عملیات (Backward Compatible).
- app/Telegram/Services/BotMenuService.php: دکمه‌های «🟣 مدیریت V2Ray» (ادمین) و «🟣 سرویس‌های V2Ray» (نماینده/زیرنماینده/مشتری).
- app/Support/TelegramNotificationEvent.php: رویدادهای v2ray.service_created, v2ray.service_renewed, v2ray.traffic_added, v2ray.provision_failed, v2ray.service_expiring, v2ray.quota_exhausted (دسته «سرویس‌های V2Ray»).
- app/Livewire/Admin/SiteSettings.php و resources/views/livewire/admin/site-settings.blade.php: فیلد قیمت هر گیگابایت ترافیک اضافه V2Ray.
- routes/telegram.php: مسیرهای دکمه متنی و Callback پیشوند v2r:{payload}.
- routes/console.php: زمان‌بندی روزانه v2ray:notify-alerts (علاوه بر زمان‌بندی‌های موجود vpn:xui-*).
- config/v2ray.php، .env.example، composer.json/composer.lock.

### دستور زمان‌بندی‌شده

- php artisan v2ray:notify-alerts: هشدار انقضای نزدیک، اتمام حجم و کمبود حجم (کمتر از ۱۰٪) با جلوگیری از ارسال تکراری روزانه؛ اعلان درون‌پنلی کاربر/نماینده + رویداد تلگرام ادمین + پیام مستقیم تلگرام برای کاربر متصل (در صورت فعال بودن توکن/تنظیمات موجود). سرویس‌های فعال‌شده روی پنل با mapping active بررسی می‌شوند.

## ۴. منوها و Callbackهای ربات

- ورودی: دکمه متنی منوی اصلی → V2RayHandler::open()؛ همه Callbackها با پیشوند v2r:{payload} → V2RayHandler::handleCallback().
- همه Callbackها ابتدا BotAuth::requireUser() و نقش را بررسی و سپس مالکیت/دسترسی را در بک‌اند اعتبارسنجی می‌کنند.

### منوی Admin
- ➕ ایجاد سرویس (v2r:create)
- 📋 لیست سرویس‌ها / ⏳ منقضی‌شده‌ها / 🔴 غیرفعال‌ها
- 🔍 جستجو (مکالمه متنی)
- 🖥 مدیریت نودها (نمایش سرورهای 3x-ui، وضعیت، قابل فروش بودن، تعداد کلاینت + فیلتر)
- 📈 گزارش فروش نمایندگان / 📊 گزارش مصرف
- 👥 فیلتر مشتری / 🧑‍💼 فیلتر نماینده (گزارش نماینده، اختلاف قیمت خرید/فروش، فعال/غیرفعال‌سازی فروش V2Ray)

### منوی نماینده / زیرنماینده
- ➕ ایجاد سرویس
- 📋 سرویس‌های من و مشتریان (صفحه‌بندی، فیلتر وضعیت/نود/مشتری)
- 🔍 جستجو
- 🖥 فیلتر نود / 👥 مشتریان من
- 📊 گزارش فروش (تعداد سرویس‌ها، فعال/منقضی، تمدیدها، مصرف، موجودی، کسر از کیف پول، اختلاف قیمت خرید و فروش هر پلن)
- ⏳ نزدیک انقضا / 📉 اتمام حجم
- 💰 اعتبار و تراکنش‌ها

### منوی کاربر
- 📦 سرویس‌های V2Ray من
- 🛍 خرید سرویس V2Ray جدید (در صورت فعال بودن CREATE_V2_ACCOUNT و دسترسی زنجیره نماینده)
- 🔍 جستجو / 📜 تاریخچه خریدها و تمدیدها
- 💰 کیف پول و تراکنش‌ها

### کارت سرویس
- نمایش: شناسه، نام کاربری، پلن، مالک/نماینده، سرور و موقعیت، پروتکل، وضعیت (فعال/غیرفعال/منقضی/اتمام حجم/نزدیک انقضا/در انتظار/خطای همگام‌سازی)، حجم کل/مصرف/باقی‌مانده/درصد، تاریخ انقضا.
- 🔗 دریافت کانفیگ (لینک اشتراک + صفحه وضعیت)، 📡 لینک‌های مستقیم از سرور، 📱 QR Code، 📜 تاریخچه.
- 🔄 تمدید (انتخاب پلن + پیش‌فاکتور و تأیید نهایی)، ➕ افزایش حجم (خرید ترافیک اضافه یا مدیریت دستی ادمین).
- 📤 ارسال کانفیگ به مشتری متصل به تلگرام (فقط ادمین/نماینده).
- ادمین: ⚙️ مدیریت دستی حجم، 📅 تغییر تاریخ انقضا (روزهای آماده/تاریخ شمسی دلخواه)، 🖥 تغییر سرور، ✏️ تغییر عنوان، فعال/غیرفعال‌سازی، 🗑 حذف/ابطال.
- نماینده: فعال/غیرفعال‌سازی و تغییر عنوان سرویس‌های محدوده خود؛ مشتری: فقط دریافت کانفیگ/QR/تمدید/خرید ترافیک/تاریخچه.
- همه تغییرات مهم (حذف، غیرفعال‌سازی، حجم/انقضا/سرور/عنوان، دسترسی نماینده، تمدید و خرید ترافیک) صفحه تأیید نهایی دارند.

## ۵. قواعد مالی

- **ایجاد توسط مشتری:** کسر از کیف پول مشتری + زنجیره نمایندگان با processCascadePayment؛ قیمت مشتری از Group::getSellingPriceFor(نماینده فروشنده) و قیمت عمده از Group::getFinalPriceFor().
- **ایجاد توسط نماینده/زیرنماینده:** کسر از زنجیره نمایندگان مشتری (مشتری کسر نمی‌شود) با discount_percent و sub_agent_markup.
- **ایجاد توسط ادمین:** صدور مدیریتی بدون کسر از کیف پول + ثبت Audit.
- **تمدید:** RenewalService با request_token یکتا (Idempotent)؛ مشتری = کیف پول مشتری + زنجیره، نماینده = کیف پول نماینده/زنجیره، ادمین = بدون کسر؛ همگام‌سازی پنل از طریق Provisioner::applyPlan/resetUsage.
- **ترافیک اضافه:** قیمت هر گیگابایت از settings.V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB (یا config)؛ مشتری قیمت پایه و زنجیره نمایندگان سهم عمده را با قوانین تخفیف/مارکاپ می‌پردازند. کسرها اتمیک با قفل حساب و Financial::lockedBalance؛ حجم جدید با applyPlan روی پنل همگام می‌شود و در خطای پنل کل تراکنش Rollback می‌شود.
- عملیات تکراری: ایجاد/تمدید/ترافیک اضافه با Cache Lock + Idempotency Token (برای تمدید renewal_operations.request_token)؛ عملیات مدیریتی با توکن یک‌بارمصرف Cache::pull.

## ۶. امنیت

- تمام Callbackها/مکالمات از BotAuth::requireUser() و نقش مجاز عبور می‌کنند.
- هر عملیات روی سرویس با V2RayAccountService::findVisible()/canManage() (هم‌راستا با AccountAccessService و applyVisibleToReseller) بررسی می‌شود.
- اطلاعات نودها (XuiServer) فقط برای ادمین/نماینده و بدون credentialها/آدرس پنل؛ لینک کانفیگ از طریق XuiSubscription معتبر همان اکانت ساخته می‌شود.
- Audit در audit_logs/users_activity و تاریخچه از users_activity/renewal_operations.

## ۷. فایل‌های جدید/تغییرکرده در سورس اصلی

جدید:
- app/Services/V2Ray/V2RayService.php
- app/Services/V2Ray/V2RayAccountService.php
- app/Services/V2Ray/V2RayCreationService.php
- app/Services/V2Ray/V2RayManagementService.php
- app/Services/V2Ray/V2RayAddonService.php
- app/Services/V2Ray/V2RayIdempotency.php
- app/Services/V2Ray/V2RayAudit.php
- app/Services/V2Ray/V2RayNotifier.php
- app/Telegram/Handlers/V2RayHandler.php
- app/Telegram/Conversations/V2RayCreateConversation.php
- app/Telegram/Conversations/V2RaySearchConversation.php
- app/Telegram/Conversations/V2RayTextInputConversation.php
- app/Telegram/Services/V2RayKeyboard.php
- app/Console/Commands/NotifyV2RayAlertsCommand.php
- database/migrations/2026_12_14_000001_add_v2ray_enabled_to_users_table.php
- tests/Support/V2RayBotFixtures.php
- tests/Feature/V2ray/V2RayBotServiceTest.php
- tests/Feature/V2ray/V2RayTelegramBotTest.php
- docs/V2RAY_TELEGRAM_BOT.md

تغییرکرده:
- app/Services/AccountProvisioningService.php
- app/Modules/V2ray/Services/Provisioner.php
- app/Services/ActivityLogger.php
- app/Support/TelegramNotificationEvent.php
- app/Telegram/Services/BotMenuService.php
- app/Livewire/Admin/SiteSettings.php
- resources/views/livewire/admin/site-settings.blade.php
- routes/telegram.php
- routes/console.php
- config/v2ray.php
- .env.example
- composer.json / composer.lock

## ۸. تست‌ها (روی سورس اصلی)

- tests/Feature/V2ray/V2RayBotServiceTest.php و V2RayTelegramBotTest.php: **۳۲ تست (۲۶۲ Assertion) همگی PASS** روی سورس اصلی.
  - پوشش: Provisioning واقعی با Http fake روی Provisioner، لینک اشتراک، ایجاد ادمین/نماینده/زیرنماینده/مشتری، محدودیت شبکه و پرچم‌ها، Rollback کامل خطای پنل (حساب/کاربر/مالی)، خرید ترافیک و همگام‌سازی پنل، مدیریت حجم/انقضا/سرور/وضعیت/حذف، تمدید Idempotent، فیلتر/جستجو/صفحه‌بندی/Visibility، گزارش Margin، دستور هشدارها؛ در ربات: منوها، رد مهمان، عدم دسترسی مشتری به کانفیگ/اکشن‌های دیگران، ارسال لینک به مشتری، صفحه‌بندی/فیلتر، مکالمه جستجو، تأیید Toggle/Delete، تمدید و ترافیک اضافه از Callback، مکالمه ایجاد سرویس مشتری/ادمین، مکالمه تاریخ شمسی، فعال/غیرفعال‌سازی دسترسی نماینده، گزارش Margin.
- اجرای تست‌های موجود مرتبط (V2ray + Telegram + Renewal + AccountCreate) روی main: بخش زیادی PASS شد اما ۲۰ تست موجود (عمدتاً Livewire UI) به دلیل خطای مستقل محیطی/نسخه Livewire با پیام «SupportCompiledWireKeys::openLoop: array offset on null» و «No hint path for [__components]» شکست خوردند؛ این خطاها به فایل‌های این تسک مربوط نیستند و در UIهای V2ray/Renewal/AccountCreate نیز رخ می‌دهند (ناسازگاری Livewire/View در baseline). تست‌های V2ray provisioning/subscription/mobile/sync و TelegramAccess/TelegramConversations موجود PASS هستند.

## ۹. محدودیت‌ها و نکات استقرار

1. **سقف تعداد فروش نماینده:** بک‌اند فعلی چنین قابلیتی ندارد؛ محدودیت‌ها: CREATE_V2_ACCOUNT، agent_hidden_groups، users.v2ray_enabled (با ارث‌بری) و موجودی کیف پول.
2. **تغییر نوع سرویس به V2Ray (Migration بین پروتکل‌ها):** در RenewalService فعلی پشتیبانی نمی‌شود؛ تمدید همان V2Ray کامل است.
3. **عنوان/توضیحات:** عنوان از remark_v2ray استفاده می‌شود؛ توضیحات چندخطی مستقل ذخیره نمی‌شود.
4. **مدیریت کامل نودها/اینباندها:** CRUD سرور/Inbound/پلن در پنل وب V2ray باقی مانده؛ ربات نمایش/فیلتر/انتخاب سرور و تغییر سرور سرویس را پوشش می‌دهد.
5. **اعلان‌های پنل وب:** عملیات از ربات/سرویس‌های جدید رویداد V2Ray تولید می‌کنند؛ مسیرهای قدیمی پنل وب همچنان اعلان‌های قبلی خود را دارند (Provisioner/ApplyPlan همگام است).
6. **استقرار:** composer install (برای endroid/qr-code) و اجرای migration جدید لازم است. اجرای vpn:xui-sync/poll برای به‌روزرسانی مصرف و آمار روی پنل باید فعال بماند.
