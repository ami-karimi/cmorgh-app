# بازطراحی ناوبری پنل مدیریت آرتا

## خلاصه

ناوبری پنل مدیریت از یک لیست دستی در Blade به یک **رجیستری مشترک** منتقل شد. اکنون Sidebar دسکتاپ و ناوبری موبایل از یک منبع داده واحد (`App\Navigation\AdminNavigation`) تغذیه می‌شوند و همان قواعد دسترسی را رعایت می‌کنند. تمام ۵۷ Route مدیریتی بررسی شده‌اند: ۴۹ صفحه در منو و ۸ صفحه به‌صورت عمدی از صفحه والد باز می‌شوند؛ هیچ صفحه‌ای بدون مسیر دسترسی نمانده است.

## وضعیت پیش از بازطراحی

- منوی دسکتاپ ۴۸ صفحه را پوشش می‌داد اما ساختار آن بر اساس ترتیب افزوده‌شدن صفحات بود: V2Ray و RADIUS هر کدام یک بلوک بزرگ، «تعرفه شارژ» کنار «بررسی سیستم» و «زیرساخت DNS»، و تنظیمات جدا از سایر ابزارهای سیستم.
- منوی موبایل به‌طور کامل **۲۴ Route** را جا انداخته بود: کل V2Ray (۸)، کل RADIUS (۱۴)، بررسی سیستم و تنظیمات اعلان‌ها.
- دو تعریف جداگانه برای منو وجود داشت (Sidebar و `MobileNavigation`)، بنابراین هر Route جدید باید در دو جا اضافه می‌شد.
- Sidebar نه جستجو داشت، نه Collapse، نه حفظ وضعیت، نه Tooltip و نه فیلتر Permission.
- Badgeها فقط از دو شمارنده می‌آمدند و Badge سفارش‌ها در Sidebar هیچ‌وقت پر نمی‌شد (متغیر از Layout ارسال نمی‌شد).
- کلیک روی «بیشتر» در موبایل یک Bottom Sheet جدا با ساختار و ترتیب متفاوت از دسکتاپ باز می‌کرد.

## معماری اطلاعات جدید

| گروه | آیتم‌ها | آیکون |
| --- | --- | --- |
| داشبورد (مستقیم) | داشبورد | home |
| کاربران | مشتریان، نمایندگان، نماینده جدید | users |
| سرویس‌ها و پلن‌ها | اکانت‌های سرویس، صدور اکانت، رخدادهای اکانت، گروه‌های سرویس، تعرفه‌های شارژ | layers |
| V2Ray | داشبورد، سرورهای 3x-ui، سرویس‌ها، پلن‌ها، اشتراک‌ها، عملیات گروهی، گزارش‌ها | zap |
| RADIUS | داشبورد، نشست‌ها، احراز هویت، حسابداری، NAS، ورود چندگانه، عملکرد، کش، Workerها، سلامت، سیاست‌ها، زیرساخت، پیکربندی، Audit | shield |
| زیرساخت | سرورها و NAS، وضعیت سرویس‌ها، بررسی سیستم، زیرساخت DNS | server |
| فروش و مالی | سفارش‌ها، تراکنش‌ها، تأیید پرداخت‌ها، روش‌های پرداخت، تخفیف و بونوس | wallet |
| پشتیبانی و محتوا | پشتیبانی، اطلاعیه‌ها، مرکز دانلود، راهنماهای اتصال | headset |
| سیستم و ابزار | مرکز مغایرت‌ها، پاکسازی، تنظیمات مغایرت‌ها، پشتیبان‌گیری، تنظیمات اعلان‌ها | sliders |
| تنظیمات (مستقیم) | تنظیمات | settings |

گروه‌های پرجمعیت (V2Ray و RADIUS) داخل زیرمنو به بخش‌های کوچک‌تر تقسیم شده‌اند: «مدیریت / پلن و اشتراک / عملیات و گزارش» برای V2Ray و «نظارت / عملکرد / پیکربندی» برای RADIUS. در هر لحظه فقط یک گروه باز است و گروه صفحه فعال خودکار باز می‌شود.

## پوشش Routeها

- **۴۹ صفحه در منو**: تمام Routeهای فهرست‌شده در جدول بالا.
- **۸ صفحه زمینه‌ای (Contextual)**: از صفحه والد باز می‌شوند و عمداً در منو تکرار نشده‌اند:

| صفحه | والد |
| --- | --- |
| admin.users.show | admin.users.index |
| admin.managers.edit | admin.managers.list |
| admin.accounts.show | admin.accounts.list |
| admin.accounts.renew | admin.accounts.list |
| admin.v2ray.inbounds | admin.v2ray.servers |
| admin.backups.download | admin.backups |
| admin.reconciliation.export | admin.reconciliation.index |
| admin.cleanup.export | admin.cleanup.index |

- **۰ Route بدون مسیر دسترسی**. این عدد با تست خودکار و دستور زیر قابل بازتولید است:

```bash
php artisan admin:navigation-audit --strict
```

## دسترسی و Permission

پروژه جدول Permission مستقل ندارد و دسترسی در سطح نقش و Gateهای موجود است. ناوبری از همان لایه واقعی استفاده می‌کند و Permission ساختگی اضافه نشده است:

- `admin.access`: Gate جدید و معادل دقیق `IsAdmin` (نقش `admin` یا `manager` و حساب فعال). Middleware ادمین هم اکنون از همین Gate استفاده می‌کند؛ بنابراین مخفی‌کردن منو هرگز جایگزین محافظت Route نیست.
- `v2ray.servers.manage`، `v2ray.inbounds.manage`، `v2ray.plans.manage`، `v2ray.accounts.view`، `v2ray.bulk.run`، `v2ray.reports.view`: همان Gateهایی که خود ماژول V2Ray در `mount()` بررسی می‌کند.
- `radius.view`: همان Gateی که `RadiusCenter::mount()` بررسی می‌کند.

هر آیتم می‌تواند `ability` مستقل داشته باشد. گروهی که هیچ آیتم مجاز ندارد اصلاً رندر نمی‌شود. کاربر غیرفعال یا نقش مشتری هیچ آیتمی نمی‌بیند و در صورت درخواست مستقیم Route، صفحه ۴۰۳ اختصاصی (`resources/views/errors/403.blade.php`) را می‌بیند.

## تجربه دسکتاپ

- Sidebar با عرض ۲۶۸ پیکسل و حالت جمع‌شده ۷۶ پیکسل؛ انتقال نرم و حفظ وضعیت در `localStorage`.
- لوگو و نام پنل، جستجوی منو، گروه‌های آکاردئونی، Badgeهای واقعی، Tooltip در حالت جمع‌شده و کارت مدیر در پایین.
- جستجوی فوری سمت کلاینت با نرمال‌سازی فارسی/عربی (ی/ك، نیم‌فاصله، اعداد فارسی) و نمایش مسیر Route. میانبر `⌘K` / `Ctrl+K`.
- باز شدن خودکار گروه صفحه فعال، اسکرول به هدر همان گروه تا Context از دست نرود، و فقط یک گروه باز در هر زمان.
- محتوای صفحه با متغیر CSS هم‌زمان با Sidebar جابه‌جا می‌شود (بدون مقدار hard-coded `lg:mr`).
- Badgeها از `MobileNavigationBadges` می‌آیند: تیکت‌های باز، سفارش‌های نیازمند بررسی، پرداخت‌های تأییدنشده، بکاپ‌های ناموفق و هشدارهای باز V2Ray. صفر نمایش داده نمی‌شود.

## تجربه موبایل

- Bottom Navigation فقط یک لایه دسترسی سریع است: داشبورد، تیکت‌ها، ایجاد اکانت، اکانت‌ها و «بیشتر».
- «بیشتر» دیگر یک منوی جداگانه نیست؛ همان Drawer/Sidebar دسکتاپ را باز می‌کند. بنابراین جستجو، گروه‌بندی، Permission و Routeها کاملاً یکسان‌اند.
- Drawer با Overlay، بستن با Escape، اسکرول داخلی، Safe Area و بدون باز شدن خودکار کیبورد.
- دو اکشن سریع «شارژ نماینده» (Bottom Sheet موجود) و «ایجاد اکانت» در بالای Drawer موبایل قرار دارد؛ این اکشن‌ها در دسکتاپ نمایش داده نمی‌شوند.
- صفحه فعال در Drawer مشخص می‌شود و گروه آن باز می‌ماند. Bottom Nav هنگام باز بودن Drawer پنهان می‌شود و فضای محتوا حفظ می‌شود.

## فایل‌های کلیدی

| فایل | نقش |
| --- | --- |
| `app/Navigation/AdminNavigation.php` | رجیستری واحد گروه‌ها، آیتم‌ها، Matchها، Gateها، ایندکس جستجو و Routeهای زمینه‌ای |
| `resources/views/layouts/partials/admin/sidebar.blade.php` | رندر مشترک Sidebar/Drawer |
| `resources/css/admin-sidebar.css` | طراحی RTL، حالت جمع‌شده، Drawer و Tooltip |
| `resources/js/admin-navigation.js` | Collapse، آکاردئون، جستجو، Tooltip و میانبر |
| `app/Mobile/MobileNavigation.php` | Bottom Nav کوتاه که «بیشتر» را به Drawer مشترک وصل می‌کند |
| `app/Mobile/MobileNavigationBadges.php` | شمارنده‌های واقعی Badge |
| `app/Http/Middleware/IsAdmin.php` | Route Guard مشترک با ناوبری |
| `app/Console/Commands/AdminNavigationAudit.php` | گزارش Routeهای بدون مسیر دسترسی |
| `tests/Feature/AdminNavigationTest.php` | تست پوشش Route، Gate، Active State، جستجو و موبایل |
| `tests/js/admin-navigation.test.mjs` | تست نرمال‌سازی جستجوی فارسی |

## افزودن صفحه جدید

1. Route را در `routes/web.php` بسازید.
2. آیتم را در `AdminNavigation::definition()` با `route`، `match`، `icon`، `keywords` و در صورت نیاز `ability` اضافه کنید.
3. اگر صفحه جزئیات/عملیات است، آن را در `contextualRouteNames()` ثبت کنید.
4. `php artisan admin:navigation-audit --strict` و `php artisan test --filter=AdminNavigationTest` را اجرا کنید.

## اعتبارسنجی انجام‌شده

- `php artisan admin:navigation-audit --strict` → ۴۹ منو، ۸ زمینه‌ای، ۰ بدون مسیر.
- `php artisan test --filter='AdminNavigationTest|AdminSidebarTest|MobileNavigationTest|RadiusAdminAccessTest|UiPresentationTest|DashboardRedesignTest'` → ۴۰ تست / ۶۰۳ assertion.
- `php artisan test tests/Feature/V2ray tests/Unit/V2ray` → ۶۳ تست / ۲۹۷ assertion.
- `node --test tests/js/*.test.mjs` → ۱۲ تست.
- `npm run build` و `php artisan view:cache` موفق.
- بررسی مرورگر واقعی در ۱۴۴۰px و ۳۹۰px: بدون خطای Console، بدون Overflow افقی، حفظ وضعیت Collapse، Tooltip، `Ctrl+K`، باز شدن خودکار گروه فعال، بستن Drawer با Escape و اسکرول به آیتم فعال.
- در اجرای کل Suite، ۴ تست از پیش نامرتبط (`BankPaymentsTest` و `PromotionsCheckoutTest`، مربوط به rollback مایگریشن‌ها/ترتیب احراز هویت API) شکست می‌خورند؛ این تست‌ها مستقل از Navigation هستند و پیش از این تغییرات نیز در همین محیط شکست می‌خوردند.

## تصاویر

| دسکتاپ باز | دسکتاپ جمع‌شده |
| --- | --- |
| ![دسکتاپ باز](screens/desktop-expanded.png) | ![دسکتاپ جمع‌شده](screens/desktop-collapsed.png) |

| گروه فعال | جستجوی منو |
| --- | --- |
| ![گروه RADIUS](screens/desktop-radius-active.png) | ![جستجو](screens/desktop-search.png) |

| Drawer موبایل | جستجوی موبایل |
| --- | --- |
| ![Drawer](screens/mobile-drawer.png) | ![جستجوی موبایل](screens/mobile-search.png) |

| Bottom Nav موبایل | گروه V2Ray |
| --- | --- |
| ![Bottom Nav](screens/mobile-bottom-nav.png) | ![V2Ray](screens/desktop-v2ray-active.png) |

| گروه سرویس‌ها | گروه RADIUS |
| --- | --- |
| ![سرویس‌ها](screens/desktop-services-active.png) | ![RADIUS](screens/desktop-radius-active.png) |