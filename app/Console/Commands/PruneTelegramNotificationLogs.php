<?php

namespace App\Console\Commands;

use App\Models\TelegramNotificationLog;
use Illuminate\Console\Command;

class PruneTelegramNotificationLogs extends Command
{
    protected $signature = 'telegram:prune-logs {--days= : تعداد روز نگهداری گزارش‌ها}';

    protected $description = 'حذف گزارش‌های قدیمی ارسال اعلان تلگرام';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('telegram-notifications.log_retention_days', 90));
        $days = max(1, $days);

        $deleted = TelegramNotificationLog::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info($deleted.' ردیف گزارش قدیمی‌تر از '.$days.' روز حذف شد.');

        return self::SUCCESS;
    }
}
