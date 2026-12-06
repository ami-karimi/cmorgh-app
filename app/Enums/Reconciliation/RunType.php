<?php

namespace App\Enums\Reconciliation;

enum RunType: string
{
    case ServerReconciliation = "SERVER_RECONCILIATION";
    case ExpiredScan = "EXPIRED_SCAN";
    case CleanupProcess = "CLEANUP_PROCESS";
    case VerifyResults = "VERIFY_RESULTS";

    public function label(): string
    {
        return match ($this) {
            self::ServerReconciliation => "بررسی مغایرت سرورها",
            self::ExpiredScan => "شناسایی سرویس‌های قدیمی",
            self::CleanupProcess => "اجرای پاکسازی",
            self::VerifyResults => "بازبینی نتیجه اصلاح",
        };
    }
}

