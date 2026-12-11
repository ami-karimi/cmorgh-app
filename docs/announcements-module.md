# ماژول اطلاعیه‌ها، بنرهای تبلیغاتی و کمپین‌های هوشمند

> پروژه: `cmorgh-app` — پنل VPN همراه سیمرغ  
> تاریخ پیاده‌سازی: آذر ۱۴۰۵  
> معماری: Laravel 12 + Livewire 4 + Blade + Alpine + Tailwind 4

---

## ۱. خلاصه اجرایی

یک ماژول کامل و مستقل برای مدیریت اطلاعیه‌ها، بنرها، پاپ‌آپ‌ها و کمپین‌های تبلیغاتی ساخته شد که با زیرساخت موجود پنل یکپارچه است و سیستم موازی ایجاد نمی‌کند:

- همان جدول `announcements` توسعه داده شد (بدون حذف یا بازنویسی داده‌های قبلی).
- همان زنگ اعلان (`NotificationBell`) برای ورود به «مرکز اطلاعیه‌ها» استفاده شد.
- همان `HtmlSanitizer` پروژه برای محتوای غنی توسعه یافت.
- همان دیسک `public` و الگوی آپلود پروژه برای تصاویر استفاده شد.
- همان رجیستری ناوبری مدیر (`AdminNavigation`) و همان `Gate`های پنل استفاده شد.
- همان `AuditLog`، `JalaliDateTime`، `Setting` و سیستم Cache پروژه به کار گرفته شد.
- UI با کامپوننت‌های موجود (`commerce.css`، `x-ui.icon`، `x-ui.jalali-datetime`، Chart.js) ساخته شد؛ پروژه SPA/Vue نیست و پیاده‌سازی با Livewire انجام شده است.

---

## ۲. گزارش ساختار فعلی که بررسی شد

| بخش | وضعیت موجود | استفاده در ماژول |
|---|---|---|
| Backend | Laravel 12.62، PHP 8.2 | Service/Model/Livewire/Migration |
| Frontend | Blade + Livewire 4 + Alpine + Tailwind 4 | فرم‌ها، پاپ‌آپ، ویرایشگر |
| نقش‌ها | `manager`, `admin`, `agent`, `sub_agent`, `customer` | هدف‌گذاری چندنقشی |
| مهمان | فقط صفحه ورود/ثبت‌نام ترکیبی و صفحات عمومی؛ مسیر ثبت‌نام جداگانه وجود ندارد | نمایش نوار/پاپ‌آپ مهمان |
| Layoutها | `layouts.admin`, `agent`, `customer`, `public`, `site-shell` | تزریق نوار بالای هدر و Runtime |
| منو/هدر | `AdminNavigation`، سایدبار نماینده، هدر مشتری، زنگ اعلان | آیتم «اطلاعیه‌ها و تبلیغات» و «مرکز اطلاعیه‌ها» |
| مجوزها | Gate `admin.access`؛ میدل‌ور `is_admin` | Gateهای `announcements.manage` و `announcements.raw_html` |
| آپلود | `WithFileUploads` + دیسک `public` | آپلود تصویر با فشرده‌سازی WebP و Thumbnail |
| اعلان | `user_notifications` + `user_notification_reads` + Bell | ادغام اعلان‌ها با اطلاعیه‌ها، بدون منوی تکراری |
| تنظیمات/دیتابیس | MySQL `arta_new`، ۴۰۲۲ کاربر، `announcements` ساده | توسعه همان جدول و ساخت جداول کمکی |
| امنیت | `HtmlSanitizer`، `HtmlSanitizer::clean`، `AuditLog` | نسخه توسعه‌یافته با Allow-list استایل |

---

## ۳. معماری ماژول

```
config/announcements.php         تنظیمات نقش‌ها، صفحات، قالب‌ها، رنگ‌ها، تصاویر
        │
        ├── Models (Announcement, Category, Media, State, Event, DailyStat)
        │
        ├── Services
        │     ├── AnnouncementCache        کش فهرست فعال + نسخه‌بندی برای Invalidations
        │     ├── AnnouncementAudience     نقش/صفحه/هدف‌گذاری/سرویس فعال/کیف پول/تاریخ عضویت
        │     ├── AnnouncementDisplay      انتخاب نوار، پاپ‌آپ، کارت و آیتم‌های مرکز
        │     ├── AnnouncementStateStore   وضعیت بستن/خواندن کاربر و Cookie مهمان
        │     ├── AnnouncementPresenter    Payload امن و تم‌های رنگ
        │     ├── AnnouncementStats        ثبت رخداد، Dedupe، گزارش روزانه و CTR
        │     └── AnnouncementImageService فشرده‌سازی/کراپ/WebP/Thumbnail
        │
        ├── Livewire
        │     ├── Admin\AnnouncementsManager    داشبورد/فهرست/دسته‌ها/کتابخانه
        │     ├── Admin\AnnouncementEditor      فرم کامل + ویرایشگر + پیش‌نمایش زنده
        │     ├── Admin\AnnouncementStatsPage   آمار تفصیلی
        │     └── Shared\AnnouncementCenter      مرکز اطلاعیه‌های کاربر
        │
        ├── View Components
        │     ├── announcements.top-bar   نوار بالای هدر
        │     ├── announcements.popup     پاپ‌آپ
        │     └── announcements.runtime   پاپ‌آپ + CSRF/Cookie config
        │
        └── JS/CSS
              resources/js/announcements.js   ویرایشگر، Cropper، رخدادها، مهمان
              resources/css/announcements.css
```

---

## ۴. مایگریشن‌ها

| مایگریشن | کار |
|---|---|
| `2026_12_11_000001_create_announcement_categories_table.php` | ساخت `announcement_categories` و ۸ دسته پیش‌فرض |
| `2026_12_11_000002_extend_announcements_module.php` | افزودن ستون‌های جدید به `announcements` + ساخت `announcement_user_states`، `announcement_media`، `announcement_events`، `announcement_daily_stats` |
| `2026_12_11_000003_backfill_announcement_module.php` | Backfill بدون حذف داده: وضعیت، نقش‌ها، کانال‌ها، صفحات، تم و تنظیمات پیش‌فرض |
| `2026_12_11_000004_add_announcement_module_indexes.php` | ایندکس‌های گزارش‌گیری (`event,user_key` و `event,stat_date`) |

### جدول‌های اصلی

- `announcements`: توسعه همان جدول قبلی (title/content/target/is_active حفظ شده‌اند) + `status`, `priority`, `starts_at`, `ends_at`, `channels`, `audience_roles`, `placement_pages`, `targeting`, `theme`, `popup_settings`, `image_path`, `banner_path`, `link_url`, `button_text`, شمارنده‌ها و ...
- `announcement_categories`: نام، slug، رنگ، رنگ پس‌زمینه، آیکن، ترتیب، فعال.
- `announcement_user_states`: وضعیت هر کاربر برای هر اطلاعیه (`bar_dismissed_at`, `popup_dismissed_at`, `popup_view_count`, `read_at`, ...).
- `announcement_media`: کتابخانه تصاویر با مسیر WebP، Thumbnail، ابعاد، حجم و Alt.
- `announcement_events`: رخدادهای خام با `dedupe_key` یکتا.
- `announcement_daily_stats`: تجمیع روزانه به تفکیک رخداد و نقش برای داشبورد سریع.

---

## ۵. APIها و مسیرها

| متد | مسیر | نام | دسترسی | کار |
|---|---|---|---|---|
| GET | `/admin/announcements` | `admin.announcements` | Gate `announcements.manage` | داشبورد/فهرست/دسته‌ها/کتابخانه |
| GET | `/admin/announcements/create` | `admin.announcements.create` | همان Gate | ایجاد اطلاعیه |
| GET | `/admin/announcements/{announcement}/edit` | `admin.announcements.edit` | همان Gate | ویرایش |
| GET | `/admin/announcements/{announcement}/stats` | `admin.announcements.stats` | همان Gate | آمار تفصیلی |
| POST | `/admin/announcements/media` | `admin.announcements.media.store` | Gate + `is_admin` | آپلود تصویر ویرایشگر (JSON) |
| GET | `/announcements` | `announcements.center` | `auth` | مرکز اطلاعیه‌ها برای همه نقش‌ها |
| POST | `/announcements/{announcement}/event` | `announcements.event` | عمومی + `throttle:120,1` | ثبت Impression/Click/Read/Dismiss |

> فید نمایش، مستقیم در Layout رندر می‌شود؛ هیچ درخواست Polling یا API اضافه‌ای برای دریافت اطلاعیه‌ها وجود ندارد.

---

## ۶. منطق نمایش و عدم نمایش مجدد

### انتخاب کاندیدها

1. `AnnouncementCache::active()` فقط اطلاعیه‌های `published` و داخل بازه `starts_at/ends_at` را با کش ۶۰ ثانیه‌ای برمی‌گرداند.
2. `AnnouncementAudience` برای همان درخواست، نقش کاربر، محل نمایش (Route واقعی)، هدف‌گذاری و شرایط سرویس/کیف پول را بررسی می‌کند.
3. `AnnouncementDisplay` فقط **یک** نوار (بالاترین اولویت) و **یک** پاپ‌آپ انتخاب می‌کند؛ ترتیب: `priority DESC` سپس `published_at ASC`.
4. پاپ‌آپ‌های منقضی/غیرفعال/خارج از مخاطب هرگز کاندید نمی‌شوند.

### نوار بالای هدر

- برای کاربر واردشده: بستن نوار در `announcement_user_states.bar_dismissed_at` ذخیره می‌شود و در درخواست بعدی سرور آن را رندر نمی‌کند.
- برای مهمان: JS مقدار `bar` را در Cookie `ann_gs` و mirror در localStorage ذخیره می‌کند؛ سرور در بارگذاری بعدی با خواندن Cookie آن را حذف می‌کند و JS نیز برای جلوگیری از پرش، نوار را فوراً پنهان می‌کند.

### پاپ‌آپ

| حالت | رفتار |
|---|---|
| `once` | یک‌بار برای هر کاربر؛ پس از نمایش (popup_view) یا بستن، دیگر نمایش داده نمی‌شود |
| `repeat` | پس از `cooldown_hours` ساعت (مثلاً ۲۴ یا ۱۶۸) دوباره نمایش داده می‌شود |
| `every_login` | در هر ورود/نشست جدید یک‌بار؛ با Session سرور و SessionStorage مرورگر |

علاوه بر آن: `max_views`، `delay_seconds` و `close_on_cta` قابل تنظیم است. یک پاپ‌آپ در هر صفحه بیشتر نمایش داده نمی‌شود.

- کاربر واردشده: همه وضعیت‌ها در Backend (`announcement_user_states`) ذخیره می‌شوند؛ تغییر مرورگر/دستگاه رفتار را تغییر نمی‌دهد.
- مهمان: Cookie یک‌ساله + localStorage؛ سرور Cookie را می‌خواند و JS guard برای همان نشست دارد.

### مرکز اطلاعیه‌ها

- مستقل از بستن پاپ‌آپ/نوار؛ هر اطلاعیه‌ای که کانال `center` داشته باشد و کاربر مجاز باشد در آرشیو می‌ماند.
- بازکردن محتوا = `content_read` و `read_at`؛ نشانگر خوانده‌نشده و شمارنده زنگ اعلان.
- جستجو، فیلتر دسته، تب‌های همه/خوانده‌نشده/خوانده‌شده و صفحه‌بندی.
- زنگ اعلان موجود، بخش «اطلاعیه‌ها» و لینک «مرکز اطلاعیه‌ها» را نشان می‌دهد؛ منوی تکراری ساخته نشد.

---

## ۷. هدف‌گذاری

- **نقش‌ها (چندانتخابی):** همه کاربران واردشده، مشتری، نماینده، زیرنماینده، مدیر ارشد، مدیر سیستم، مهمان.
- **محل نمایش (چندانتخابی):** صفحه ورود/ثبت‌نام ترکیبی، صفحه اصلی، فروشگاه، راهنما، دانلود، پشتیبانی، داشبورد کاربر/نماینده/مدیر، سرویس‌ها، تمدید، کیف پول، سفارش‌ها، مالی، پروفایل نماینده، زیرنمایندگان و ... .
- **تمام صفحات پنل** (`all_panel`) از روی Routeهای واقعی گروه‌های کاربر/نماینده/مدیر محاسبه می‌شود.
- **هدف‌گذاری دقیق:** مشتریان یک نماینده، نمایندگان مشخص، زیرنمایندگان مشخص و مشتریانشان، کاربران دستی، دارای سرویس فعال، فاقد سرویس، بازه موجودی کیف پول و بازه تاریخ عضویت.
- شرط‌ها با هم (AND) اعمال می‌شوند؛ هیچ کاربری خارج از محدوده، اطلاعیه را در نوار/پاپ‌آپ/مرکز نمی‌بیند.
- «سرویس فعال» از `accounts.is_enabled` + `expire_date` + `archived_at` و اتصال `user_accounts` محاسبه می‌شود؛ موجودی از دفتر مالی (`financial`) خوانده می‌شود.

---

## ۸. آمار و ضدتکرار

رخدادها: `impression`, `banner_click`, `cta_click`, `popup_view`, `popup_dismiss`, `content_read`, `center_view`, `bar_dismiss`.

- هر رخداد یک `dedupe_key` یکتا در دیتابیس دارد؛ نمایش تکراری در رندر/رفرش/چند تب آمار را چند برابر نمی‌کند.
- Impression روزانه یک‌بار برای هر کاربر/مهمان؛ کلیک روزانه یک‌بار؛ خواندن و بستن یک‌بار در عمر اطلاعیه.
- `announcement_daily_stats` با `insertOrIgnore + increment` به‌روزرسانی می‌شود و داشبورد از همان می‌خواند.
- جداول کوچک نگه داشته می‌شوند: `announcement_user_states` (یک ردیف per user/announcement) و تجمیع روزانه.
- شاخص‌ها: Impressions، کاربران یکتا، کلیک بنر/دکمه، بستن، خواندن، CTR و تفکیک نقش/روز.

---

## ۹. امنیت

- `HtmlSanitizer::clean($html, true)` برای محتوای غنی: Allow-list تگ/اتریبیوت + Allow-list استایل؛ حذف Script/Iframe/Event Handler/URL خطرناک.
- `SafeLink` فقط `http(s)`، مسیر داخلی تک‌اسلش، `mailto` و `tel` را می‌پذیرد؛ `javascript:`, `data:`, `//` و کنترل‌کاراکتر رد می‌شوند.
- اعتبارسنجی سمت سرور برای عنوان، محتوا، کانال‌ها، نقش‌ها، صفحات، تاریخ‌ها، کیف پول و لینک‌ها.
- Gate `announcements.manage` برای مدیر/مدیر ارشد و Gate `announcements.raw_html` فقط برای `admin`.
- `is_admin` روی همه Routeهای ادمین؛ بررسی مجوز در `mount`/`render` Livewire.
- مرکز اطلاعیه‌ها فقط با `auth`؛ و هر آیتم با `AnnouncementAudience` فیلتر می‌شود.
- ثبت رخداد فقط پس از تطبیق نقش/هدف‌گذاری؛ هیچ محتوایی از این API برنمی‌گردد.
- آپلود فقط JPG/PNG/WebP تا ۶ مگابایت؛ بازسازی تصویر با GD، خروجی WebP و Thumbnail.
- AuditLog برای ایجاد/ویرایش/حذف/تغییر وضعیت/کپی/دسته‌بندی.

---

## ۱۰. UI

### پنل مدیر
- داشبورد ۱۰ کارت آماری + نمودار ۱۴ روزه + پربازدیدترین‌ها + آخرین اطلاعیه‌ها.
- فهرست با جستجو، فیلتر وضعیت/کانال/دسته/ترتیب، صفحه‌بندی و اقدامات سریع.
- دسته‌بندی‌ها: ایجاد/ویرایش/فعال‌سازی/حذف با رنگ و آیکن.
- کتابخانه رسانه: آپلود چندتایی، پیش‌نمایش، کپی آدرس، حذف با بررسی استفاده.

### فرم ایجاد/ویرایش
- ۶ قالب آماده (ساده، تبلیغاتی، تخفیف، سرویس جدید، هشدار مهم، تعمیرات).
- ویرایشگر Rich Text با Bold/Italic/Underline/Strike، رنگ متن و پس‌زمینه، اندازه فونت، تیتر، لیست، لینک، تصویر، جدول، نقل‌قول، CTA، Code، پاک‌سازی فرمت، Undo/Redo.
- درج HTML خام فقط برای `admin` و همچنان Sanitize می‌شود.
- آپلود/کراپ/فشرده‌سازی/WebP/Thumbnail، انتخاب از کتابخانه، Alt و لینک تصویر.
- تنظیمات نوار (رنگ‌ها، آیکن، اندازه، بستن، تصویر کوچک) و پاپ‌آپ (چیدمان، عرض، رنگ، انیمیشن، رفتار).
- مخاطبان، صفحات و هدف‌گذاری دقیق با تخمین تقریبی تعداد.
- پیش‌نمایش زنده نوار/پاپ‌آپ/کارت که با تایپ محتوا و رنگ‌ها هم‌زمان به‌روز می‌شود.

### کاربر/نماینده
- نوار بالای هدر، پاپ‌آپ تأخیردار، کارت در داشبورد و مرکز اطلاعیه‌ها.
- طراحی RTL، ریسپانسیو، انیمیشن ملایم، احترام به `prefers-reduced-motion`.

---

## ۱۱. تست‌ها و نتایج

### تست‌های خودکار ماژول
`php artisan test tests/Feature/AnnouncementsModuleTest.php`

**نتیجه: ۱۲ تست، ۸۳ Assertion، همه PASS**

- هدف‌گذاری نقش/مهمان، صفحه و بازه زمانی
- ترکیب نماینده + سرویس فعال
- پاپ‌آپ Once/اولویت/بستن
- Dedupe و شمارنده‌ها
- Endpoint رخداد و مهمان
- مرکز اطلاعیه و عدم دسترسی به اطلاعیه غیرمجاز
- Gateها و Sanitization
- ذخیره فرم ویرایشگر
- پایداری بستن نوار/پاپ‌آپ در دیتابیس
- Escape خروجی و تم رنگ
- سرویس تصویر و WebP/Thumbnail

### تست‌های ناوبری
`php artisan test tests/Feature/AdminNavigationTest.php tests/Feature/AdminSidebarTest.php`

**نتیجه: ۸ تست، ۴۲۰ Assertion، همه PASS** (پوشش Routeهای جدید در منو/Contextual).

### تست مرورگر واقعی (Chrome Headless)
- مهمان: نوار و پاپ‌آپ ظاهر شدند؛ بدون Overflow موبایل/دسکتاپ.
- بستن پاپ‌آپ → بعد از Reload نمایش داده نشد.
- بستن نوار → بعد از Reload حذف شد.
- مدیر: داشبورد ۱۰ کارت/۴ تب/نوار، ویرایشگر ۶ قالب/۲۵ ابزار، پیش‌نمایش زنده، آمار و نمودار.
- کراپ واقعی تصویر → ذخیره WebP + Thumbnail + انتشار موفق.
- مشتری: اطلاعیه مجاز در مرکز، اطلاعیه نمایندگان پنهان، مودال محتوا و کارت داشبورد.
- بدون Console Error مرتبط با ماژول.

### وضعیت کلی Test Suite
- اجرای کامل: **۳۶۰ Passed / ۶۶ Failed** (2214 Assertion).
- مقایسه با Baseline قبل از تغییرات: **۳۴۳ Passed / ۷۱ Failed**.
- هیچ تست جدیدی خراب نشد؛ ۳ تست قدیمی UiPresentation که به ساختار قبلی Announcement وابسته بودند به‌روزرسانی و PASS شدند.
- ۶۶ خطای باقی‌مانده از قبل وجود دارند و مربوط به باگ Livewire 4 `SupportCompiledWireKeys` هنگام رندر بعضی ویوها (و تست‌های نامرتبط دیگر) هستند؛ در Baseline هم تکرار شدند و فهرست آن‌ها با Baseline مقایسه شد (هیچ خطای جدیدی اضافه نشده است).

---

## ۱۲. محدودیت‌ها و نکات

1. **ثبت‌نام:** مسیر عمومی `/register` در پروژه وجود ندارد؛ ثبت‌نام از همان صفحه ورود/ثبت‌نام و تلگرام انجام می‌شود. گزینه «صفحه ورود» پوشش‌دهنده این صفحه است. اگر بعداً Route ثبت‌نام اضافه شد، در `config/announcements.php` به `pages` اضافه شود.
2. **HTML خام:** `allow_raw_html` فقط دسترسی/نمایش UI است؛ خروجی همیشه Sanitize می‌شود. برای امنیت، هیچ مسیر Bypass وجود ندارد.
3. **تخمین مخاطب:** فیلترهای کیف پول/سرویس/تاریخ عضویت در تخمین تقریبی لحاظ نمی‌شوند؛ محاسبه نهایی هنگام درخواست هر کاربر انجام می‌شود.
4. **محل نمایش:** لیست صفحات از `config/announcements.php` می‌آید؛ Route جدید باید به همان config اضافه شود. `all_panel` از گروه‌های تعریف‌شده ساخته می‌شود.
5. **ابزارهای تصویر:** کراپ سمت مرورگر است و سرور با GD دوباره فشرده‌سازی می‌کند. Orientationهای ۹۰/۱۸۰/۲۷۰ اصلاح می‌شوند؛ آینه‌ای (EXIF 5/7) پوشش داده نمی‌شود.
6. **پاک‌سازی رسانه:** حذف اطلاعیه فایل کتابخانه را حذف نمی‌کند (قابل استفاده مجدد). قبل از حذف از کتابخانه، استفاده‌نشدن بررسی می‌شود.
7. **Cookie مهمان:** اگر مرورگر Cookie را مسدود کند، سرور ممکن است بار اول نوار را رندر کند و JS با localStorage آن را پنهان کند؛ برای پاپ‌آپ نیز guard سمت کلاینت وجود دارد.
8. **CTA محتوای غنی:** فقط لینک‌های دارای کلاس `.ann-cta` یا data attribute به‌عنوان کلیک CTA شمرده می‌شوند.
9. **تست‌های قدیمی:** ۶۸ خطای موجود از قبل، خارج از دامنه این ماژول هستند و در گزارش Baseline ذکر شدند.

---

## ۱۳. فایل‌های کلیدی

```
config/announcements.php

app/Models/Announcement.php
app/Models/AnnouncementCategory.php
app/Models/AnnouncementMedia.php
app/Models/AnnouncementUserState.php
app/Models/AnnouncementEvent.php
app/Models/AnnouncementDailyStat.php

app/Services/Announcements/AnnouncementCache.php
app/Services/Announcements/AnnouncementAudience.php
app/Services/Announcements/AnnouncementStateStore.php
app/Services/Announcements/AnnouncementPresenter.php
app/Services/Announcements/AnnouncementDisplay.php
app/Services/Announcements/AnnouncementStats.php
app/Services/Announcements/AnnouncementImageService.php

app/Livewire/Admin/AnnouncementsManager.php
app/Livewire/Admin/AnnouncementEditor.php
app/Livewire/Admin/AnnouncementStatsPage.php
app/Livewire/Shared/AnnouncementCenter.php

app/Http/Controllers/AnnouncementEventController.php
app/Http/Controllers/Admin/AnnouncementMediaController.php

resources/views/components/announcements/top-bar.blade.php
resources/views/components/announcements/popup.blade.php
resources/views/components/announcements/popup-copy.blade.php
resources/views/components/announcements/runtime.blade.php
resources/views/livewire/admin/announcements-manager.blade.php
resources/views/livewire/admin/announcement-editor.blade.php
resources/views/livewire/admin/announcement-stats.blade.php
resources/views/livewire/shared/announcement-center.blade.php

resources/js/announcements.js
resources/css/announcements.css
```

---

## ۱۴. استقرار

```bash
php artisan migrate --force
npm run build
php artisan optimize:clear   # اختیاری
```

- هیچ Worker/Queue جدیدی لازم نیست (ثبت آمار همگام و سبک است).
- مطمئن شوید `storage` و `public/storage` قابل نوشتن هستند.
- پس از تغییر تنظیمات صفحات/قالب‌ها، Cache به‌صورت خودکار با ذخیره/حذف اطلاعیه یا دسته‌بندی باطل می‌شود.

---

## ۱۵. جمع‌بندی

ماژول به‌صورت کامل در پنل موجود ادغام شده است: مدیر می‌تواند بدون برنامه‌نویس اطلاعیه بسازد، قالب/رنگ/تصویر را تنظیم کند، مخاطب و صفحات را انتخاب کند، زمان‌بندی کند و آمار ببیند. کاربران در همه نقش‌ها نوار، پاپ‌آپ، کارت و مرکز اطلاعیه را می‌بینند و وضعیت بستن/خواندن در Backend (یا Cookie برای مهمان) حفظ می‌شود.
