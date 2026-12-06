<?php

namespace App\Jobs;

use App\Models\TelegramNotificationLog;
use App\Services\Telegram\TelegramApiException;
use App\Services\TelegramNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

class SendTelegramNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    /** @var array<int, int> */
    public array $backoff;

    public int $timeout = 30;

    public function __construct(public int $logId)
    {
        $this->tries = max(1, (int) config('telegram-notifications.tries', 4));
        $this->backoff = (array) config('telegram-notifications.backoff', [30, 120, 600]);
        $this->onQueue((string) config('telegram-notifications.queue', 'default'));
    }

    public function handle(TelegramNotificationService $service): void
    {
        $log = TelegramNotificationLog::find($this->logId);

        if (! $log || $log->status === 'sent' || $log->status === 'skipped') {
            return;
        }

        try {
            $service->sendLog($log);
        } catch (TelegramApiException $e) {
            // Respect Telegram's own flood control without exhausting retries.
            if ($e->isRateLimited() && $e->retryAfter) {
                $this->release(min(max(1, $e->retryAfter), 900));

                return;
            }

            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        $log = TelegramNotificationLog::find($this->logId);

        if (! $log) {
            return;
        }

        $log->update([
            'status' => 'failed',
            'error' => Str::limit(
                app(TelegramNotificationService::class)->sanitize($e?->getMessage() ?? 'ارسال ناموفق بود.'),
                2000,
                ''
            ),
        ]);
    }
}
