<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupFileDeliveryService;
use Illuminate\Console\Command;

class PruneBackupTelegramStaging extends Command
{
    protected $signature = 'backups:prune-telegram-staging
                            {--hours= : حداکثر عمر فایل موقت (پیش‌فرض از تنظیمات)}';

    protected $description = 'پاک‌سازی فایل‌های موقت ارسال بکاپ به تلگرام و بستن ارسال‌های رهاشده';

    public function handle(BackupFileDeliveryService $delivery): int
    {
        $hours = $this->option('hours');
        $hours = $hours !== null && $hours !== '' ? max(1, (int) $hours) : null;

        $result = $delivery->pruneStaging($hours);

        $this->info(sprintf(
            '%d فایل موقت حذف شد و %d ارسال رهاشده ناموفق علامت خورد.',
            $result['files'],
            $result['deliveries']
        ));

        return self::SUCCESS;
    }
}
