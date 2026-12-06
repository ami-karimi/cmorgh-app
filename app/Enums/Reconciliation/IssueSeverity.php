<?php

namespace App\Enums\Reconciliation;

enum IssueSeverity: string
{
    case Critical = "critical";
    case Warning = "warning";
    case Info = "info";

    public function label(): string
    {
        return match ($this) {
            self::Critical => "بحرانی",
            self::Warning => "نیازمند بررسی",
            self::Info => "اطلاعاتی",
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Critical => "border-rose-500/30 bg-rose-500/10 text-rose-300",
            self::Warning => "border-amber-500/30 bg-amber-500/10 text-amber-300",
            self::Info => "border-sky-500/30 bg-sky-500/10 text-sky-300",
        };
    }
}

