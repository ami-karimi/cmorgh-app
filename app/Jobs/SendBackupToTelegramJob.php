<?php

namespace App\Jobs;

use App\Models\BackupTelegramDelivery;
use App\Services\Backup\BackupFileDeliveryService;
use App\Services\Telegram\TelegramApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sends one already-staged backup file to one chat.
 *
 * The job never creates a backup and never touches the upload record. All of
 * its state lives in backup_telegram_deliveries, so a retry only re-sends the
 * staged file.
 */
class SendBackupToTelegramJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    /** @var array<int, int> */
    public array $backoff;

    public int $timeout = 900;

    // Must stay below the database queue retry_after (1900s by default).
    public bool $failOnTimeout = true;

    public function __construct(public int $deliveryId)
    {
        $this->tries = max(1, (int) config('telegram-notifications.backup_tries', 3));
        $this->backoff = (array) config('telegram-notifications.backup_backoff', [60, 300, 900]);
        $this->onQueue((string) config('telegram-notifications.backup_queue', 'backups'));
    }

    /**
     * Never run two sends for the same delivery row. dontRelease() drops a
     * duplicate instead of parking it in the queue, so no retry loop starts.
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('backup-telegram-' . $this->deliveryId))
                ->dontRelease()
                ->expireAfter($this->timeout + 300),
        ];
    }

    public function handle(BackupFileDeliveryService $service): void
    {
        $delivery = BackupTelegramDelivery::find($this->deliveryId);

        if (! $delivery) {
            return;
        }

        try {
            $service->deliver($delivery);
        } catch (TelegramApiException $e) {
            // Respect Telegram flood control without burning retries.
            if ($e->isRateLimited() && $e->retryAfter) {
                $this->release(min(max(1, $e->retryAfter), 900));

                return;
            }

            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        app(BackupFileDeliveryService::class)->markFailed(
            $this->deliveryId,
            $e?->getMessage() ?? 'ارسال فایل بکاپ ناموفق بود.'
        );
    }
}
