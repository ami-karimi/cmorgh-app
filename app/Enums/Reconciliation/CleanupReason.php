<?php

namespace App\Enums\Reconciliation;

enum CleanupReason: string
{
    case ExpiredNotRenewed = "EXPIRED_NOT_RENEWED";
    case QuotaExhaustedNotRenewed = "QUOTA_EXHAUSTED_NOT_RENEWED";
    case InactiveOldService = "INACTIVE_OLD_SERVICE";
    case OrphanedNoOwner = "ORPHANED_NO_OWNER";
    case OrphanedOwnerDeleted = "ORPHANED_OWNER_DELETED";
    case OrphanedNoOperationalState = "ORPHANED_NO_OPERATIONAL_STATE";

    public function label(): string
    {
        return match ($this) {
            self::ExpiredNotRenewed => "منقضی‌شده و بدون تمدید",
            self::QuotaExhaustedNotRenewed => "حجم تمام‌شده و بدون تمدید",
            self::InactiveOldService => "غیرفعال قدیمی",
            self::OrphanedNoOwner => "بدون ارتباط با حساب کاربری",
            self::OrphanedOwnerDeleted => "مالک حذف‌شده",
            self::OrphanedNoOperationalState => "بدون وضعیت عملیاتی معتبر",
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::ExpiredNotRenewed, self::QuotaExhaustedNotRenewed, self::InactiveOldService => "stale",
            default => "orphan",
        };
    }

    public function requiresReview(): bool
    {
        return $this->group() === "orphan";
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
        }
        return $out;
    }
}

