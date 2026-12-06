<?php

namespace App\Enums\Reconciliation;

enum LifecycleEventType: string
{
    case Created = "CREATED";
    case Renewed = "RENEWED";
    case ServerChanged = "SERVER_CHANGED";
    case Disabled = "DISABLED";
    case Enabled = "ENABLED";
    case QuotaExhausted = "QUOTA_EXHAUSTED";
    case Archived = "ARCHIVED";
    case CleanedUp = "CLEANED_UP";
    case Restored = "RESTORED";

    public function label(): string
    {
        return match ($this) {
            self::Created => "ایجاد سرویس",
            self::Renewed => "تمدید موفق",
            self::ServerChanged => "تغییر سرور WireGuard",
            self::Disabled => "غیرفعال‌سازی",
            self::Enabled => "فعال‌سازی",
            self::QuotaExhausted => "اتمام حجم",
            self::Archived => "آرشیو",
            self::CleanedUp => "پاکسازی",
            self::Restored => "بازگردانی",
        };
    }
}

