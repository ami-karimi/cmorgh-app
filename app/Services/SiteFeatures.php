<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SiteFeatures
{
    public const RENEWAL = 'ACCOUNT_RENEWAL_ENABLED';

    public const STORE = 'STORE_ORDERS_ENABLED';

    public const REGISTRATION = 'WEB_REGISTRATION_ENABLED';

    public static function enabled(string $feature): bool
    {
        // Read fresh for long-lived Telegram workers and already-open forms.
        if (! Schema::hasTable('settings')) {
            return true;
        }
        $value = Setting::where('key', $feature)->value('value');

        return $value === null || $value === '1';
    }

    public static function message(string $feature): string
    {
        return match ($feature) {
            self::RENEWAL => 'شارژ و تمدید اکانت‌ها موقتاً توسط مدیریت غیرفعال شده است.',
            self::STORE => 'ثبت سفارش از فروشگاه سایت موقتاً غیرفعال است؛ پیگیری سفارش‌های قبلی امکان‌پذیر است.',
            self::REGISTRATION => 'ثبت‌نام کاربر جدید از سایت موقتاً غیرفعال است. کاربران فعلی می‌توانند وارد شوند.',
        };
    }

    public static function ensureEnabled(string $feature, string $field): void
    {
        if (! self::enabled($feature)) {
            throw ValidationException::withMessages([$field => self::message($feature)]);
        }
    }
}
