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
        });
    }
}
