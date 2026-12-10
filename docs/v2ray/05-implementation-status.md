# وضعیت پیاده‌سازی ماژول V2Ray (فاز ۲ به بعد)

> به‌روزرسانی: 2026-12-10 — این سند وضعیت واقعی کد را در برابر سند معماری (04) نشان می‌دهد.

## انجام‌شده و تست‌شده

| بخش | وضعیت | مسیرها |
|---|---|---|
| دیتابیس (۱۲ جدول) | ✅ | `database/migrations/2026_12_10_000001_create_v2ray_tables.php`، `..._000002_create_v2ray_bulk_tables.php` |
| لایه Integration (توکن/نشست، CSRF، کوکی، envelope، retry، لاگ) | ✅ | `app/Modules/V2ray/Integration/*` |
| تشخیص نسخه/capability | ✅ | `XuiPanelClient::detectCapabilities` |
| همگام‌سازی Inbound | ✅ | `Services/InboundSync.php` |
| انتخاب سرور/Inbound بر اساس پلن | ✅ | `Services/PlanCatalog.php` |
| Provisioner (ایجاد/تمدید/تعلیق/ریست/حذف/refresh) | ✅ | `Services/Provisioner.php` |
| اتصال به چرخه ایجاد اکانت و VpnManagerService | ✅ | `AccountProvisioningService`، `VpnManagerService` |
| اکانت نهایی و نتیجه ایجاد (لینک + QR) | ✅ | `ManagesAccountCreation::buildResultAccount`، `result-modal` |
| سابسکریپشن عمومی + توکن/ابطال/چرخش | ✅ | `/v2ray/sub/{token}`، `SubscriptionService`، `XuiSubscription` |
| QR (سمت کلاینت، آفلاین) | ✅ | `resources/views/components/v2ray/qr.blade.php` + `public/js/qrcode.min.js` |
| پنل ادمین: داشبورد/سرور/Inbound/پلن/اکانت/اشتراک/گزارش/عملیات گروهی | ✅ | `app/Livewire/Admin/V2ray/*` |
| پنل نماینده: لیست سرویس‌های V2Ray + لینک/QR + تمدید | ✅ | `app/Livewire/Agent/V2ray/ServiceList.php` |
| پنل مشتری: لینک اشتراک + QR در کارت سرویس و صفحه عمومی | ✅ | `Customer/Dashboard`، `PublicAccountView` |
| اپ موبایل: اندپوینت اشتراک | ✅ | `POST /api/mobile/v2ray-subscription` |
| کرون: sync/poll/alerts | ✅ | `vpn:xui-sync` (۵د)، `vpn:xui-poll` (۲د)، `vpn:xui-alerts` (۱۵د) |
| عملیات گروهی (پیش‌نمایش/تأیید/Job/آدیت/Retry) | ✅ | `Services/BulkService.php`، `Jobs/RunXuiBulkOperation.php` |
| هشدارها (سرور/CPU/RAM/Disk/حجم/انقضا/همگام‌سازی) | ✅ | `ScanXuiAlerts.php` |
| فعال‌سازی «شروع از اولین اتصال» با lastOnline | ✅ | `SyncXuiUsage::activateFirstLoginIfNeeded` |
| سابسکریپشن با هدر استاندارد (حجم/انقضا) | ✅ | `SubscriptionService` + `docs/v2ray/06-subscription-contract.md` |
| صفحه وضعیت عمومی اشتراک | ✅ | `/v2ray/status/{token}` |
| تجمیع مصرف هنگام تغییر سرور | ✅ | `xui_clients.carried_up/down` |
| تست‌ها | ✅ ۶۰+ تست ماژول | `tests/Feature/V2ray`، `tests/Unit/V2ray` |
| پایداری تست‌ها | ✅ رفع آلودگی static cache الوکوئنت | `tests/TestCase.php` |
| کل سوئیت | ۳۶۹ پاس / ۴ خطای از قبل موجود (روی HEAD تمیز هم بازتولید شد) | — |

## باقی‌مانده (فاز بعد)

1. **آداپتور نسخه‌های 2.x** 3x-ui (endpointهای `inbounds/addClient`) برای سرورهای قدیمی؛ اکنون فقط API مدرن v3 پشتیبانی می‌شود و روی سرور v2 «نسخه قدیمی» تشخیص داده می‌شود ولی ساخت انجام نمی‌شود.
2. **مهاجرت بین پروتکل‌ها** (V2Ray ⇄ WireGuard/Radius) در `RenewalService` هنوز مسدود است.
3. **پاک‌سازی orphan** (`vpn:xui-cleanup`) برای کلاینت‌هایی که پس از timeout روی پنل مانده‌اند.
4. **صفحه تنظیمات اختصاصی V2Ray** (پیش‌فرض‌های ساخت، بازه‌های sync) به‌جای `config/v2ray.php`.
5. نمایش زمان‌بندی/صف در داشبورد و بج هشدارها در منو.

## نکات بهره‌برداری

- پیش از فروش: سرور → تست اتصال → دریافت Inbound → «قابل فروش» → پلن → تنظیمات فنی و انتخاب Inbound.
- بدون این تنظیمات، صدور اکانت V2Ray با خطای واضح متوقف می‌شود (نه اکانت خراب).
- اجرای صف لازم است: `php artisan queue:work` (عملیات گروهی) و کرون (`schedule:run`).
