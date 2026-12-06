<?php

namespace App\Enums\Reconciliation;

enum ServerScanStatus: string
{
    case Ok = "ok";
    case Failed = "failed";

    public function label(): string
    {
        return match ($this) {
            self::Ok => "بررسی شد",
            self::Failed => "بررسی ناموفق (CHECK_FAILED)",
        };
    }
}

