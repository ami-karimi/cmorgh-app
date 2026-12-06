<?php

namespace App\Enums\Reconciliation;

enum ActionStatus: string
{
    case Pending = "pending";
    case DryRun = "dry_run";
    case Success = "success";
    case Failed = "failed";
    case Skipped = "skipped";

    public function label(): string
    {
        return match ($this) {
            self::Pending => "در حال اجرا",
            self::DryRun => "پیش‌نمایش (Dry Run)",
            self::Success => "موفق",
            self::Failed => "ناموفق",
            self::Skipped => "رد شد",
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => "border-sky-500/30 bg-sky-500/10 text-sky-300",
            self::DryRun => "border-violet-500/30 bg-violet-500/10 text-violet-300",
            self::Success => "border-emerald-500/30 bg-emerald-500/10 text-emerald-300",
            self::Failed => "border-rose-500/30 bg-rose-500/10 text-rose-300",
            self::Skipped => "border-zinc-600 bg-zinc-800/60 text-zinc-300",
        };
    }
}

