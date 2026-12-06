# داشبورد هوشمند — سند فنی

این سند منطق «داشبورد هوشمند کسب‌وکار و عملیات» را برای پنل مدیریت (میر/ادمین) و پنل نماینده مستند می‌کند: منبع داده هر عدد، فرمول KPIها، قواعد Action Center، کش و ابطال آن، محدودیت دسترسی و تست‌ها.

## مسیرها

| نقش | مسیر | کامپوننت |
| --- | --- | --- |
| مدیر / میر | `/admin` (`admin.dashboard`) | `App\Livewire\Admin\Dashboard` |
| نماینده / زیرنماینده | `/reseller` (`reseller.dashboard`) | `App\Livewire\Agent\Dashboard` |

هر دو داشبورد از یک لایه داده مشترک استفاده می‌کنند و کل رفتار فیلتر بازه در تریت `App\Livewire\Concerns\ManagesDashboardFilters` است.

## معماری

```
app/Dashboard/Period.php            ← بازه گزارش‌گیری + پنجره قبلی + باکت‌های نمودار
app/Dashboard/DashboardScope.php    ← مرز دسترسی (ادمین / داونلاین نماینده)
app/Dashboard/DashboardCache.php    ← کش + نسخه‌بندی برای ابطال فوری
app/Dashboard/PresentDates.php      ← تبدیل تاریخ‌های immutable به Carbon برای ویوها
app/Services/Dashboard/DashboardService.php        ← ورودی واحد (metrics + alerts) با کش
app/Services/Dashboard/DashboardMetricsService.php ← همه اعداد، لیست‌ها و سری‌های نمودار
app/Services/Dashboard/ActionCenterService.php     ← قواعد هشدار
app/Services/Dashboard/ServerMonitorService.php    ← پایش زنده RouterOS (CPU/RAM/Disk/Uptime)
```

ویوها:

```
resources/views/livewire/admin/dashboard.blade.php + dashboard/
resources/views/livewire/agent/dashboard.blade.php + dashboard/
resources/views/components/dashboard/*.blade.php
resources/css/dashboard.css
resources/js/dashboard-charts.js
```

## بازه زمانی

- گزینه‌ها: امروز، دیروز، ۷ روز اخیر، ۳۰ روز اخیر، ماه جاری، بازه دلخواه (شمسی).
- «بازه دلخواه» ارقام فارسی/عربی را می‌پذیرد، تاریخ معکوس را جابه‌جا می‌کند و بازه بیش از یک سال را رد می‌کند.
- «پنجره مقایسه» دقیقاً هم‌طول بازه انتخاب‌شده و بلافاصله قبل از آن است؛ درصد تغییر فقط وقتی محاسبه می‌شود که مقدار دوره قبل صفر نباشد (در غیر این صورت «—» نمایش داده می‌شود، نه ۱۰۰٪ ساختگی).
- باکت نمودار: تک‌روز → ساعتی، تا ۹۲ روز → روزانه، بیشتر → هفتگی.

## KPIها و فرمول‌ها

| KPI | فرمول (داده واقعی) |
| --- | --- |
| فروش دوره | مجموع `store_orders.price` با `status IN (paid, approved)` و تاریخ `COALESCE(paid_at, created_at)` در بازه |
| سفارش موفق | تعداد همان شرط بالا |
| میانگین ارزش سفارش | فروش دوره ÷ تعداد سفارش موفق |
| مشتری جدید | تعداد کاربران `role=customer` با `created_at` در بازه |
| اکانت فعال | `accounts.is_enabled=1 AND expired=0 AND (expire_date IS NULL OR expire_date > now)` |
| نزدیک انقضا | اکانت فعال با `expire_date` تا ۷ روز آینده |
| تیکت باز | تیکت‌های با وضعیت `new, in_progress, answered, waiting_customer` |
| شارژ کیف پول | مجموع `financial.price` با `type=plus, approved=1` در بازه (به‌صراحت «شارژ» است، نه درآمد) |
| فروش نماینده | سفارش‌های `agent_id = نماینده` با وضعیت موفق (هم‌راستا با منطق موجود پنل) |
| موجودی نماینده | `SUM(plus) - SUM(minus)` با `approved=1` |
| امانت/بدهی | `SUM(plus_amn approved=0) - SUM(minus_amn approved=1)` — با موجودی جمع نمی‌شود |
| کاربران آنلاین | `radacct` بدون `acctstoptime` و به‌روزرسانی در ۱۰ دقیقه اخیر؛ اگر آخرین رکورد قدیمی باشد «آمار نشست‌ها قدیمی است» نمایش داده می‌شود |
| سهم سیستم از فروش | سفارش‌های مستقیم (بدون نماینده) + `financial.entry_kind = agent_cost` تأییدشده |

«سود خالص» عمداً وجود ندارد چون سیستم دفتر هزینه (سرور، حقوق و ...) ندارد و ساخت آن عدد، داده ساختگی می‌ساخت.

## Action Center — قواعد

هر هشدار: کلید، عنوان، توضیح، شدت، تعداد، زمان تشخیص، لینک اقدام. هشدارها بر اساس شدت (critical → low) و سپس تعداد مرتب می‌شوند؛ هر دسته یک کارت است، نه یک ردیف به‌ازای هر رکورد.

| کلید | شرط | شدت | با رفع چه چیزی حذف می‌شود |
| --- | --- | --- | --- |
| `orders_failed` | `status=paid`, بدون اکانت، `fulfillment_state IN (failed,requires_review)` | critical | صدور موفق اکانت یا رفع خطا |
| `orders_stuck` | `status=paid`, بدون اکانت، `waiting/processing` و بیش از ۳۰ دقیقه | critical | تکمیل صف صدور |
| `orders_approved_without_account` | `status=approved` و `account_id IS NULL` | high | اتصال/صدور اکانت |
| `orders_receipt_overdue` | سفارش فیش‌دار `pending` بیش از ۱۲ ساعت | high/medium | تأیید یا رد فیش |
| `support_waiting` | `status IN (new,in_progress)`؛ اگر بیش از ۲۴ ساعت باشد high | high/medium | پاسخ یا بستن تیکت |
| `support_high_priority` | تیکت باز با `priority=high` | high | بستن/کاهش اولویت |
| `accounts_expiring_3` | اکانت فعال با انقضا تا ۳ روز | high | تمدید یا انقضا |
| `accounts_expiring_7` | ۴ تا ۷ روز (اگر ۳ روز خالی باشد) | medium | تمدید |
| `accounts_expired_enabled` | منقضی در ۷ روز اخیر ولی هنوز فعال | high | تمدید یا غیرفعال‌سازی |
| `servers_offline` | نود فعال با API که پاسخ نمی‌دهد | critical | بازگشت سرور |
| `servers_unknown` | نود فعال بدون API یا خطای احراز هویت | medium | تنظیم صحیح API |
| `servers_load` | CPU ≥ ۸۵٪ یا RAM ≥ ۹۰٪ | high | کاهش مصرف |
| `health_checks_failed` | آخرین بررسی سلامت سرویس `failed` | high | اجرای موفق بررسی |
| `infra_issues` | موارد باز `system_health_issues` (با ذکر قدمت بررسی) | medium | resolve شدن موارد |
| `payments_pending` | `financial.approved=0` از نوع واریز/امانت | high | تأیید/رد تراکنش |
| `bank_messages` | پیام بانکی `processed=0` بیش از ۳۰ دقیقه | high | تطبیق پرداخت |
| `resellers_negative` | موجودی نماینده منفی | high | شارژ |
| `resellers_low_balance` | موجودی کمتر از آستانه | medium | شارژ |
| `failed_jobs` | رکورد در `failed_jobs` | high | رفع و پاک‌سازی صف |
| `failed_backups` | پشتیبان ناموفق در ۷ روز | medium | پشتیبان موفق |

هشدارهای پنل نماینده فقط روی داده‌های خودِ نماینده اجرا می‌شوند (سفارش، موجودی، تیکت‌های خودش، اکانت‌های داونلاین).

## کش و ابطال

- کل payload (متریک + هشدارها) با کلید `dashboard:v{version}:{scope}:{period}` و TTL ۶۰ ثانیه کش می‌شود.
- `DashboardCacheObserver` روی `StoreOrder, Financial, Accounts, SupportTicket, Nas, User` نسخه را افزایش می‌دهد، بنابراین هر نوشتن مؤثر، کش را فوراً بی‌اعتبار می‌کند (throttle پیش‌فرض ۲ ثانیه برای جلوگیری از نوشتن به‌ازای هر ردیف در ایمپورت).
- دکمه «به‌روزرسانی» کش همان بازه را پاک و پایش سرور را دوباره جمع می‌کند.
- همه متریک‌ها با کوئری‌های گروه‌بندی‌شده (`GROUP BY`) محاسبه می‌شوند؛ لیست‌ها join/eager-load دارند (بدون N+1).

## پایش سرورها

- برای هر نود فعال با `mikrotik_domain` و اعتبارنامه، یک درخواست هم‌زمان به `/rest/system/resource` (Http::pool) زده می‌شود.
- خروجی: CPU، مصرف RAM، مصرف دیسک، Uptime، نسخه.
- نتیجه ۱۸۰ ثانیه کش می‌شود؛ در تست‌ها غیرفعال است.
- نود بدون API یا با خطای احراز هویت = «نامشخص» (هرگز «سالم» نمایش داده نمی‌شود).

## دسترسی

- کامپوننت ادمین در `mount()` نقش را دوباره بررسی می‌کند (`admin|manager`).
- `DashboardScope::forReseller()` فقط خود نماینده + فرزندان سطح یک و دو را برمی‌گرداند؛ همه کوئری‌ها با همان scope اجرا می‌شوند.
- تیکت‌ها با همان semantics موجود `SupportTicket::visibleTo` (ادمین همه، بقیه فقط تیکت خودشان).

## وضعیت‌های خالی/خطا/لودینگ

- نمودار بدون داده → Empty State حرفه‌ای؛
- سفارش/تیکت/اکانت خالی → پیام وضعیت سالم؛
- خطای دریافت داده → پنل خطا با دکمه تلاش دوباره (خطا در لاگ ثبت می‌شود)؛
- تغییر فیلتر/رفرش → لایه لودینگ (shimmer) روی بخش داده.

## محدودیت‌های شناخته‌شده Backend

1. فید حسابداری RADIUS از ۲۰۲۶/۰۷ متوقف شده؛ «آنلاین» با پنجره ۱۰ دقیقه محاسبه می‌شود و در صورت کهنگی برچسب هشدار می‌خورد.
2. ادغام سفارش و تراکنش بانکی/مالی مغایرت‌یاب خودکار ندارد؛ هشدارها بر اساس وضعیت‌های ذخیره‌شده است.
3. هیچ فیلد «خطای ایجاد اکانت» روی `accounts` وجود ندارد؛ خطاهای صدور از `store_orders.fulfillment_state/error` خوانده می‌شود.
4. پشتیبانی «خوانده‌شده» یا صف اختصاصی نماینده ندارد؛ مبنای «منتظر پاسخ» وضعیت تیکت است.
5. «سود خالص» و «هزینه‌ها» در سیستم ثبت نمی‌شود.
6. بررسی سلامت سرویس‌ها (`service_statuses`) فقط دستی پر می‌شود؛ اگر خالی باشد Empty State صادق نمایش داده می‌شود.

## تنظیم آستانه‌ها

همه آستانه‌ها در `config/dashboard.php` (یا ENV) قابل تغییرند: `DASHBOARD_LOW_BALANCE`، `DASHBOARD_SERVER_MONITORING`، `DASHBOARD_SERVER_TIMEOUT`، `DASHBOARD_SERVER_TTL`، `DASHBOARD_CACHE_THROTTLE`.

## تست

`tests/Feature/DashboardRedesignTest.php` شامل: بازه و مقایسه، بازه دلخواه شمسی، KPIها و ادغام پروتکل، قواعد هشدار، حالت بدون هشدار، ایزولاسیون نماینده، رندر کامپوننت ادمین/نماینده، منع دسترسی مشتری، پایش غیرفعال در تست، ابطال کش و Empty Stateها.
