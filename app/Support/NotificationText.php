<?php

namespace App\Support;

use App\Models\StoreOrder;
use App\Models\User;
use Illuminate\Support\Str;

/** Small, shared label helpers for notification templates. */
final class NotificationText
{
    public static function user(?User $user): string
    {
        return $user?->name ?: 'کاربر حذف‌شده';
    }

    public static function amount($amount): string
    {
        return number_format((int) $amount);
    }

    public static function role(?string $role): string
    {
        return User::getAvailableRoles()[$role] ?? 'نامشخص';
    }

    public static function priority(?string $priority): string
    {
        return match ($priority) {
            'low' => 'کم',
            'high' => 'بالا 🚨',
            default => 'معمولی',
        };
    }

    public static function ticketStatus(?string $status): string
    {
        return match ($status) {
            'new' => 'ثبت شده',
            'in_progress' => 'در حال بررسی',
            'waiting_customer' => 'منتظر پاسخ مشتری',
            'answered' => 'پاسخ داده شده',
            'resolved' => 'حل شده',
            'closed' => 'بسته شده',
            default => $status ?: 'نامشخص',
        };
    }

    public static function orderStatus(StoreOrder $order): string
    {
        return $order->status_label;
    }

    public static function orderStatusValue(?string $status): string
    {
        return match ($status) {
            'pending' => 'در انتظار پرداخت',
            'paid' => 'پرداخت شده',
            'approved' => 'تأیید شده',
            'rejected' => 'رد شده',
            'cancelled' => 'لغو شده',
            'refunded' => 'هزینه برگشت داده شد',
            default => $status ?: 'نامشخص',
        };
    }

    public static function paymentMethod(?string $method): string
    {
        return match ($method) {
            'wallet' => 'کیف پول',
            'bank' => 'پرداخت بانکی',
            'receipt' => 'فیش واریزی',
            default => 'نامشخص',
        };
    }

    public static function excerpt(?string $value, int $limit = 120): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $value)));

        return $value === '' ? '—' : Str::limit($value, $limit, '…');
    }

    public static function time($date): string
    {
        return JalaliDateTime::display($date);
    }
}
