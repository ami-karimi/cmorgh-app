<?php

namespace App\Console\Commands;

use App\Services\TelegramNotificationService;
use Illuminate\Console\Command;

class TestTelegramNotifications extends Command
{
    protected $signature = 'telegram:test
                            {--chat= : ارسال پیام تست به این Chat ID}
                            {--send : ارسال پیام تست به همه گیرندگان فعال}
                            {--queue : قرار دادن پیام تست در صف (برای بررسی Worker)}
                            {--file= : ارسال یک فایل تست از مسیر ارسال بکاپ به این Chat ID}';

    protected $description = 'بررسی اتصال ربات اعلان‌های تلگرام و ارسال پیام تست';

    public function handle(TelegramNotificationService $telegram): int
    {
        $connection = $telegram->testConnection();

        if (! $connection['ok']) {
            $this->error('اتصال برقرار نشد: '.($connection['error'] ?? 'خطای نامشخص'));

            return self::FAILURE;
        }

        $username = $connection['bot']['username'] ?? null;
        $this->info('اتصال ربات برقرار است'.($username ? ' — @'.$username : ''));

        $chatId = $this->option('chat');

        if (filled($chatId)) {
            $result = $telegram->sendTestToChat((string) $chatId);

            if (! $result['ok']) {
                $this->error('ارسال پیام تست ناموفق بود: '.($result['error'] ?? 'خطای نامشخص'));

                return self::FAILURE;
            }

            $this->info('پیام تست به Chat ID '.$chatId.' ارسال شد.');
        }

        if ($this->option('send')) {
            $result = $telegram->sendTestMessage();

            if (! $result['ok']) {
                $this->error('ارسال پیام تست ناموفق بود: '.($result['error'] ?? ($result['errors'][0] ?? 'خطای نامشخص')));

                return self::FAILURE;
            }

            $this->info('پیام تست برای '.$result['sent'].' گیرنده ارسال شد.');
        }

        if (filled($this->option('file'))) {
            $fileChatId = (string) $this->option('file');
            $result = app(\App\Services\Backup\BackupFileDeliveryService::class)
                ->sendTestFile($fileChatId);

            if (! $result['ok']) {
                $this->error('ارسال فایل تست ناموفق بود: '.($result['error'] ?? 'خطای نامشخص'));

                return self::FAILURE;
            }

            $this->info('فایل تست از مسیر ارسال بکاپ به Chat ID '.$fileChatId.' ارسال شد.');
        }

        if ($this->option('queue')) {
            $result = $telegram->queueTestMessage();

            if (! $result['ok']) {
                $this->error('قرار دادن پیام تست در صف ناموفق بود: '.($result['error'] ?? 'خطای نامشخص'));

                return self::FAILURE;
            }

            $this->info('پیام تست برای '.$result['queued'].' گیرنده در صف قرار گرفت. Worker را بررسی کنید.');
        }

        return self::SUCCESS;
    }
}
