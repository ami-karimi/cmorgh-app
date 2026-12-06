<?php

namespace App\Enums\Reconciliation;

enum RunStatus: string
{
    case Pending = "pending";
    case Running = "running";
    case Completed = "completed";
    case Partial = "partial";
    case Failed = "failed";

    public function label(): string
    {
        return match ($this) {
            self::Pending => "در صف",
            self::Running => "در حال اجرا",
            self::Completed => "کامل",
            self::Partial => "ناقص (خطای سرور)",
            self::Failed => "ناموفق",
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Partial, self::Failed], true);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => "border-zinc-600 bg-zinc-800/60 text-zinc-300",
            self::Running => "border-sky-500/30 bg-sky-500/10 text-sky-300",
            self::Completed => "border-emerald-500/30 bg-emerald-500/10 text-emerald-300",
            self::Partial => "border-amber-500/30 bg-amber-500/10 text-amber-300",
            self::Failed => "border-rose-500/30 bg-rose-500/10 text-rose-300",
        };
    }
}

