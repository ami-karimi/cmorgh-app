<?php

namespace App\Enums\Reconciliation;

enum IssueStatus: string
{
    case Open = "open";
    case Acknowledged = "acknowledged";
    case Ignored = "ignored";
    case Resolved = "resolved";

    public function label(): string
    {
        return match ($this) {
            self::Open => "حل‌نشده",
            self::Acknowledged => "در حال بررسی",
            self::Ignored => "نادیده گرفته‌شده",
            self::Resolved => "رفع‌شده",
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Open || $this === self::Acknowledged;
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Open => "border-rose-500/30 bg-rose-500/10 text-rose-300",
            self::Acknowledged => "border-amber-500/30 bg-amber-500/10 text-amber-300",
            self::Ignored => "border-zinc-600 bg-zinc-800/60 text-zinc-300",
            self::Resolved => "border-emerald-500/30 bg-emerald-500/10 text-emerald-300",
        };
    }
}

