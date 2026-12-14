<?php

namespace App\Support;

/**
 * Registry of operational events that can be delivered to administrators
 * over Telegram. The enum is the single source of truth for keys, labels,
 * default templates and placeholder hints; per-event state lives in the
 * telegram_notification_settings table.
 */
enum TelegramNotificationEvent: string
{
    case TicketCreated = 'ticket.created';
    case TicketReplied = 'ticket.replied';
    case TicketStatusChanged = 'ticket.status_changed';
    case TicketClosed = 'ticket.closed';

    case OrderCreated = 'order.created';
    case OrderPaid = 'order.paid';
    case OrderPaymentFailed = 'order.payment_failed';
    case OrderCancelled = 'order.cancelled';
    case OrderStatusChanged = 'order.status_changed';
    case OrderRequiresReview = 'order.requires_review';

    case PaymentTopupSucceeded = 'payment.topup_succeeded';
    case PaymentTopupFailed = 'payment.topup_failed';
    case PaymentNeedsReview = 'payment.needs_review';

    case UserRegistered = 'user.registered';
    case UserBlocked = 'user.blocked';
    case UserRoleChanged = 'user.role_changed';

    case BackupFailed = 'system.backup_failed';

    // Admin-only delivery of the real backup archive as a Telegram document.
    case BackupFile = 'system.backup_file';

    case V2RayServiceCreated = 'v2ray.service_created';
    case V2RayServiceRenewed = 'v2ray.service_renewed';
    case V2RayTrafficAdded = 'v2ray.traffic_added';
    case V2RayProvisionFailed = 'v2ray.provision_failed';
    case V2RayServiceExpiring = 'v2ray.service_expiring';
    case V2RayQuotaExhausted = 'v2ray.quota_exhausted';

    public function label(): string
    {
        return match ($this) {
            self::TicketCreated => 'تیکت جدید',
            self::TicketReplied => 'پاسخ جدید تیکت',
            self::TicketStatusChanged => 'تغییر وضعیت تیکت',
            self::TicketClosed => 'بسته شدن تیکت',
            self::OrderCreated => 'سفارش جدید',
            self::OrderPaid => 'پرداخت موفق سفارش',
            self::OrderPaymentFailed => 'پرداخت ناموفق سفارش',
            self::OrderCancelled => 'لغو سفارش',
            self::OrderStatusChanged => 'تغییر وضعیت سفارش',
            self::OrderRequiresReview => 'سفارش نیازمند بررسی',
            self::PaymentTopupSucceeded => 'شارژ کیف پول موفق',
            self::PaymentTopupFailed => 'شارژ کیف پول ناموفق',
            self::PaymentNeedsReview => 'تراکنش نیازمند بررسی',
            self::UserRegistered => 'ثبت‌نام کاربر جدید',
            self::UserBlocked => 'مسدود شدن حساب',
            self::UserRoleChanged => 'تغییر نقش کاربر',
            self::BackupFailed => 'خطای پشتیبان‌گیری',
            self::BackupFile => 'ارسال فایل پشتیبان',
            self::V2RayServiceCreated => 'ایجاد سرویس V2Ray',
            self::V2RayServiceRenewed => 'تمدید سرویس V2Ray',
            self::V2RayTrafficAdded => 'خرید ترافیک اضافه V2Ray',
            self::V2RayProvisionFailed => 'خطای ایجاد سرویس V2Ray',
            self::V2RayServiceExpiring => 'نزدیک شدن به انقضای V2Ray',
            self::V2RayQuotaExhausted => 'اتمام حجم سرویس V2Ray',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TicketCreated => 'هنگام ثبت تیکت جدید توسط مشتری یا نماینده ارسال می‌شود.',
            self::TicketReplied => 'وقتی مشتری یا نماینده پاسخ جدیدی روی تیکت ثبت می‌کند.',
            self::TicketStatusChanged => 'هر بار وضعیت یک تیکت توسط مدیر تغییر کند.',
            self::TicketClosed => 'وقتی یک تیکت بسته می‌شود.',
            self::OrderCreated => 'هنگام ثبت سفارش جدید در فروشگاه.',
            self::OrderPaid => 'پس از تأیید موفق پرداخت سفارش (کیف پول، بانکی یا فیش).',
            self::OrderPaymentFailed => 'وقتی پرداخت یا فیش سفارش رد شود.',
            self::OrderCancelled => 'وقتی سفارش لغو شود.',
            self::OrderStatusChanged => 'سایر تغییرهای وضعیت سفارش که در دسته‌های بالا نیستند.',
            self::OrderRequiresReview => 'وقتی صدور خودکار سفارش ناموفق شود یا بررسی دستی لازم باشد.',
            self::PaymentTopupSucceeded => 'پس از شارژ موفق کیف پول (به‌جز پرداخت مستقیم سفارش).',
            self::PaymentTopupFailed => 'وقتی درخواست شارژ کیف پول رد شود.',
            self::PaymentNeedsReview => 'تراکنش بانکی مبهم یا دارای خطا که تطبیق خودکار نشده است.',
            self::UserRegistered => 'هنگام ایجاد حساب مشتری یا نماینده جدید.',
            self::UserBlocked => 'وقتی حساب یک کاربر غیرفعال یا مسدود می‌شود.',
            self::UserRoleChanged => 'وقتی نقش دسترسی یک کاربر تغییر می‌کند.',
            self::BackupFailed => 'وقتی عملیات پشتیبان‌گیری خودکار ناموفق شود.',
            self::BackupFile => 'هنگام آماده شدن فایل بکاپ، خود فایل به‌صورت سند تلگرام برای گیرندگان انتخاب‌شده ارسال می‌شود. این کانال مستقل از آپلود اصلی است.',
            self::V2RayServiceCreated => 'هنگام ایجاد موفق یک سرویس V2Ray از پنل یا ربات.',
            self::V2RayServiceRenewed => 'پس از تمدید موفق یک سرویس V2Ray.',
            self::V2RayTrafficAdded => 'پس از خرید موفق ترافیک اضافه برای سرویس V2Ray.',
            self::V2RayProvisionFailed => 'وقتی ایجاد یا همگام‌سازی سرویس V2Ray ناموفق باشد.',
            self::V2RayServiceExpiring => 'برای سرویس‌های V2Ray نزدیک به تاریخ انقضا (اعلان زمان‌بندی‌شده).',
            self::V2RayQuotaExhausted => 'وقتی حجم سرویس V2Ray به پایان می‌رسد یا بسیار کم می‌شود.',
        };
    }

    public function category(): string
    {
        return match ($this) {
            self::TicketCreated, self::TicketReplied, self::TicketStatusChanged, self::TicketClosed => 'tickets',
            self::OrderCreated, self::OrderPaid, self::OrderPaymentFailed, self::OrderCancelled,
            self::OrderStatusChanged, self::OrderRequiresReview => 'orders',
            self::PaymentTopupSucceeded, self::PaymentTopupFailed, self::PaymentNeedsReview => 'payments',
            self::UserRegistered, self::UserBlocked, self::UserRoleChanged => 'users',
            self::BackupFailed => 'system',
            self::BackupFile => 'system',
            self::V2RayServiceCreated, self::V2RayServiceRenewed, self::V2RayTrafficAdded,
            self::V2RayProvisionFailed, self::V2RayServiceExpiring, self::V2RayQuotaExhausted => 'v2ray',
        };
    }

    public function categoryLabel(): string
    {
        return match ($this->category()) {
            'tickets' => 'پشتیبانی و تیکت‌ها',
            'orders' => 'فروشگاه و سفارش‌ها',
            'payments' => 'پرداخت‌ها و تراکنش‌ها',
            'users' => 'کاربران',
            'system' => 'سیستم و زیرساخت',
            'v2ray' => 'سرویس‌های V2Ray',
            default => 'سایر',
        };
    }

    public function defaultEnabled(): bool
    {
        return match ($this) {
            self::OrderStatusChanged, self::TicketStatusChanged => false,
            // Sending the full archive is opt-in: a deploy alone must not start
            // pushing database dumps over Telegram.
            self::BackupFile => false,
            default => true,
        };
    }

    /** @return array<int, string> */
    public function placeholders(): array
    {
        return match ($this) {
            self::TicketCreated => ['number', 'user', 'subject', 'priority', 'status', 'url', 'time'],
            self::TicketReplied => ['number', 'user', 'subject', 'message_excerpt', 'url', 'time'],
            self::TicketStatusChanged => ['number', 'user', 'subject', 'old_status', 'new_status', 'url', 'time'],
            self::TicketClosed => ['number', 'user', 'subject', 'url', 'time'],
            self::OrderCreated => ['order_id', 'customer', 'amount', 'payment_method', 'payment_status', 'url', 'time'],
            self::OrderPaid => ['order_id', 'customer', 'amount', 'payment_method', 'url', 'time'],
            self::OrderPaymentFailed => ['order_id', 'customer', 'amount', 'reason', 'url', 'time'],
            self::OrderCancelled => ['order_id', 'customer', 'amount', 'reason', 'url', 'time'],
            self::OrderStatusChanged => ['order_id', 'customer', 'old_status', 'new_status', 'url', 'time'],
            self::OrderRequiresReview => ['order_id', 'customer', 'amount', 'reason', 'url', 'time'],
            self::PaymentTopupSucceeded => ['request_id', 'user', 'amount', 'url', 'time'],
            self::PaymentTopupFailed => ['request_id', 'user', 'amount', 'reason', 'url', 'time'],
            self::PaymentNeedsReview => ['amount', 'reason', 'account_number', 'url', 'time'],
            self::UserRegistered => ['user_id', 'name', 'role', 'url', 'time'],
            self::UserBlocked => ['user_id', 'name', 'role', 'url', 'time'],
            self::UserRoleChanged => ['user_id', 'name', 'old_role', 'new_role', 'url', 'time'],
            self::BackupFailed => ['type', 'error', 'url', 'time'],
            self::BackupFile => [
                'server', 'type', 'filename', 'size', 'created', 'upload_status',
                'upload_error', 'remote_path', 'telegram_status', 'url', 'time',
            ],
            self::V2RayServiceCreated => ['account_id', 'username', 'customer', 'agent', 'plan', 'node', 'actor', 'url', 'time'],
            self::V2RayServiceRenewed => ['account_id', 'username', 'customer', 'agent', 'plan', 'price', 'expire_date', 'actor', 'url', 'time'],
            self::V2RayTrafficAdded => ['account_id', 'username', 'customer', 'agent', 'gb', 'amount', 'expire_date', 'url', 'time'],
            self::V2RayProvisionFailed => ['account_id', 'username', 'customer', 'actor', 'error', 'url', 'time'],
            self::V2RayServiceExpiring => ['account_id', 'username', 'customer', 'agent', 'expire_date', 'days_left', 'url', 'time'],
            self::V2RayQuotaExhausted => ['account_id', 'username', 'customer', 'agent', 'usage', 'limit', 'url', 'time'],
        };
    }

    public function defaultTemplate(): string
    {
        return trim(match ($this) {
            self::TicketCreated => <<<'HTML'
🎫 <b>تیکت جدید ثبت شد</b>

شناسه تیکت: <code>{{ number }}</code>
کاربر: {{ user }}
موضوع: {{ subject }}
اولویت: {{ priority }}
وضعیت: {{ status }}
زمان ثبت: {{ time }}
HTML,
            self::TicketReplied => <<<'HTML'
💬 <b>پاسخ جدید روی تیکت</b>

شناسه تیکت: <code>{{ number }}</code>
کاربر: {{ user }}
موضوع: {{ subject }}
بخشی از پاسخ: {{ message_excerpt }}
زمان: {{ time }}
HTML,
            self::TicketStatusChanged => <<<'HTML'
🔄 <b>وضعیت تیکت تغییر کرد</b>

شناسه تیکت: <code>{{ number }}</code>
کاربر: {{ user }}
موضوع: {{ subject }}
وضعیت قبلی: {{ old_status }}
وضعیت جدید: {{ new_status }}
زمان: {{ time }}
HTML,
            self::TicketClosed => <<<'HTML'
🔒 <b>تیکت بسته شد</b>

شناسه تیکت: <code>{{ number }}</code>
کاربر: {{ user }}
موضوع: {{ subject }}
زمان: {{ time }}
HTML,
            self::OrderCreated => <<<'HTML'
🛒 <b>سفارش جدید فروشگاه</b>

شماره سفارش: <code>#{{ order_id }}</code>
مشتری: {{ customer }}
مبلغ: {{ amount }} تومان
روش پرداخت: {{ payment_method }}
وضعیت پرداخت: {{ payment_status }}
زمان ثبت: {{ time }}
HTML,
            self::OrderPaid => <<<'HTML'
✅ <b>پرداخت موفق سفارش</b>

شماره سفارش: <code>#{{ order_id }}</code>
مشتری: {{ customer }}
مبلغ: {{ amount }} تومان
روش پرداخت: {{ payment_method }}
زمان: {{ time }}
HTML,
            self::OrderPaymentFailed => <<<'HTML'
❌ <b>پرداخت ناموفق / رد سفارش</b>

شماره سفارش: <code>#{{ order_id }}</code>
مشتری: {{ customer }}
مبلغ: {{ amount }} تومان
علت: {{ reason }}
زمان: {{ time }}
HTML,
            self::OrderCancelled => <<<'HTML'
🚫 <b>سفارش لغو شد</b>

شماره سفارش: <code>#{{ order_id }}</code>
مشتری: {{ customer }}
مبلغ: {{ amount }} تومان
علت: {{ reason }}
زمان: {{ time }}
HTML,
            self::OrderStatusChanged => <<<'HTML'
🔄 <b>وضعیت سفارش تغییر کرد</b>

شماره سفارش: <code>#{{ order_id }}</code>
مشتری: {{ customer }}
وضعیت قبلی: {{ old_status }}
وضعیت جدید: {{ new_status }}
زمان: {{ time }}
HTML,
            self::OrderRequiresReview => <<<'HTML'
⚠️ <b>سفارش نیازمند بررسی دستی</b>

شماره سفارش: <code>#{{ order_id }}</code>
مشتری: {{ customer }}
مبلغ: {{ amount }} تومان
علت: {{ reason }}
زمان: {{ time }}
HTML,
            self::PaymentTopupSucceeded => <<<'HTML'
💰 <b>شارژ کیف پول انجام شد</b>

درخواست: <code>#{{ request_id }}</code>
کاربر: {{ user }}
مبلغ: {{ amount }} تومان
زمان: {{ time }}
HTML,
            self::PaymentTopupFailed => <<<'HTML'
❌ <b>شارژ کیف پول ناموفق</b>

درخواست: <code>#{{ request_id }}</code>
کاربر: {{ user }}
مبلغ: {{ amount }} تومان
علت: {{ reason }}
زمان: {{ time }}
HTML,
            self::PaymentNeedsReview => <<<'HTML'
⚠️ <b>تراکنش بانکی نیازمند بررسی</b>

مبلغ: {{ amount }} ریال
حساب: {{ account_number }}
علت: {{ reason }}
زمان: {{ time }}
HTML,
            self::UserRegistered => <<<'HTML'
👤 <b>ثبت‌نام کاربر جدید</b>

شناسه: <code>#{{ user_id }}</code>
نام: {{ name }}
نقش: {{ role }}
زمان: {{ time }}
HTML,
            self::UserBlocked => <<<'HTML'
⛔ <b>حساب کاربری مسدود شد</b>

شناسه: <code>#{{ user_id }}</code>
نام: {{ name }}
نقش: {{ role }}
زمان: {{ time }}
HTML,
            self::UserRoleChanged => <<<'HTML'
🔐 <b>نقش کاربری تغییر کرد</b>

شناسه: <code>#{{ user_id }}</code>
نام: {{ name }}
نقش قبلی: {{ old_role }}
نقش جدید: {{ new_role }}
زمان: {{ time }}
HTML,
            self::BackupFailed => <<<'HTML'
🧯 <b>خطا در پشتیبان‌گیری خودکار</b>

نوع: {{ type }}
خطا: {{ error }}
زمان: {{ time }}
HTML,
            self::BackupFile => <<<'HTML'
🗂 <b>فایل پشتیبان آماده شد</b>

📦 <b>مشخصات بکاپ:</b>
• سرور: {{ server }}
• نوع بکاپ: {{ type }}
• نام فایل: <code>{{ filename }}</code>
• حجم فایل: {{ size }}
• زمان ساخت: {{ created }}
• وضعیت آپلود: {{ upload_status }}
• خطای آپلود: {{ upload_error }}
• کانال تلگرام: {{ telegram_status }}

📌 این فایل مستقل از آپلود اصلی، از طریق تلگرام برای مدیر ارسال شده است.
HTML,
            self::V2RayServiceCreated => <<<'HTML'
🟣 <b>سرویس V2Ray جدید ایجاد شد</b>

شناسه سرویس: <code>#{{ account_id }}</code>
نام کاربری: <code>{{ username }}</code>
مشتری: {{ customer }}
نماینده: {{ agent }}
پلن: {{ plan }}
نود: {{ node }}
ایجادکننده: {{ actor }}
زمان: {{ time }}
HTML,
            self::V2RayServiceRenewed => <<<'HTML'
🔄 <b>سرویس V2Ray تمدید شد</b>

شناسه سرویس: <code>#{{ account_id }}</code>
نام کاربری: <code>{{ username }}</code>
مشتری: {{ customer }}
نماینده: {{ agent }}
پلن جدید: {{ plan }}
مبلغ: {{ price }} تومان
انقضای جدید: {{ expire_date }}
انجام‌دهنده: {{ actor }}
زمان: {{ time }}
HTML,
            self::V2RayTrafficAdded => <<<'HTML'
➕ <b>ترافیک اضافه V2Ray خریداری شد</b>

شناسه سرویس: <code>#{{ account_id }}</code>
نام کاربری: <code>{{ username }}</code>
مشتری: {{ customer }}
نماینده: {{ agent }}
حجم اضافه: {{ gb }} گیگابایت
مبلغ: {{ amount }} تومان
انقضای سرویس: {{ expire_date }}
زمان: {{ time }}
HTML,
            self::V2RayProvisionFailed => <<<'HTML'
⚠️ <b>ایجاد سرویس V2Ray ناموفق بود</b>

شناسه سرویس: <code>#{{ account_id }}</code>
نام کاربری: <code>{{ username }}</code>
مشتری: {{ customer }}
انجام‌دهنده: {{ actor }}
خطا: {{ error }}
زمان: {{ time }}
HTML,
            self::V2RayServiceExpiring => <<<'HTML'
⏳ <b>نزدیک شدن به انقضای سرویس V2Ray</b>

شناسه سرویس: <code>#{{ account_id }}</code>
نام کاربری: <code>{{ username }}</code>
مشتری: {{ customer }}
نماینده: {{ agent }}
تاریخ انقضا: {{ expire_date }}
روز باقی‌مانده: {{ days_left }}
زمان: {{ time }}
HTML,
            self::V2RayQuotaExhausted => <<<'HTML'
📉 <b>اتمام یا کمبود حجم سرویس V2Ray</b>

شناسه سرویس: <code>#{{ account_id }}</code>
نام کاربری: <code>{{ username }}</code>
مشتری: {{ customer }}
نماینده: {{ agent }}
مصرف: {{ usage }}
حجم کل: {{ limit }}
زمان: {{ time }}
HTML,
        });
    }
}
