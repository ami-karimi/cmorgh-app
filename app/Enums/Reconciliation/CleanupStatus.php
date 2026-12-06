<?php

namespace App\Enums\Reconciliation;

enum CleanupStatus: string
{
    case Pending = "PENDING";
    case Approved = "APPROVED";
    case Processing = "PROCESSING";
    case Completed = "COMPLETED";
    case Failed = "FAILED";
    case Ignored = "IGNORED";
    case RequiresReview = "REQUIRES_REVIEW";

    public function label(): string
    {
        return match ($this) {
            self::Pending => "در انتظار تأیید",
            self::Approved => "تأییدشده",
            self::Processing => "در حال پردازش",
            self::Completed => "پاکسازی موفق",
            self::Failed => "ناموفق",
            self::Ignored => "نادیده گرفته‌شده",
            self::RequiresReview => "نیازمند بررسی",
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => "border-amber-500/30 bg-amber-500/10 text-amber-300",
            self::Approved => "border-sky-500/30 bg-sky-500/10 text-sky-300",
            self::Processing => "border-violet-500/30 bg-violet-500/10 text-violet-300",
            self::Completed => "border-emerald-500/30 bg-emerald-500/10 text-emerald-300",
            self::Failed => "border-rose-500/30 bg-rose-500/10 text-rose-300",
            self::Ignored => "border-zinc-600 bg-zinc-800/60 text-zinc-300",
            self::RequiresReview => "border-orange-500/30 bg-orange-500/10 text-orange-300",
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Approved, self::RequiresReview], true);
    }
}

