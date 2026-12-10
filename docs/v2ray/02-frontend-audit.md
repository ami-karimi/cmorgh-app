# ۰۲ — ممیزی فرانت‌اند و رابط کاربری پنل آرتا

> **نوع سند:** ممیزی read-only (بدون تغییر کد، route یا دیتابیس).  
> **پروژه:** `/Users/mac/PhpstormProjects/cmorgh-app` — Laravel `12.62.0`، Livewire `4.3.3`، Tailwind `4.3.3`، morilog/jalali `3.5.0`.  
> **دامنه:** layouts، routes، صفحات ادمین/نماینده/مشتری، اجزای مشترک، سیستم استایل، الگوهای UI، اپ موبایل و تست‌ها.  
> **هدف:** استخراج قراردادهای موجود برای افزودن ماژول V2Ray / 3x-ui بدون اختراع الگوی جدید.

---

## ۰. خلاصه اجرایی — چه چیزی هست و چه چیزی نیست

**هست:**
- سه پنل مستقل با layout جدا (`admin`, `agent`, `customer`) + پوسته عمومی مشترک (`site-shell`) برای لندینگ/فروشگاه/ورود/پشتیبانی.
- ۶۵ کلاس Livewire در `app/Livewire` (۳۷ ادمین شامل Radius/Settings + ۱۲ نماینده + ۴ مشتری + ۵ User + ۲ Store + ۲ Shared + ۲ Concerns + ۱ Auth).
- سیستم استایل Tailwind v4 با توکن‌های `brand`/`zinc`، اجزای `ui-*`, `commerce-*`, `acct-*`, `dash-*`, `m-*`, `tg-*`.
- Toast مرکزی، کپی‌به‌کلیپ‌بورد، تقویم شمسی، Chart.js و تولید QR سمت سرور.
- زیرساخت داده V2Ray از قبل در schema و بعضی فرم‌ها هست (`uuid_v2ray`, `v2ray_config_uri`, `protocol_v2ray`, `can_create_v2`).

**نیست (صریح):**
- هیچ صفحه/مسیر/کامپوننت V2Ray برای دیدن یا تحویل **لینک اشتراک، QR یا کانفیگ** وجود ندارد. تنها اثر V2Ray در UI: گزینه پروتکل در ویزارد ادمین، checkbox `can_create_v2` در فرم اکانت، فیلدهای V2Ray در فرم سرور، و فیلتر «V2Ray» در لیست سرویس مشتری.
- هیچ layout اختصاصی `auth` وجود ندارد؛ ورود با `layouts.app` رندر می‌شود.
- هیچ trait عمومی برای table/filter وجود ندارد؛ فقط `WithPagination` و دو concern موجود است.
- هیچ permission check در sidebar/منوها نیست؛ فقط route middleware + چند `abort_unless` داخل کامپوننت‌ها.
- هیچ کلاس backend برای 3x-ui/Xray نیست (`toggleV2Ray` و `rechargeV2Ray` استاب هستند).
- فونت «Dana» وجود ندارد؛ فونت واقعی `IRANSans` است.

---

## ۱. Layouts — ساختار و نحوه اعلان منو

| Layout | فایل | نقش‌ها | نکات کلیدی |
|---|---|---|---|
| ادمین | `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/layouts/admin.blade.php` | admin, manager | `html lang=fa dir=rtl class=dark` (`:2`)، `@vite` (`:7`)، sidebar ثابت (`:23`)، offset `lg:mr-[248px]` (`:24`)، `<main id=main-content>` (`:28`)، `x-mobile.admin-navigation` (`:38`)، `chart.js` (`:46`) |
| نماینده | `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/layouts/agent.blade.php` | agent, sub_agent | RTL/dark (`:2`)، sidebar دستی `aside#reseller-sidebar` (`:42-127`)، هدر با کیف پول (`:153`)، `<main>` (`:210`)، ناوبری موبایل (`:220`)، `chart.js` (`:223`) |
| مشتری | `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/layouts/customer.blade.php` | customer | RTL/dark (`:2`)، ناوبری دسکتاپ inline (`:69-126`)، منوی موبایل (`:238-335`)، `x-mobile.customer-navigation` (`:343`) |
| عمومی/فروشگاه | `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/layouts/app.blade.php`، `store.blade.php` | همه | هر دو یک‌خطی `@include('layouts.partials.site-shell')` (`app.blade.php:1`، `store.blade.php:1`) |
| site-shell | `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/layouts/partials/site-shell.blade.php` | general | نگاشت نقش→داشبورد (`:4-9`)، منوی اصلی (`:26-31`)، CTA حساب (`:33`)، toast region (`:68`) |
| عمومی اکانت | `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/layouts/public.blade.php` | guest | RTL/dark (`:2`)، هدر برند نماینده (`:17-46`)، `<main>` (`:48`) |

**نحوه اعلان منوها:**
- **ادمین:** آرایه PHP داخل blade، نه config. `$adminMenuGroups` در `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/layouts/partials/admin/sidebar.blade.php:8-57`؛ حلقه رندر `:72-91`. هر آیتم `{label, route, match[]}` دارد و active با `request()->routeIs(...)` (`:73`, `:82`). badge سفارش‌های در انتظار `:86` از view composer می‌آید (`app/Providers/AppServiceProvider.php:203-209`).
- **بدون بررسی مجوز:** در sidebar هیچ `@can`/`role`/`Gate` نیست (grep خالی). یعنی `manager` همه آیتم‌ها را می‌بیند؛ کنترل واقعی فقط middleware و `abort_unless` است.
- **نماینده:** منو کاملاً inline در layout است (`agent.blade.php:57-126`)؛ گروه‌های «فروش و مشتریان»، «مالی»، «شبکه فروش»، «سیستم».
- **مشتری:** دو نسخهٔ دستی: دسکتاپ (`customer.blade.php:69-126`) و موبایل (`:238-335`)؛ آیتم‌ها: سرویس‌های من، سفارشات، کیف پول، پشتیبانی، مرکز دانلود، خرید.
- **ناوبری موبایل سه پنل:** منبع واحد PHP در `/Users/mac/PhpstormProjects/cmorgh-app/app/Mobile/MobileNavigation.php` (کلاس‌های `admin()/reseller()/customer()`، `quickActions()`, `for()`). کامپوننت‌های ثبت: `resources/views/components/mobile/admin-navigation.blade.php:1-13`، `customer-navigation.blade.php:1-8`، `reseller-navigation.blade.php:1-10`؛ رندر عمومی `components/mobile/bottom-navigation.blade.php` و `more-menu.blade.php`.
- **برند و داده هدر:** View composerها در `app/Providers/AppServiceProvider.php:112-199` (برند نماینده بر اساس دامنه/`parentAgent`) و `:203-209` (تعداد سفارش در انتظار).

**نتیجه برای ماژول جدید:** آیتم ادمین را در `$adminMenuGroups` (sidebar) **و** در `MobileNavigation::admin()['more']['groups']` ثبت کنید؛ برای نماینده/مشتری، layout مربوطه + `MobileNavigation` هر دو. هیچ فایل config منو وجود ندارد.

---

## ۲. Routes — گروه‌بندی، نام‌گذاری و اتصال به Livewire

فایل اصلی: `/Users/mac/PhpstormProjects/cmorgh-app/routes/web.php` (۱۸۷ خط). تقریباً همه صفحات با **class route** مستقیم به کامپوننت Livewire وصل‌اند (بدون controller).

| گروه | پیشوند | middleware | نام‌گذاری | شاهد |
|---|---|---|---|---|
| عمومی | `/` | — | `main`, `downloads.*`, `public.account.show`, `mobile.panel.login`, `telegram.panel.login` | `web.php:10-28` |
| دانلود کانفیگ WG | `/download-wg/{profile}` | `throttle:60,1` | `download.wg.config` | `web.php:38-59` |
| مهمان | `/login` | `guest` | `login` | `web.php:31-34` |
| auth مشترک | — | `auth` | `logout`, `user.dashboard`, `support.index` | `web.php:63-79` |
| مشتری | `/customer` | `auth,is_customer` | `customer.*` | `web.php:81-97` |
| فروشگاه/راهنما | `/store`, `/tutorials` | عمومی | `store.index`, `tutorials.index` | `web.php:99-100` |
| نماینده | `/reseller` | `auth,is_reseller` | `reseller.*` | `web.php:102-124` |
| ادمین | `/admin` | `auth,is_admin` | `admin.*` | `web.php:127-186` |
| RADIUS | `/admin/radius` | `auth,is_admin` | `admin.radius.*` (۱۴ مسیر، یک کامپوننت) | `web.php:159-174` |
| API موبایل | `/api/mobile` | `throttle:30,1` (WG: `10,1`) | `sign_in`, `wireguard_config`, ... | `routes/api.php:24-32` |
| API دسکتاپ | `/api/v2` | `guest` / `auth:api` | `pc.*` | `routes/api.php:9-21` |

**نکات نام‌گذاری/نقشه‌برداری:**
- مسیر و نام همیشه یکی نیستند: `/admin/nas/list` → `admin.nas.list` (`web.php:151`)، `/admin/charge/list` → `admin.charge.list` (`:150`)، `/admin/manage-charges` → `admin.manage_charges` (`:178`).
- `customer.services` و `customer.dashboard` هر دو به یک کامپوننت می‌روند (`web.php:90-91`) و نمای صفحه با `request()->routeIs('customer.services')` تعیین می‌شود (`app/Livewire/Customer/Dashboard.php:60-63`).
- صفحه تمدید مشترک است: `admin.accounts.renew`, `reseller.accounts.renew`, `customer.services.renew` → همه `App\Livewire\Shared\RenewServicePage` (`web.php:156`, `:122`, `:92`).
- پارامتر مدل: `/admin/managers/{manager}/edit` با `mount(User $manager)` (`web.php:135`).
- دانلود بکاپ با URL امضاشده: `web.php:182-184` (`middleware('signed')`).

**کنترل دسترسی:**
- سه middleware نقش‌محور: `app/Http/Middleware/IsAdmin.php:14-19`، `IsReseller.php:13-19`، `IsCustomer.php:14-19` — همه `is_active=1` را هم چک می‌کنند. aliasها در `bootstrap/app.php:24-28`.
- Livewire فقط middlewareهای پایدار را روی `/livewire/update` تکرار می‌کند: `AppServiceProvider.php:73-75`.
- Gateهای RADIUS: `AppServiceProvider.php:69-72` (`radius.view/manage/audit/tools`). هیچ Policy دیگری وجود ندارد.
- داخل کامپوننت‌ها `abort_unless` رایج است، مثلاً `Agent/Dashboard.php:27`، `Customer/Account.php:21-24`، `Customer/Wallet.php:20`، `Admin/PromotionsManager.php:20`.

**برای V2Ray:** هیچ route/نام `v2ray*` وجود ندارد. الگوی صحیح: `Route::get('/v2ray/...', \App\Livewire\Admin\..., ...)->name('v2ray....')` داخل همان گروه `auth,is_admin` + ثبت در `MobileNavigation`/sidebar؛ برای مشتری داخل `auth,is_customer`. کنترل مالکیت را داخل کامپوننت با query مقید انجام دهید (بخش ۴/۵).

---

## ۳. رابط ادمین — فهرست صفحات و ساختار نمونه‌ها

### ۳.۱ فهرست کامل صفحات ادمین (`app/Livewire/Admin` + route)

| کامپوننت | route (web.php) | کارکرد |
|---|---|---|
| `Dashboard` | `admin.dashboard` (`:128`) | داشبورد هوشمند: KPI، نمودار، Action Center، پشتیبانی/سفارش/سرورها |
| `AccountManager` | `admin.accounts.list` (`:153`) | لیست اکانت‌ها + فیلتر + عملیات گروهی + مودال ویرایش |
| `AccountCreate` | `admin.accounts.create` (`:155`) | ویزارد ۴ مرحله‌ای صدور اکانت |
| `AccountDetails` | `admin.accounts.show` (`:157`) | مانیتورینگ اکانت + تب‌ها + مدیریت کانفیگ WG |
| `ActivityLogManager` | `admin.accounts.logs` (`:154`) | فید رخدادهای کاربران (Audit سبک) |
| `UserManager` | `admin.users.index` (`:158`) | CRUD مشتریان + impersonation + عملیات گروهی |
| `UserDetails` | `admin.users.show` (`:179`) | پروفایل کاربر، موجودی، تراکنش‌ها |
| `ManagerList/Create/Edit` | `admin.managers.*` (`:133-135`) | مدیران/نمایندگان، فروشگاه، دامنه، تخفیف |
| `GroupManager` | `admin.groups.list` (`:152`) | گروه‌ها/تعرفه‌ها + مرتب‌سازی drag |
| `ServerManager` (Nas) | `admin.nas.list` (`:151`) | سرورها + فیلدهای WG/V2Ray/OpenVPN |
| `ChargeManager` | `admin.charge.list` (`:150`) | بسته‌های شارژ + قیمت نقش‌ها |
| `StoreOrdersManager` | `admin.store.orders` (`:131`) | سفارش‌های فروشگاه، تأیید/رد/ریفاند/retry |
| `AdminFinancialManager` | `admin.financial` (`:138`) | دفتر مالی دستی (CRUD/تأیید) |
| `AdminPaymentMethods` | `admin.payment.methods` (`:139`) | حساب‌های بانکی |
| `ManageCharges` | `admin.manage_charges` (`:178`) | بازبینی کارت‌به‌کارت خودکار (تب/دراور/تطبیق) |
| `PromotionsManager` | `admin.promotions` (`:132`) | تخفیف/بونوس شارژ |
| `AgentTopUp` | — (شیت موبایل) | شارژ کیف پول نماینده با تأیید دو مرحله‌ای |
| `SupportManager` | `admin.support` (`:137`) | تیکت‌ها + FAQ + دسته‌بندی |
| `AnnouncementsManager` | `admin.announcements` (`:136`) | اطلاعیه‌ها |
| `DownloadCenter` | `admin.downloads` (`:130`) | آیتم/دسته دانلود |
| `TutorialManager` | `admin.tutorial` (`:129`) | راهنمای اتصال |
| `SystemMonitor` | `admin.system.monitor` (`:140`) | وضعیت سرویس‌ها |
| `SystemCheck` | `admin.system.check` (`:141`) | چک MikroTik/WireGuard |
| `SiteSettings` | `admin.settings` (`:176`) | تنظیمات عمومی/دسترسی/پشتیبانی + تب radius/maintenance |
| `NotificationSettings` | `admin.notifications.settings` (`:177`) | تلگرام: بات، رویدادها، گیرندگان، لاگ |
| `BackupManager` | `admin.backups` (`:180`) | بکاپ DB/دستگاه/استوریج/تلگرام |
| `ReconciliationCenter` | `admin.reconciliation.index` (`:144`) | مرکز مغایرت‌ها + اسکن/اکشن/بولک |
| `ReconciliationSettingsPage` | `admin.reconciliation.settings` (`:148`) | تنظیمات مغایرت |
| `CleanupCenter` | `admin.cleanup.index` (`:145`) | پاکسازی سرویس منقضی |
| `DnsInfrastructure` | `admin.dns.infrastructure` (`:149`) | DNS Game (پلن/نود/دامنه) |
| `Radius\RadiusCenter` | `admin.radius.*` (`:159-174`) | ۱۴ تب/بخش RADIUS (sessions/audit/cache/...) |
| `GlobalSearch`, `ProfileDropdown` | — (هدر) | جستجوی سراسری و منوی پروفایل |
| `Settings\RadiusManager` | — (داخل SiteSettings) | وضعیت/اکشن RADIUS (`site-settings.blade.php:166`) |
| `Settings\SystemMaintenance` | — (داخل SiteSettings) | نگهداری/پاکسازی/سلامت (`site-settings.blade.php:171`) |

«Reports» صفحه مستقل ندارد؛ گزارش‌ها = داشبورد تحلیلی + `ActivityLogManager` + لیست‌های مالی/سفارش. «Audit» = `ActivityLogManager` (UserActivity) + تب audit رادیوس + `AuditLog` در reconciliation/top-up.

### ۳.۲ نمونه لیست: `Admin\AccountManager`

- کلاس: `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountManager.php`؛ `#[Title]`/`#[Layout('layouts.admin')]` (`:14-15`)، `use WithPagination` (`:18`).
- state فیلترها: `search, filterStatus, filterGroup, filterCreator, filterDateFrom, filterDateTo, perPage` (`:21-27`)؛ `perPage=10`.
- ریست صفحه با هر فیلتر: `updatedSearch/updatedFilter*` → `resetPage()` (`:50-56`).
- انتخاب گروهی: `selectedAccounts`, `selectAll`, `updatedSelectAll()` (کل نتیجه، نه فقط صفحه) (`:59-66`)، `updatingPage()` انتخاب را پاک می‌کند (`:69-73`).
- عملیات گروهی: `executeBulkAction()` با switch روی `enable/disable/delete/change_group/change_creator/set_expire/add_days/reduce_days/add_volume/reduce_volume/recharge` (`:76-193`).
- query: `getAccountsQuery()` — `with(['group','creatorUser'])->latest('id')`، search سه‌ستونه، وضعیت، گروه، سازنده، بازه تاریخ **شمسی** با `Jalalian::fromFormat('Y/m/d', ...)` (`:285-324`).
- رندر: `paginate($this->perPage)` + گروه‌های فعال + سازندگان (`:326-333`).
- Blade: `/Users/mac/PhpstormProjects/cmorgh-app/resources/views/livewire/admin/account-manager.blade.php` — فلاش `session('message')/('error')` (`:15-20`)، جعبه فیلتر/`showAdvanced` Alpine (`:24-147`)، جدول (`:210-355`)، مودال ویرایش (`:357-443`).
- جدول: `thead` دارک (`:213`)، `@forelse` ردیف‌ها (`:227`)، بار ترافیک با `usagePercent` و رنگ (`:278-290`)، انقضا با `Jalalian::forge(...)->format('Y/m/d - H:i')` (`:309`)، toggle وضعیت (`:334-336`)، ویرایش (`:340`)، empty row (`:346`)، `{{ $accounts->links() }}` (`:353`).
- مودال: overlay ثابت (`:358`)، فرم `wire:submit.prevent="save"` (`:372`)، دو ستون اطلاعات/سطوح دسترسی (`:373-433`)، چک‌باکس `can_create_v2` (`:412-413`)، دکمه‌های لغو/ذخیره (`:437-440`).
- اعتبارسنجی سمت کلاس (`:229-234`) + خطاهای inline `@error('username')` (`:379`). عملیات حذف گروهی با `onclick="confirm(...)"` (`:200`) — با الگوی مدرن‌تر `wire:confirm` ناهماهنگ است.

### ۳.۳ نمونه فرم/ویزارد: `Admin\AccountCreate`

- کلاس: `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountCreate.php`؛ `#[Title]`/`#[Layout('layouts.admin')]` (`:19-20`)، `use ManagesAccountCreation` (`:23`)، `$panel='admin'` (`:25`).
- state: `creationType` single/bulk، `customer_id` (`new|me|id`)، `bulkCount`، `prefix`، `username/password`، `group_id`، `creator`، `service_group`، `wg_server_id`، `protocol_v2ray='vmess'`، قیمت‌ها (`:27-65`).
- متدها: `mount()` (`:67-72`)، `updated()` برای اعتبارسنجی inline قیمت/یوزرنیم/ایمیل (`:74-101`)، `calculatePrices()` (`:103-127`)، `save()` (`:139-358`)، `fieldValidationRules()` (`:360-373`)، `resetFormAfterSuccess()` (`:375-386`)، `render()` (`:388-490`)، `buildSummary()` (`:492-541`).
- قوانین: `service_group in:wireguard,l2tp_cisco,openvpn,v2ray` (`:151`) و پیام‌های فارسی (`:155-172`)؛ گیت `CREATE_V2_ACCOUNT` (`:198-209`).
- جریان: انتخاب پروتکل → سرور/Credential → تعرفه/مشتری → بررسی نهایی؛ وضعیت مراحل در trait (`ManagesAccountCreation.php:366-405`)، progress (`:416-438`)، `primaryAction()` (`:754-776`).
- نتیجه: `buildResultAccount()` در trait (`:802-840`)؛ برای WG: `config_url`, `qr_url`, `config_text`, `server_host`؛ برای RADIUS: `connection_hosts`؛ برای V2Ray هیچ شاخهٔ اتصالی ندارد و `config_url/config_text/qr_url/connection_hosts` همه null/خالی‌اند. `result-modal.blade.php` هم فقط دو شاخهٔ `$isWireguard` و `$isRadius` دارد (`:10-11`) و برای V2Ray فقط username/password نشان می‌دهد.
- Blade: `resources/views/livewire/admin/account-create.blade.php` (۲۵ خط) شامل `header`, `form-body`, `result-modal`, `error-modal`؛ خود مراحل در `partials/account-creation/form-body.blade.php` و `components/account-creation/step.blade.php`.
- کامپوننت‌های قابل‌استفاده: `protocol-selector` (کارت پروتکل + تأیید تغییر)، `plan-selector`، `server-selector`، `summary`، `result-modal`، `copy-button`، `error-modal` (پوشه `resources/views/components/account-creation/`).

### ۳.۴ نمونه جزئیات: `Admin\AccountDetails`

- کلاس: `/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Admin/AccountDetails.php`؛ `WithPagination` (`:27`)، `mount($id)` تب پیش‌فرض `wg_configs` برای WG و `active_sessions` برای بقیه (`:62-78`).
- وضعیت: `toggleStatus()` → `VpnManagerService::toggleAccount` (`:95-105`)؛ تمدید/شارژ (`:107-145`)؛ ویرایش با جستجوی زنده مشتری/سازنده (`:148-202`, `:205-273`)؛ adjustment (`:275-310`).
- WG: `toggleWgConfig`, `createWgConfig`, `rebuildWgConfig`, `deleteWgConfig`, `openChangeServerModal`, `changeWgServer`, `updateConfigSpeed` (`:312-443`).
- رندر: `Activities` ۱۵ مورد، گروه‌های سازگار (`forServiceGroup`)، جستجوی زنده (≥۲ کاراکتر)، خلاصه انقضا، تب‌های RADIUS/لاگ (`:460-560`).
- Blade: `resources/views/livewire/admin/account-details.blade.php` — هدر اکشن‌ها + کپی `subscription_url` (`:26-30`)، تب‌ها (`:181-193`)، نشست‌ها (`:205-233`)، کارت‌های WG (`:347-444`)، QR/دانلود/ریبیلد/انتقال/حذف (`:421-434`) با `onclick=confirm` (`:432`).

**الگوی مشترک ادمین:** هدر صفحه + دکمه CTA → جعبه فیلتر → جدول `text-right text-xs` → pagination → مودال/دراور. flash به‌صورت inline؛ toast جدیدتر با `$this->dispatch('toast', ...)`. هیچ کامپوننت Table عمومی وجود ندارد.

---

## ۴. رابط نماینده (Reseller)

| صفحه | کامپوننت | route | نکته |
|---|---|---|---|
| داشبورد | `Agent\Dashboard` | `reseller.dashboard` | `ManagesDashboardFilters` + `DashboardScope::forReseller` (`:42-45`) |
| اکانت‌ها | `Agent\AccountManager` | `reseller.accounts.index` | KPI + فیلتر quick/advanced + جدول/کارت |
| صدور اکانت | `Agent\AccountCreate` | `reseller.accounts.create` | ویزارد مشترک با trait؛ بدون V2Ray |
| جزئیات اکانت | `Agent\AccountDetail` | `reseller.accounts.show` | تب‌ها + QR/دانلود WG + کپی `subscription_url` (`account-detail.blade.php:432-433`) |
| مشتریان | `Agent\CustomerManager` | `reseller.customers` | CRUD + pagination |
| سفارش‌ها | `Agent\AgentOrdersManager` | `reseller.store.orders` | فقط `agent_id` خود |
| کیف پول/مالی | `Agent\FinancialManager` | `reseller.financial` | تب‌های my_wallet/sub_agents + رسید + انتقال |
| زیرنمایندگان | `Agent\SubAgentManager` | `reseller.sub-agents` | `User::where('creator', Auth::id())` |
| تنظیمات/پروفایل | `AgentSettingsManager`, `ProfileSettings` | `reseller.settings`, `reseller.profile.show` | فروشگاه/دامنه/بانک/نشست‌ها |

**الگوی مالکیت (مهم):**
- `Agent\AccountManager::getAllowedIds()` = `[self] + direct children + grand-children` (`/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Agent/AccountManager.php:104-110`) و همه queryها از `buildQuery()` با `whereIn('creator', ...)` رد می‌شوند (`:112-114`). حتی KPIها هم با همان `allowedIds` (`:151-168`).
- عملیات تک‌ردیفی: `$this->buildQuery()->whereKey($id)->firstOrFail()` (`:51`, `:86`) — یعنی دسترسی با query محدود می‌شود، نه چک دستی.
- `Agent\AccountCreate`: مشتری فقط `where('creator', $agent->id)` (`:190`, `:334-339`)؛ موجودی قبل از صدور چک می‌شود (`:165-173`)؛ گروه‌های مخفی (`agent_hidden_groups`) حذف می‌شوند (`:306`, `:312-314`).
- سفارش‌ها: `StoreOrder::where('agent_id', Auth::id())` (`AgentOrdersManager.php:137`) و `abort_unless(role agent/sub_agent)` (`:45`).
- مالی: `TopupRequest::where('user_id', auth()->id())` (`FinancialManager.php:52`)؛ انتقال به زیرنماینده با `User::where('creator', $agent->id)` (`:264`, `:324`).
- `Agent\UserDetails::mount` هم `allowedCreators` را از خود/زیرمجموعه می‌سازد (`:38-44`).

**UI:** layout نماینده از layout ادمین جدا و از نظر بصری تیره‌تر/متراکم‌تر است (`agent.blade.php:23`, `:42`). لیست‌ها همزمان «جدول دسکتاپ» و «کارت موبایل» دارند (جدول `agent/account-manager.blade.php:135`، کارت‌ها `:292-294`) و فیلترها با `wire:click="$set(...)"` + chipهای فعال.

---

## ۵. رابط مشتری

| صفحه | کامپوننت | route | توضیح |
|---|---|---|---|
| خانه/سرویس‌ها | `Customer\Dashboard` | `customer.dashboard`, `customer.services` | یک کامپوننت، دو view (`$view = home|services`) |
| تمدید/مدیریت | `Shared\RenewServicePage` | `customer.services.renew` | مشترک با ادمین/نماینده، layout بر اساس نقش |
| حساب کاربری | `Customer\Account` | `customer.account` | تغییر رمز با نرخ‌محدودسازی |
| سفارش‌ها | `Customer\MyOrders` | `customer.orders` | لیست + رسید + وضعیت پرداخت بانکی |
| کیف پول | `Customer\Wallet` | `customer.wallet` | شارژ خودکار بانکی + بونوس |
| پشتیبانی | `User\SupportCenter` | `support.index` | مشترک همه نقش‌ها، layout داینامیک |
| دانلود/راهنما/فروشگاه | `DownloadLibrary`, `ConnectionGuide`, `Store\Storefront` | `downloads.index`, `tutorials.index`, `store.index` | عمومی/مشتری |

**ساختار داشبورد مشتری:**
- `mount()` نمای صفحه را از route انتخاب می‌کند (`Customer/Dashboard.php:60-63`).
- مالکیت: `ownedAccount()` = `Auth::user()->vpnAccounts()->whereKey($id)->firstOrFail()` (`:77-81`) و همه اکشن‌ها (تغییر رمز، تمدید، آموزش) از آن رد می‌شوند (`:86-208`).
- داده‌ها: `vpnAccounts()->with('group')`، سپس `WireGuardUsers::whereIn('user_id', ...)->keyBy('user_id')` (`:473-490`)؛ محاسبه مصرف/انقضا/سلامت (`:267-347`)، هشدارهای هوشمند (`:378-431`).
- فیلتر سرویس‌ها شامل `v2ray` است (`:67-68`, `:514-522`) و چیپ «V2Ray» در blade (`customer/dashboard.blade.php:288`).
- **نمایش کانفیگ امروز:** برای WG دکمه «کانفیگ» → `asset('configs/{profile}.conf')` و «QR» → `asset('configs/{profile}.png')` (`dashboard.blade.php:504-513`). برای هر سرویس غیر-WG، `subscription_url` (accessor همیشه لینک صفحه عمومی `/sub/{hash}` را برمی‌گرداند، `app/Models/Accounts.php:120-123`) دکمه «کپی لینک» می‌گیرد (`:514-521`).
- تغییر رمز اکانت از پنل مشتری: `openChangePasswordModal` → `ownedAccount` → `update` (`:124-163`) — توجه: رمز به‌صورت plain ذخیره می‌شود (`:155-157`).

**RenewServicePage:** `mount` دسترسی را با `AccountAccessService::assertCanManage` چک می‌کند (`Shared/RenewServicePage.php:43-48`)، layout را از نقش می‌سازد (`:96-103`)، پروتکل/نوع پلن/گروه را از `RenewalService` می‌گیرد (`:188-249`)، quote/execute با `request_token` و تأیید migration (`:283-343`). دکمه بازگشت بر اساس نقش (`:105-112`).

**پشتیبانی:** `SupportCenter` از `SupportTicket::visibleTo($user)` استفاده می‌کند (`:288-300`) و layout را با نقش انتخاب می‌کند (`:307-328`) — الگوی خوب برای صفحه مشترک V2Ray (اگر لازم شد).

---

## ۶. Shared، Concerns و Store

### ۶.۱ `App\Livewire\Concerns`
- **`ManagesAccountCreation`** (`/Users/mac/PhpstormProjects/cmorgh-app/app/Livewire/Concerns/ManagesAccountCreation.php`, ۹۳۰ خط): قلب ویزارد. `protocolDefinitions()` با گیت `CREATE_*` و شرط «پلن v2ray وجود دارد» (`:55-94`)؛ `v2rayPlansExist()` بر اساس نام گروه (`:96-107`)؛ `protocolMeta()` (`:109-151`)؛ `scopePlansForProtocol()` → `forServiceGroup` (`:154-157`)؛ `planFacts/planCards/serverCards/customerOptions` (`:160-333`)؛ ماشین وضعیت ۴ مرحله (`:366-405`)؛ `progressData` (`:416-438`)؛ ناوبری مرحله (`:440-598`)؛ `buildResultAccount` (`:802-840`)؛ `failWithException` با پیام فارسی و جزئیات فنی (`:876-902`).
- **`ManagesDashboardFilters`** (`.../ManagesDashboardFilters.php`, ۷۷ خط): `#[Url] period/from/to` (`:17-27`)، `setPeriod` (`:32-36`)، `applyCustomRange` با `Period::custom` (`:38-54`)، `refresh` با toast (`:56-67`).

### ۶.۲ `app/Livewire/Shared`
- `NotificationBell` (`Shared/NotificationBell.php`): `UserNotification::visibleTo(auth()->user())`، خواندن مستقیم/گروهی، حداکثر ۱۲ مورد، بدون جدول → empty (`:22-44`). در header ادمین (`header.blade.php:22`)، agent (`agent.blade.php:165`) و customer (`customer.blade.php:148`) استفاده می‌شود.
- `RenewServicePage` (بخش ۵).

### ۶.۳ `app/Livewire/Store`
- **`Storefront`** (`Store/Storefront.php`): تشخیص فروشنده از دامنه یا `parentAgent` (`:30-54`)، انتخاب پلن با گارد `agent_hidden_groups` (`:66-72`)، quote با `StoreCheckoutService` (`:74-83`)، کوپن (`:85-94`)، `submitOrder` با `checkoutKey` idempotent و آپلود رسید (`:103-123`)، وضعیت سفارش (`:125-137`)، `resetWizard` (`:139-143`).
- ویو: `resources/views/livewire/store/storefront.blade.php` — استپر ۳ مرحله‌ای (`:56-97`)، حالت موفقیت + کارت اعتبارنامه (`:99-153`)، مرحله ۱ با تب `all|wireguard|l2tp_openvpn` (`:156-175`)، مرحله ۲ مشخصات (`:272`)، مرحله ۳ پرداخت wallet/receipt (`:365-481`)، مرحله ۴ وضعیت سفارش (`:487`).
  - **نکته V2Ray:** تب V2Ray در فروشگاه وجود ندارد؛ فیلتر فقط WG و L2TP/OpenVPN است (`Storefront.php:151-153`, `storefront.blade.php:163-174`).
- **`PackageList`** (`Store/PackageList.php`): نسخه قدیمی‌تر انتخاب پکیج؛ در route نیست و فقط در لندینگ `welcome.blade.php:67` استفاده می‌شود؛ `mount()` آن خالی/کامنت است (`:28-32`).
- partialهای `store/payment-methods.blade.php` و `store/bank-order-status.blade.php` داخل storefront و my-orders include می‌شوند (`storefront.blade.php:397`, `:488`؛ `customer/my-orders.blade.php:2`).

### ۶.۴ نبود trait جدول/فیلتر
هیچ trait عمومی برای جستجو، فیلتر تاریخ، انتخاب گروهی یا ستون‌ها وجود ندارد. الگوی واقعی: تکرار `WithPagination` + propertyهای فیلتر + `updatedX(){ resetPage(); }` + `getXQuery()` در هر کامپوننت. برای V2Ray همین الگو را کپی کنید یا (بهتر) یک trait جدید بسازید و در سند بعدی تثبیت کنید.

---

## ۷. سیستم استایل، RTL، دارک‌مود و JS

- **Tailwind v4 (CSS-first):** `package.json:10,14` (`^4.3.3`)؛ `vite.config.js:6-12` (`laravel` + `@tailwindcss/vite`)؛ **هیچ `tailwind.config.js` وجود ندارد** — توکن‌ها در CSS.
- **ورودی CSS:** `resources/css/app.css:1-7` شش فایل را import می‌کند: `commerce`, `account-create`, `admin-sidebar`, `dashboard`, `mobile-navigation`, `support-chat`. `@source` برای blade/js (`:26-28`).
- **توکن‌ها:** `@theme` در `app.css:30-55` — `--font-sans: IRANSans`، مقیاس `brand-50..950` (`#3b82f6` پایه) و بازتعریف `zinc-*` روی پالت آبی-خاکستری پنل (`zinc-950=#080f1d`, `zinc-900=#111c2e`, `zinc-800=#243247`).
- **سطح‌ها:** `:root` در `app.css:57-64`: `--surface-canvas #080f1d`, `--surface-panel #111c2e`, `--surface-raised #17253a`, `--surface-border #243247`. همان مقادیر در `UI_REDESIGN.md:5-7` تثبیت شده.
- **فونت:** فقط `IRANSans` محلی، دو weight (`app.css:11-24`)؛ «Dana» و «Vazirmatn» در پروژه وجود ندارند (grep خالی).
- **RTL:** همه layoutها `lang="fa" dir="rtl"`؛ CSS از logical properties (`inset-inline-start/end`, `margin-inline`, `border-inline-start`) استفاده می‌کند (`app.css:102-111`, `dashboard.css:49`, `commerce.css:96-98`).
- **دارک‌مود:** `@custom-variant dark` (`app.css:8`)، اما در عمل همه layoutها `class="dark"` روی `<html>` دارند (admin:2، agent:2، customer:2، public:2، site-shell:12) → دارک اجباری است؛ حالت روشن عملاً فعال نیست.
- **اجزای آماده (کلاس‌ها):**
  - `ui-*`: `app.css:83-119` — `ui-shell`, `ui-container`, `ui-header`, `ui-brand`, `ui-button`, `ui-icon-button`, `ui-nav-link`, `ui-card`, `ui-section-title`, `ui-skip-link`, `ui-toast*`, `ui-content table/th/tr`.
  - `commerce-*`: `resources/css/commerce.css:1-153` — `commerce-page/panel/body/heading`, `commerce-form-layout/summary`, `commerce-input`, `commerce-button*`, `commerce-badge*`, `commerce-alert*`, `commerce-table`, `commerce-empty`, `commerce-steps/step`, `commerce-bank-card`, `commerce-calendar*`.
  - `acct-*`: `resources/css/account-create.css` — کل ویزارد/کارت پروتکل/پلن/مودال/نتیجه (`acct-step`, `acct-protocol`, `acct-plan`, `acct-modal`, `acct-copy-field`, `acct-result-*`).
  - `dash-*`: `resources/css/dashboard.css` — `dash-header`, `dash-kpi*`, `dash-panel*`, `dash-grid*`, `dash-chip`, `dash-pill*`, `dash-empty`, `dash-table`, `dash-feed*`, `dash-chart*` (`:7-20` توکن‌های داخلی).
  - `m-*`: `resources/css/mobile-navigation.css` — `m-bottom-nav`, `m-nav-item`, `m-nav-badge`, `m-sheet-*`, `m-quick-*`.
  - `tg-*`: `resources/css/support-chat.css` — کل UI تیکت/چت (sidebar, bubble, composer, wizard, modal).
  - آیکون‌ها: `resources/views/components/ui/icon.blade.php:3-47` — `wallet, calendar, ticket, gift, check, shield, arrow, copy, clock, users, plus, alert, server, globe, lock, key, chevron, close, download, eye, eye-off, search, sliders, wifi, zap, refresh, external, qr, home, grid, bag, headset, user, card, receipt, chart, settings, logout, activity, layers, book, bell, sparkles`. برای V2Ray در `protocolDefinitions` آیکون `zap` استفاده شده (`ManagesAccountCreation.php:85`).
- **JS:** `resources/js/app.js:1-5` → `bootstrap` (axios), `ui`, `jalali-calendar`, `dashboard-charts`, `mobile-navigation`. Alpine توسط Livewire 4 ارائه می‌شود؛ پلاگین `@ryangjchandler/alpine-clipboard` در `package.json:18` هست ولی import مستقیمی در `resources/js` ندارد.
  - `ui.js:2-43` toast (`window.showToast`, شنونده `toast`)، `:45-68` `copyToClipboard` با fallback `execCommand`.
  - `jalali-calendar.js:45-65` Alpine data `jalaliPicker` + `window.jalaliPicker`؛ `components/ui/jalali-datetime.blade.php` مصرف‌کننده.
  - `mobile-navigation.js:25-107` شیت موبایل (drag, focus, Escape) و `:109-155` آگاهی از کیبورد.
- **نمودار:** Chart.js **۴.۵.۱** به‌صورت فایل محلی `public/js/chart.js` (هدر فایل) و تگ دستی در layoutهای ادمین/نماینده (`admin.blade.php:46`, `agent.blade.php:223`). هیچ dependency npm برای chart وجود ندارد. رندر با `dashboard-charts.js:171-218` از `[data-dash-charts]` و `<canvas data-dash-chart>`؛ کامپوننت `components/dashboard/chart.blade.php` و `panel/kpi/status/empty`.
- **QR Code:** کتابخانه PHP نیست؛ `qrencode` روی سرور: `app/Services/WireguardService.php:602-633` فایل `.conf` می‌سازد و سپس `exec('qrencode -t png -o ... -r ...')` (`:632`). خروجی در `public/configs/{profile}.conf|.png` (۱۰۸ فایل فعلی، `public/configs/`؛ در `.gitignore:33`). UI فقط `asset('configs/...')` را لینک می‌کند.

---

## ۸. الگوهای تکراری UI (با snippet)

**۱) Status badge / pill**
- `components/dashboard/status.blade.php:1-5`: `<span class="dash-pill dash-pill--{{tone}}"><i class="dash-dot"></i>{{label}}</span>`؛ toneها: `success|warning|danger|muted|info` (`dashboard.css`).
- سفارش: `components/ui/order-status.blade.php:1` + `StoreOrder::getStatusLabelAttribute/getStatusBadgeClassAttribute` (`app/Models/StoreOrder.php:26-50`) → `commerce-badge-success|warning|muted`.
- در جدول اکانت: badge آنلاین/آفلاین دستی (`admin/account-manager.blade.php:248-254`).

**۲) Copy to clipboard**
- استاندارد جدید: `<x-account-creation.copy-button :value="$v" label="..." />` (`components/account-creation/copy-button.blade.php:1-9`) → `window.copyToClipboard` + toast.
- الگوی قدیمی‌تر Alpine inline: `x-data="{ copied:false }" @click="navigator.clipboard.writeText(...)"` (`customer/dashboard.blade.php:378-383`, `:515-521`). برای ماژول جدید از `copy-button` استفاده کنید.

**۳) تاریخ شمسی**
- سمت PHP: `Jalalian::forge($date)->format('Y/m/d H:i')` (`admin/account-details.blade.php:222`؛ `admin/account-manager.blade.php:309`)، `jdate($date)->format('Y/m/d')` (`customer/dashboard.blade.php:421`)، helper `recon_jalali()` (`app/Helper/Helper.php:26-37`).
- فرم: `<x-ui.jalali-datetime model="customFrom" label="..." />` (`components/ui/jalali-datetime.blade.php`).

**۴) پول**
همیشه `number_format($amount)` + «تومان»: `account-create.php:508-515`، `agent.blade.php:160`، `customer/account.blade.php:20`. مدل: `User::getFormattedBalanceAttribute()` → `number_format($this->balance).' تومان'` (انتهای `app/Models/User.php`). اعداد فارسی در JS با `Intl.NumberFormat('fa-IR')` (`dashboard-charts.js:8`).

**۵) Empty state**
- جدول: `@forelse ... @empty <tr><td colspan=...>...</td></tr> @endforelse` (`admin/account-manager.blade.php:345-347`).
- داشبورد: `<x-dashboard.empty title=... icon=... />` یا `dash-empty` (`components/dashboard/empty.blade.php:1-11`).
- فروشگاه: `commerce-empty` (`commerce.css:90-93`).

**۶) Toast**
- Markup: `layouts/partials/ui-feedback.blade.php:1` (`#ui-toast-region` با `aria-live=polite`).
- PHP: `$this->dispatch('toast', type: 'success', title: '...', message: '...')` (`Shared/RenewServicePage.php:342`؛ `Admin/AccountDetails.php:374`).
- JS: `window.showToast` و listener روی رویداد `toast` (`resources/js/ui.js:13-76`).
- هم‌زیستی با flash: ۱۶ فایل `session()->flash('message'|'success'|'error')` + ۱۳ ویو با alert inline. برای صفحه جدید **هر دو** را بدهید (flash برای reload، toast برای اکشن Livewire).

**۷) تأیید عملیات**
- مدرن: `wire:confirm="..."` (۱۹ فایل؛ مثلاً `admin/admin-payment-methods.blade.php:62`, `admin/system-monitor.blade.php:105`).
- قدیمی: `onclick="confirm(...)"` (۱۲ فایل؛ `admin/account-manager.blade.php:200`, `admin/account-details.blade.php:432`).
- مودال سفارشی: `acct-modal` (`account-create.css`) با focus trap دستی (`result-modal.blade.php:13-17`).

**۸) Loading/Disabled**
`wire:loading.attr="disabled"` + `wire:target` (`admin/account-details.blade.php:33-35`)، overlay `wire:loading` روی جدول (`agent/account-manager.blade.php:153-155`)، `wire:loading.class="dash-loading"` (`admin/dashboard.blade.php:14`).

**۹) دسترس‌پذیری**
`ui-skip-link` + `<main id="main-content" tabindex="-1">` (همه layoutها)، `aria-current="page"` در منو، `aria-live` برای toast، حداقل ۴۴px برای دکمه/ورودی (`app.css:91,95,116`)، `prefers-reduced-motion` (`app.css:199-202`).

**۱۰) الگوی جدول پیشنهادی برای کپی**
```blade
<div class="bg-zinc-900/40 border border-zinc-800/80 rounded-2xl overflow-hidden">
  <div class="overflow-x-auto"><table class="w-full text-right text-xs">
    <thead class="bg-zinc-950/80 text-zinc-400 border-b border-zinc-800/80">...</thead>
    <tbody class="divide-y divide-zinc-800/50">@forelse($rows as $row) ... @empty
      <tr><td colspan="6" class="p-12 text-center text-zinc-500">داده‌ای نیست.</td></tr>
    @endforelse</tbody>
  </table></div>
  <div class="p-4 border-t border-zinc-800/60">{{ $rows->links() }}</div>
</div>
```

---

## ۹. اپ موبایل و قواعد افشای کانفیگ/لینک

- **`app/Mobile` فقط ناوبری پنل است** (`MobileNavigation.php`, `MobileNavigationBadges.php`)؛ کد اندروید در این ریپو نیست (پوشه `.android-dev` فقط SDK/Gradle cache است، بدون سورس اپ). API اندروید در `app/Http/Controllers/Mobile/*` و `routes/api.php:24-32` است.
- **توکن موبایل:** `App\Utility\Tokens` + جدول `mobile_tokens` (`MobileToken`)؛ توکن حساب را مشخص می‌کند، نه کاربر پنل.
- **اندپوینت WireGuard:** `POST /api/mobile/wireguard-config` (`routes/api.php:30-32`, throttle 10/min) → `Mobile/WireGuardConfigController::__invoke` (`:28-120`). قرارداد امنیتی در docblock (`:18-25`): فقط peer خود حساب، حساب باید WG باشد، `is_enabled`، منقضی نشده، داخل سهمیه؛ کلید خصوصی log نمی‌شود؛ پاسخ `Cache-Control: no-store, no-cache, must-revalidate, private` (`:117-120`)؛ خطاها 401/403/404/409/503 (`:37-88`).
- **ورود موبایل:** `Mobile/AuthController::sign_in` (`:66-184`) توکن + `panel_link` + `protocolPayload` (`:35-43`) برمی‌گرداند و `wireguard_config` جداگانه است. `is_valid_token` (`:223-344`) همان قرارداد را تکرار می‌کند.
- **API دسکتاپ:** `app/Http/Resources/Pc/AccountsResource.php:20-55` فیلد `wireguard_config` را فقط برای `service_group==='wireguard'` با خواندن مستقیم فایل `public/configs/{profile}.conf` پر می‌کند (`:62-74`). برای V2Ray هیچ فیلدی ندارد (فقط `type: v2ray` نرمال می‌شود، `:163-177`).
- **تشخیص پروتکل:** `App\Services\Mobile\AccountProtocolResolver` فقط `WIREGUARD`, `L2TP_CISCO`, `OTHER` دارد (`:16-53`)؛ هیچ `TYPE_V2RAY`/`supportedProtocols(v2ray)` وجود ندارد → امروز V2Ray به‌عنوان `OTHER` با `['SSTP']` گزارش می‌شود. **این باید قبل از افزودن لینک اشتراک اصلاح شود.**
- **صفحه عمومی `/sub/{hash}`:** `routes/web.php:16` (throttle 60/min) → `User\PublicAccountView`؛ جستجو با `public_token` (ستون `string(64)` unique — migration `2026_12_05_000011_add_public_token_to_accounts.php:17`؛ تولید با `bin2hex(random_bytes(20))` در `:29`) و fallback md5 (`PublicAccountView.php:27-33`). صفحه فقط WG را QR/دانلود می‌کند (`public-account-view.blade.php:98-156`)؛ V2Ray شاخه‌ای ندارد.
- **قاعده افشا که باید برای V2Ray تکرار شود:** (۱) URL غیرقابل‌حدس متصل به اکانت (مثل `public_token`)، (۲) throttle، (۳) بررسی `is_enabled` + انقضا + سهمیه، (۴) فقط دارنده/مالک، (۵) `no-store`، (۶) عدم لاگ کردن secret، (۷) فایل خام در مسیر عمومی قرار نگیرد. **هشدار:** WG فعلی فایل `.conf/.png` را در `public/configs/` می‌گذارد که با نام فایل تصادفی ولی بدون auth قابل دریافت است (`download-wg` هم عمومی است، `web.php:38-59`). برای V2Ray فایل subscription را در `public/` نگذارید؛ از route توکن‌دار + رندر در حافظه استفاده کنید.

---

## ۱۰. تست‌های Livewire — قراردادها

- ۱۲ فایل `Livewire::test` در `tests/Feature`: `AccountCreationRedesignTest`, `AccountLifecycleTest`, `AgentAccountCreateTest`, `BankPaymentsTest`, `DashboardRedesignTest`, `DownloadCenterTest`, `MobileNavigationTest`, `PromotionsCheckoutTest`, `ReconciliationLivewireTest`, `ReconciliationSettingsTest`, `RenewalFlowTest`, `SupportManagerChatTest`.
- **دو سبک fixture:** (الف) `Schema::create(...)` دستی + `:memory:` — `AccountCreationRedesignTest.php:31-167`, `MobileNavigationTest.php:200-277`, `DashboardRedesignTest.php:31-...`; (ب) `RefreshDatabase` + migration — `MobileWireGuardConfigTest.php:14-16`, `WireGuardKeyAuditTest`, `Telegram*Test`.
- `phpunit.xml:26-28`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`.
- الگوی ساخت کاربر/اکانت/پلن/سرور به‌صورت helper در `setUp` (`AccountCreationRedesignTest.php:121-177`, `MobileWireGuardConfigTest.php:18-64`).
- تست UI با `assertSee/assertDontSee/assertSet/assertHasErrors/assertHasNoErrors` و گاهی `instance()->render()->getData()` برای داده ویو (`AccountCreationRedesignTest.php:234-242`, `:470-479`).
- تست layout/برند/توست: `UiPresentationTest.php:60-91` (یک `ui-toast-region` در هر layout، RTL، `main-content`).
- تست منو: `AdminSidebarTest.php:11-23` (فقط یک `aria-current`، وجود آیتم‌ها) و `MobileNavigationTest.php:30-50` (لیبل/آیکون هر نقش).
- تست endpoint کانفیگ: `MobileWireGuardConfigTest.php:81-159` (مالکیت، عدم اشتراک کلید، رد L2TP/غیرفعال/منقضی/بدون peer).
- تست JS: `node --test tests/js/ui.test.mjs` و `jalali-calendar.test.mjs`.
- دستورهای متداول: `php artisan test --filter=AccountCreationRedesignTest`, `npm run build`, `php artisan view:cache`.

**قالب تست پیشنهادی برای صفحه V2Ray:** `Livewire::test(Admin\V2RayManager::class)->set(...)->call(...)->assertSee(...)`؛ برای endpoint اشتراک: `postJson(route('...'), ['token'=>...])->assertOk()->assertHeader('Cache-Control')` + تست حساب غیرمالک/غیرفعال/منقضی/پروتکل اشتباه.

---

## ۱۱. قواعد الزامی برای ماژول جدید V2Ray (چک‌لیست اجرایی)

1. **کلاس‌ها:** `App\Livewire\Admin\V2RayManager` (لیست/جزئیات)، `V2RayAccountCreate` (اگر جریان جدا لازم است) با `#[Title('...')]` و `#[Layout('layouts.admin')]`؛ برای نماینده `App\Livewire\Agent\...` با `layouts.agent`؛ صفحه مشترک تحویل را در `App\Livewire\Shared\...` با انتخاب layout بر اساس نقش (الگوی `RenewServicePage::layoutName()` و `SupportCenter.php:307-328`) بسازید.
2. **Route:** داخل `Route::middleware(['auth','is_admin'])->prefix('admin')->name('admin.')` → `Route::get('/v2ray', ...)->name('v2ray.index')`، `.../v2ray/{id}` → `v2ray.show`؛ برای مشتری داخل `auth,is_customer` و `customer.` (الگوی `web.php:81-97`). **هیچ route جدید خارج از گروه نقش‌محور نسازید.**
3. **منو:** آیتم جدید در `$adminMenuGroups` (`layouts/partials/admin/sidebar.blade.php:8-57`) با `match` دقیق + در `MobileNavigation::admin()['more']['groups']` (و `quickActions` اگر پرتکرار است). برای مشتری: آیتم در `layouts/customer.blade.php` (دسکتاپ + موبایل) + `MobileNavigation::customer()`. هیچ منویی در config نیست.
4. **Permission:** middleware کافی نیست؛ داخل `mount()/boot()` هم `abort_unless(in_array(auth()->user()->role, [...], true), 403)` بگذارید (الگوی `Admin/Dashboard.php:27`, `Agent/Dashboard.php:27`, `Customer/Account.php:21-24`). اگر عملیات حساس است، Gate تعریف کنید (الگوی `radius.*` در `AppServiceProvider.php:69-72`).
5. **مالکیت:** هرگز `findOrFail($id)` خام برای نماینده/مشتری نزنید. برای نماینده `whereIn('creator', $this->allowedIds())` (الگوی `Agent/AccountManager.php:104-114`)؛ برای مشتری `auth()->user()->vpnAccounts()->whereKey($id)` (الگوی `Customer/Dashboard.php:77-81`) یا `AccountAccessService::assertCanManage` (`Shared/RenewServicePage.php:47`).
6. **جدول:** `use WithPagination` + propertyهای `search/filterStatus/perPage` + `updatedX(){ $this->resetPage(); }` + `getXQuery()` + `->paginate($perPage)`; از مارک‌آپ جدول `admin/account-manager.blade.php:210-355` و pagination `{{ $rows->links() }}` استفاده کنید. برای موبایل، کارت‌های جدا زیر `md:hidden` (الگوی `agent/account-manager.blade.php:292-294`، `cleanup-center.blade.php:97`).
7. **فرم:** `<form wire:submit.prevent="save" novalidate>` + `@error('field')` inline + `wire:loading.attr="disabled"`; برای فیلد تاریخ از `<x-ui.jalali-datetime>`؛ برای پروتکل از کارت‌های `acct-protocol` (یا selector مشابه) با `aria-pressed` استفاده کنید.
8. **تأیید:** از `wire:confirm="..."` برای حذف/غیرفعال‌سازی استفاده کنید (نه `onclick=confirm`). برای جریان چندمرحله‌ای، مودال `acct-modal` + `role="dialog" aria-modal="true"` (الگوی `components/account-creation/result-modal.blade.php:13-17`).
9. **پیام‌ها:** بعد از عملیات موفق `$this->dispatch('toast', type:'success', title:'...', message:'...')` و علاوه بر آن `session()->flash('message', '...')`؛ در ویو هم بلوک `session('message')/('error')` بگذارید (الگوی `account-manager.blade.php:15-20`).
10. **لینک اشتراک/QR:** منبع داده را از `accounts.v2ray_config_uri` / `uuid_v2ray` / `remark_v2ray` / `protocol_v2ray` بخوانید (این ستون‌ها از قبل در `database/migrations/2026_01_01_000000_create_legacy_tables.php:20-21,34-38` هستند). URL را با توکن غیرقابل‌حدس (مثل `public_token`) بسازید، throttle بگذارید، وضعیت/انقضا/سهمیه را چک کنید و پاسخ را `no-store` کنید. **فایل خام را در `public/configs` ننویسید.** برای QR می‌توانید همان `qrencode` را در یک مسیر موقت/خصوصی استفاده کنید یا QR را سمت کلاینت با کتابخانه JS بسازید (امروز کتابخانه JS برای QR وجود ندارد).
11. **نمایش در پنل‌ها:** در `Customer/Dashboard` شاخه `service_group === 'v2ray'` اضافه کنید: دکمه «کپی لینک اشتراک»، «QR»، «دریافت کانفیگ» — دقیقاً هم‌راستا با شاخه WG (`customer/dashboard.blade.php:504-521`). در `Admin/AccountDetails` یک تب/باکس `v2ray` (کنار `wg_configs`، `:181-193`) اضافه کنید. در `public-account-view.blade.php` شاخه V2Ray (کنار `:98-156`).
12. **اپ موبایل:** `AccountProtocolResolver` را با `TYPE_V2RAY` و `supportedProtocols()` گسترش دهید؛ یک endpoint توکن‌دار مثل `POST /api/mobile/v2ray-subscription` با همان قرارداد `WireGuardConfigController` بسازید (توکن → حساب → فعال/منقضی/سهمیه → لینک خودِ حساب، `no-store`، throttle). `Pc/AccountsResource` هم باید برای V2Ray فیلد `subscription_url`/`config_uri` برگرداند.
13. **تست:** یک `tests/Feature/V2RayManagerTest.php` با `Schema::create` دستی (`accounts` + `nas` + `groups` + `users`) و `Livewire::test(...)`؛ یک `tests/Feature/MobileV2RaySubscriptionTest.php` با `RefreshDatabase` و همان assertionهای `MobileWireGuardConfigTest`. حتماً تست «حساب دیگر نبیند»، «غیرفعال/منقضی ۴۰۳»، «پروتکل اشتباه ۴۰۳» و «هدر no-store».
14. **استایل:** از کلاس‌های موجود استفاده کنید — `ui-*` برای پوسته، `commerce-*` برای فرم/جدول/دکمه، `acct-*` برای ویزارد، `dash-*` برای کارت/نمودار. رنگ برند `brand-*` و سطوح `zinc-900/800`؛ فونت `IRANSans`؛ RTL با logical properties. فایل CSS جدید فقط اگر واقعاً لازم بود (`resources/css/app.css` را import کنید) و از `@layer components` استفاده کنید.
15. **منوی موبایل:** بعد از افزودن route، `MobileNavigation` و `MobileNavigationBadges` را هم به‌روز کنید؛ `MobileNavigationTest` لیبل‌های هر نقش را assert می‌کند (`tests/Feature/MobileNavigationTest.php:30-50`).

---

## ۱۲. ریسک‌ها/بدهی‌های مرتبط که ماژول V2Ray باید دور بزند

- **ناهماهنگی تأیید:** `onclick=confirm` در ۱۲ فایل در برابر `wire:confirm` در ۱۹ فایل؛ برای کد جدید فقط `wire:confirm`.
- **عدم کنترل مجوز در منو:** sidebar ادمین همه گروه‌ها را به `manager` هم نشان می‌دهد؛ برای V2Ray اگر عملیات مدیریتی حساس است، در کامپوننت گیت بگذارید.
- **افشای فایل عمومی:** `public/configs/*.conf|png` بدون auth قابل دانلود است (`web.php:38-59` و `asset('configs/...')`)؛ برای V2Ray تکرار نکنید.
- **رمز plain:** `accounts.password` بدون cast/hash ذخیره و در UI نمایش داده می‌شود (`customer/dashboard.blade.php:392`، `admin/account-manager.blade.php:383`)؛ در ماژول جدید از نمایش/کپی secret با تأیید صریح استفاده کنید.
- **V2Ray backend استاب:** `VpnManagerService::toggleV2Ray` همیشه `true` برمی‌گرداند (`:106-110`) و `rechargeV2Ray` خالی است (`:345-353`) → UI موفقیت دروغین نشان می‌دهد. تا اتصال واقعی، دکمه‌های V2Ray را غیرفعال یا با هشدار نشان دهید.
- **موبایل نمی‌تواند V2Ray را تشخیص دهد:** `AccountProtocolResolver` (`:20-53`) و `AccountsResource` (`:20-55`) فقط WG/L2TP را می‌شناسند.
- **گیت ناقص تشخیص پلن:** `ManagesAccountCreation::v2rayPlansExist()` فقط `%v2ray%`/`%V2ray%` را می‌بیند (`:96-107`)، در حالی که `Group::applyLegacyNameFilter` `%V2Ray%`/`%xray%` را هم می‌پذیرد (`app/Models/Group.php:299-309`) → ممکن است کارت V2Ray با وجود پلن معتبر پنهان بماند.
- **اختلاف پیش‌فرض گیت:** trait پیش‌فرض `CREATE_V2_ACCOUNT` را `1` می‌گیرد (`ManagesAccountCreation.php:81`) ولی `SiteSettings` صفر (`app/Livewire/Admin/SiteSettings.php:44`)؛ رفتار اولیه به وجود/عدم وجود رکورد setting وابسته است.

---

*پایان سند — ۰۲ ممیزی فرانت‌اند.*