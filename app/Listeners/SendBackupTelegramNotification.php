<?php

namespace App\Listeners;

use App\Events\BackupFailed;
use App\Services\TelegramNotificationService;
use App\Support\NotificationText;
use App\Support\TelegramNotificationEvent;
use Illuminate\Support\Facades\Log;

class SendBackupTelegramNotification
{
    public function __construct(private readonly TelegramNotificationService $telegram) {}

    public function handle(object $event): void
    {
        try {
            if (! $event instanceof BackupFailed) {
                return;
            }

            $backup = $event->backup;

            $this->telegram->notify(
                TelegramNotificationEvent::BackupFailed,
                [
                    'type' => $backup->type_label,
                    'error' => NotificationText::excerpt($event->error ?? $backup->error_message ?? 'نامشخص', 200),
                    'url' => route('admin.backups'),
                    'time' => NotificationText::time($backup->finished_at ?? $backup->updated_at),
                ],
                'backup:'.$backup->id.':failed'
            );
        } catch (\Throwable $e) {
            Log::warning('اعلان تلگرام پشتیبان‌گیری ناموفق بود: '.$e->getMessage());
        }
    }
}
