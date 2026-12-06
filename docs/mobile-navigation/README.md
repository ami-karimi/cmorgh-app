# بازطراحی ناوبری موبایل — پلتفرم آرتا کلود

## خلاصه

یک ناوبری موبایل مستقل و Mobile-First برای سه نقش مدیریت، نمایندگی و مشتری ساخته شد. آیتم‌ها و دسترسی‌ها از یک منبع واحد سرور-side می‌آیند، Badgeها از داده واقعی محاسبه می‌شوند، عملیات پرتکرار در Quick Actions و Bottom Sheet قرار گرفته‌اند و دسکتاپ با Sidebar فعلی دست‌نخورده مانده است.

## ساختار ناوبری هر نقش

| نقش | آیتم‌های Bottom Navigation |
| --- | --- |
| مدیر / مدیر ارشد | داشبورد، تیکت‌ها، ایجاد اکانت (مرکزی)، اکانت‌ها، بیشتر |
| نماینده / زیرنماینده | خانه، اکانت‌ها، ایجاد اکانت (مرکزی)، مشتریان، بیشتر |
| مشتری | خانه، سرویس‌ها، خرید سرویس (مرکزی)، پشتیبانی، حساب من |

- «بیشتر» در پنل مدیریت شامل سفارش‌ها، مشتریان، نمایندگان، سرورها، پلن‌ها، تراکنش‌ها، پشتیبان‌گیری، تنظیمات و سایر Routeهای موجود است.
- «بیشتر» در پنل نمایندگی شامل کیف پول/تراکنش‌ها، سفارش‌ها، گزارش فروش، پشتیبانی، دانلود، پروفایل، تنظیمات و خروج است.
- «حساب من» مشتری یک Bottom Sheet با اطلاعات پروفایل، کیف پول، سفارش‌ها، دانلود، پشتیبانی و خروج است؛ صفحه کامل «اطلاعات حساب» نیز اضافه شد.

## اقدامات سریع

- مدیر: شارژ نماینده، ایجاد اکانت، تیکت‌ها، سفارش‌ها، نماینده جدید، سرورها.
- نماینده: ایجاد اکانت، افزایش موجودی، تمدید اکانت، ثبت سفارش، ثبت تیکت.
- مشتری: خرید سرویس، تمدید سرویس، ثبت تیکت.

«شارژ نماینده» از هر صفحه مدیریتی از طریق Bottom Sheet باز می‌شود؛ فرآیند شامل انتخاب نماینده، مبلغ، نمایش موجودی فعلی/بعدی و **تأیید نهایی** است. ثبت مالی با همان مدل `Financial` و `AuditLog` فعلی انجام می‌شود، با محافظت از ارسال تکراری (Token یک‌بارمصرف + Rate Limit + Disabled state).

## Badgeها

- مدیر: تیکت‌های `new/in_progress`، سفارش‌های pending یا paid با خطای صدور، پرداخت‌های تأییدنشده.
- نماینده: تیکت‌های پاسخ‌داده‌شده، سفارش‌های نیازمند پیگیری، سرویس‌های نزدیک انقضا.
- مشتری: پاسخ‌های جدید پشتیبانی، سفارش‌های در انتظار، سرویس‌های نزدیک انقضا.
- صفر نمایش داده نمی‌شود؛ بالای ۹۹ به صورت «۹۹+»؛ محاسبه سمت سرور و Cache کوتاه ۲۰ ثانیه‌ای بدون Polling.

## رفتار موبایل و دسکتاپ

- Bottom Navigation زیر ۱۰۲۴px نمایش داده می‌شود؛ در تبلت به صورت نوار شناور وسط‌چین با حداکثر عرض ۵۶۰px و در دسکتاپ کاملاً مخفی است.
- `env(safe-area-inset-bottom)` برای iOS، Spacer محتوا برای جلوگیری از پوشیدن محتوا، مخفی‌شدن نوار هنگام باز شدن Keyboard با `visualViewport`.
- Bottom Sheet از پایین باز می‌شود، Swipe Down، دکمه بستن، قفل اسکرول پس‌زمینه، اسکرول داخلی، بازگرداندن فوکوس و z-index بالاتر از ناوبری دارد.
- Active State با `routeIs` و الگوهای Routeهای داخلی تعیین می‌شود؛ Refresh و ورود مستقیم نیز همان آیتم را فعال نشان می‌دهد.
- صفحات Login، Store و Auth این ناوبری را ندارند؛ Nav فقط در Layoutهای سه نقش رندر می‌شود.
- در صفحات ایجاد اکانت (Admin/Reseller) نوار مخفی می‌شود تا CTA فرم با آن تداخل نکند.

## فایل‌های ایجادشده

| فایل | نقش |
| --- | --- |
| `app/Mobile/MobileNavigation.php` | تعریف واحد آیتم‌ها، Quick Actions و منوهای هر نقش |
| `app/Mobile/MobileNavigationBadges.php` | شمارنده‌های واقعی و Cache شده Badge |
| `app/Livewire/Admin/AgentTopUp.php` | فرآیند افزایش موجودی نماینده با تأیید نهایی و Audit |
| `app/Livewire/Customer/Account.php` | صفحه اطلاعات حساب و تغییر رمز مشتری |
| `resources/views/components/mobile/bottom-navigation.blade.php` | ناوبری پایین مشترک |
| `resources/views/components/mobile/navigation-badge.blade.php` | Badge با پنهان‌سازی صفر و سقف ۹۹+ |
| `resources/views/components/mobile/bottom-sheet.blade.php` | Bottom Sheet مشترک |
| `resources/views/components/mobile/action-sheet.blade.php` | گرید عملیات سریع داخل Sheet |
| `resources/views/components/mobile/more-menu.blade.php` | منوی کامل هر نقش |
| `resources/views/components/mobile/quick-actions.blade.php` | Quick Actions خانه هر نقش |
| `resources/views/components/mobile/admin-navigation.blade.php` | ترکیب ناوبری مدیر + More + Top-up |
| `resources/views/components/mobile/reseller-navigation.blade.php` | ترکیب ناوبری نماینده + More |
| `resources/views/components/mobile/customer-navigation.blade.php` | ترکیب ناوبری مشتری + Account Sheet |
| `resources/views/livewire/admin/agent-top-up.blade.php` | UI افزایش موجودی |
| `resources/views/livewire/customer/account.blade.php` | UI حساب کاربری مشتری |
| `resources/css/mobile-navigation.css` | استایل RTL/Safe Area/Sheet/Quick Actions |
| `resources/js/mobile-navigation.js` | Alpine Sheet، Keyboard، Focus و Swipe |
| `tests/Feature/MobileNavigationTest.php` | تست‌های نقش‌ها، Badge، Top-up و رمز عبور |

## فایل‌های تغییرکرده

- `routes/web.php` — افزودن `customer.services` و `customer.account`
- `resources/css/app.css` — Import استایل ناوبری
- `resources/js/app.js` — Import منطق ناوبری
- `resources/views/layouts/admin.blade.php` — Spacer + ناوبری مدیر
- `resources/views/layouts/agent.blade.php` — Spacer + ناوبری نماینده
- `resources/views/layouts/customer.blade.php` — Spacer + ناوبری مشتری، حذف منوی موبایل قدیمی
- `resources/views/layouts/partials/admin/header.blade.php` — حذف همبرگر تکراری موبایل
- `resources/views/components/ui/icon.blade.php` — آیکون‌های ناوبری
- `app/Livewire/Customer/Dashboard.php` — نمای سرویس‌ها، فیلتر و سفارش‌های اخیر
- `resources/views/livewire/customer/dashboard.blade.php` — Home/Services، فیلتر و سفارش‌های اخیر
- `resources/views/livewire/admin/dashboard.blade.php` — Quick Actions مدیر
- `resources/views/livewire/agent/dashboard.blade.php` — Quick Actions نماینده

## تست‌های انجام‌شده

### PHPUnit

```
php artisan test
Tests: 165 passed (1002 assertions)
```

تست اختصاصی ناوبری: ۸ تست / ۴۳ Assertion شامل:
- ناوبری اختصاصی هر نقش و Routeهای صحیح
- عدم نمایش Routeهای غیرمجاز به مشتری
- Active State در Routeهای تودرتو
- Badge واقعی، پنهان‌سازی صفر و سقف ۹۹+
- تأیید نهایی Top-up، Audit و جلوگیری از ثبت دوباره
- رد کاربر غیرنماینده و مبلغ نامعتبر
- تغییر رمز مشتری با رمز فعلی

### مرورگر

Playwright با Chrome mobile emulation:

- ۳۴/۳۴ بررسی اصلی: سه نقش، Sheetها، Top-up، Active State، عدم اسکرول افقی، مخفی‌بودن دسکتاپ
- ۱۵/۱۵ بررسی لبه‌ای: Login/Store بدون Nav، Routeهای تودرتو، Refresh، ایجاد اکانت، دسکتاپ هر سه نقش
- Sheet scroll: `scrollHeight=963` / `clientHeight=661` / `overflow=auto`
- بستن و بازکردن دوباره Top-up: فرم تازه نمایش داده شد و صفحه موفقیت قبلی باقی نماند
- انتقال واقعی Top-up روی نماینده تستی انجام و موجودی ۱,۰۰۰ تومان در پنل نماینده تأیید شد؛ داده تستی پس از بررسی پاک شد

Playwright WebKit با iPhone 13:

- ۸/۸ بررسی: Nav، More Sheet، Top-up Sheet، فیلتر سرویس، Account Sheet، بدون خطای Console
- تراکم/بریدگی متن More Menu در ۳۹۰px برطرف شد و همه Linkها بدون Ellipsis رندر می‌شوند

Viewportها:

| Viewport | نتیجه |
| --- | --- |
| 360×800 | بدون اسکرول افقی، ۵ آیتم سالم |
| 390×844 | بدون اسکرول افقی، ۵ آیتم سالم |
| 430×932 | بدون اسکرول افقی، ۵ آیتم سالم |
| 820×1180 (تبلت) | نوار شناور وسط‌چین ۵۶۰px |
| 1440×900 (دسکتاپ) | Nav مخفی، Sidebar سالم |

## اسکرین‌شات‌ها

- [Admin Home 390](screens/admin-home-390.png)
- [Admin More 390](screens/admin-more-390.png)
- [Admin Top-up Form](screens/admin-topup-form-390.png)
- [Admin Top-up Confirm](screens/admin-topup-confirm-390.png)
- [Admin Top-up Success](screens/admin-topup-success-390.png)
- [Reseller Home 390](screens/reseller-home-390.png)
- [Reseller More 390](screens/reseller-more-390.png)
- [Customer Home 390](screens/customer-home-390.png)
- [Customer Services 390](screens/customer-services-390.png)
- [Customer Account Sheet](screens/customer-account-sheet-390.png)
- [Customer Account Page](screens/customer-account-page-390.png)
- [Admin Tablet 820](screens/admin-tablet-820.png)
- [Admin Desktop 1440](screens/admin-desktop-1440.png)
- [WebKit iPhone 13 — Admin](screens/admin-iphone13-webkit.png)
- [WebKit iPhone 13 — More](screens/admin-more-iphone13-webkit.png)
- [WebKit iPhone 13 — Customer Account](screens/customer-account-iphone13-webkit.png)

## محدودیت‌ها

- دستگاه فیزیکی iOS/Android در دسترس نبود؛ iOS با WebKit/iPhone 13 و Android-class با Chrome mobile emulation تست شد. Safe Area با `env()` پیاده‌سازی شده و توصیه می‌شود روی دستگاه دارای Notch یک بار تست دستی شود.
- Badgeها به‌صورت عمدی ۲۰ ثانیه Cache می‌شوند تا در ناوبری‌های سریع Query تکراری اجرا نشود؛ هیچ Pollingای وجود ندارد.
- در این تسک Backend و منطق دسترسی تغییر نکرد؛ تمام Routeها همان Middlewareهای `auth/is_admin/is_reseller/is_customer` را دارند.

## اجرا

```bash
npm run build
php artisan test
```

هیچ Migration جدیدی لازم نیست.
