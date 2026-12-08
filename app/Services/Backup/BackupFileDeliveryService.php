<?php

namespace App\Services\Backup;

use App\Jobs\SendBackupToTelegramJob;
use App\Models\Backup;
use App\Models\BackupSetting;
use App\Models\BackupTelegramDelivery;
use App\Models\TelegramNotificationSetting;
use App\Services\Telegram\TelegramApiException;
use App\Services\TelegramNotificationService;
use App\Support\JalaliDateTime;
use App\Support\NotificationText;
use App\Support\TelegramNotificationEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Independent Telegram file channel for generated backups.
 *
 * Responsibilities are deliberately split from the existing backup pipeline:
 * the backup jobs still create and upload the file, while this service only
 * moves the already-generated local file into a private staging area and
 * queues one delivery row per destination chat.
 *
 * Invariants:
 *  - A Telegram failure never changes the backup (upload) status.
 *  - A Telegram failure never re-runs the backup.
 *  - The file is only deleted after every delivery for that backup succeeded
 *    or was deliberately skipped; otherwise it is kept for retry and pruned
 *    later by the staging TTL.
 *  - The token is never logged; all errors are sanitized.
 */
class BackupFileDeliveryService
{
    public function __construct(
        private readonly TelegramNotificationService $telegram,
    ) {}

    /* ------------------------------------------------------------------ */
    /* Configuration                                                       */
    /* ------------------------------------------------------------------ */

    public function event(): TelegramNotificationEvent
    {
        return TelegramNotificationEvent::BackupFile;
    }

    public function eventSetting(): ?TelegramNotificationSetting
    {
        if (! Schema::hasTable('telegram_notification_settings')) {
            return null;
        }

        try {
            return TelegramNotificationSetting::forEvent($this->event());
        } catch (Throwable $e) {
            Log::warning('خواندن تنظیمات ارسال فایل بکاپ ناموفق بود: ' . $this->sanitize($e->getMessage()));

            return null;
        }
    }

    /** Master switch: ops kill-switch + bot enabled + token + per-event toggle. */
    public function isEnabled(): bool
    {
        if (! (bool) config('telegram-notifications.backup_enabled', true)) {
            return false;
        }

        if (! $this->telegram->isGloballyEnabled() || ! $this->telegram->token()) {
            return false;
        }

        $setting = $this->eventSetting();

        return $setting !== null && (bool) $setting->enabled;
    }

    /** @return array<int, string> */
    public function configuredTypes(): array
    {
        $types = BackupSetting::current()->telegram_backup_types;

        return is_array($types) ? array_values(array_filter(array_map('strval', $types))) : [];
    }

    public function acceptsType(Backup $backup): bool
    {
        $types = $this->configuredTypes();

        return $types === [] || in_array((string) $backup->type, $types, true);
    }

    public function maxFileSizeBytes(): int
    {
        $megabytes = (int) (BackupSetting::current()->telegram_backup_max_size_mb
            ?: config('telegram-notifications.backup_max_size_mb', 45));

        return max(1, $megabytes) * 1024 * 1024;
    }

    public function notifyStatusEnabled(): bool
    {
        return (bool) BackupSetting::current()->telegram_backup_notify_status;
    }

    public function queueName(): string
    {
        return (string) config('telegram-notifications.backup_queue', 'backups');
    }

    public function stagingDirectory(): string
    {
        return storage_path('app/private/backup-delivery');
    }

    public function configuredRecipients()
    {
        return $this->telegram->recipientsFor($this->event(), $this->eventSetting());
    }

    /* ------------------------------------------------------------------ */
    /* Producer side: called from the backup jobs                          */
    /* ------------------------------------------------------------------ */

    /**
     * Stage a freshly generated backup file and queue the Telegram channel.
     *
     * This method must never throw into the backup job: a Telegram problem is
     * never allowed to mark a successful backup as failed.
     *
     * @param  string|null  $runKey  Stable key for one scheduled run so a
     *                               retried backup job does not send twice.
     */
    public function stageAndQueue(Backup $backup, ?string $localPath, ?string $runKey = null): bool
    {
        try {
            if (! $this->isEnabled() || ! $this->acceptsType($backup)) {
                return false;
            }

            if (! $localPath || ! is_file($localPath) || filesize($localPath) <= 0) {
                Log::warning('ارسال فایل بکاپ به تلگرام انجام نشد: فایل محلی موجود نیست.', [
                    'backup_id' => $backup->id,
                ]);

                return false;
            }

            $cacheKey = $runKey !== null ? 'backup-telegram-run:' . sha1($runKey) : null;

            if ($cacheKey !== null && Cache::has($cacheKey)) {
                Log::info('ارسال تکراری فایل بکاپ برای این اجرا نادیده گرفته شد.', [
                    'backup_id' => $backup->id,
                    'run_key' => $runKey,
                ]);

                return false;
            }

            $recipients = $this->configuredRecipients();

            if ($recipients->isEmpty()) {
                Log::warning('ارسال فایل بکاپ به تلگرام انجام نشد: هیچ گیرنده فعالی انتخاب نشده است.', [
                    'backup_id' => $backup->id,
                ]);

                return false;
            }

            $originalName = basename($localPath);
            $stagedPath = $this->stage($backup, $localPath);
            $size = (int) filesize($stagedPath);
            $created = 0;

            foreach ($recipients as $recipient) {
                $delivery = BackupTelegramDelivery::query()->firstOrCreate(
                    [
                        'backup_id' => $backup->id,
                        'chat_id' => (string) $recipient->chat_id,
                    ],
                    [
                        'recipient_name' => $recipient->name,
                        'status' => 'pending',
                        'attempts' => 0,
                        'file_name' => $originalName,
                        'file_size' => $size,
                        'staged_path' => $stagedPath,
                        'parse_mode' => $this->parseMode(),
                    ]
                );

                if (! $delivery->wasRecentlyCreated) {
                    continue;
                }

                $created++;

                SendBackupToTelegramJob::dispatch($delivery->id)
                    ->onQueue($this->queueName());
            }

            if ($created === 0) {
                // Another path already queued this backup; do not keep a copy.
                $this->deleteFile($stagedPath);

                return false;
            }

            if ($cacheKey !== null) {
                Cache::put($cacheKey, true, now()->addHours(6));
            }

            return true;
        } catch (Throwable $e) {
            Log::error('آماده‌سازی فایل بکاپ برای تلگرام ناموفق بود: ' . $this->sanitize($e->getMessage()), [
                'backup_id' => $backup->id,
            ]);

            return false;
        }
    }

    /** Move (never load into memory) the generated file into staging. */
    public function stage(Backup $backup, string $sourcePath): string
    {
        $directory = $this->stagingDirectory();
        File::ensureDirectoryExists($directory, 0700);

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename($sourcePath)) ?: 'backup';
        $target = rtrim($directory, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . $backup->id . '-' . ltrim($safeName, '-');

        if (is_file($target)) {
            @unlink($target);
        }

        if (! @rename($sourcePath, $target)) {
            if (! @copy($sourcePath, $target)) {
                throw new RuntimeException('انتقال فایل بکاپ به صف ارسال تلگرام ناموفق بود.');
            }

            @unlink($sourcePath);
        }

        if (! is_file($target) || filesize($target) <= 0) {
            throw new RuntimeException('فایل مرحله‌بندی‌شده بکاپ خالی یا ناموجود است.');
        }

        return $target;
    }

    /* ------------------------------------------------------------------ */
    /* Consumer side: called from the queue job                            */
    /* ------------------------------------------------------------------ */

    /**
     * Deliver one persisted row. Throws on transient failures so the queue job
     * can retry; returns normally on terminal failures.
     */
    public function deliver(BackupTelegramDelivery $delivery): void
    {
        $delivery->refresh();

        if (in_array($delivery->status, ['sent', 'too_large', 'skipped'], true)) {
            return;
        }

        $backup = $delivery->backup;

        if (! $backup) {
            $this->markFailed($delivery->id, 'رکورد بکاپ حذف شده است.');

            return;
        }

        if (! $this->isEnabled()) {
            $this->markSkipped($delivery, 'ارسال فایل بکاپ به تلگرام غیرفعال است.');

            return;
        }

        if (! $delivery->staged_path || ! is_file($delivery->staged_path)) {
            // The backup must not be regenerated just because the staged copy
            // vanished; the operator can re-run a manual backup instead.
            $this->markFailed(
                $delivery->id,
                'فایل موقت بکاپ پیدا نشد. برای جلوگیری از ساخت بکاپ تکراری، ارسال متوقف شد.'
            );

            return;
        }

        $size = (int) filesize($delivery->staged_path);
        $limit = $this->maxFileSizeBytes();

        if ($size <= 0) {
            $this->markFailed($delivery->id, 'حجم فایل بکاپ صفر است و ارسال انجام نشد.');

            return;
        }

        if ($size > $limit) {
            $this->markTooLarge($delivery, $backup, $size, $limit);

            return;
        }

        $token = $this->telegram->token();

        if (! $token) {
            throw new TelegramApiException('توکن ربات تلگرام برای ارسال فایل تنظیم نشده است.');
        }

        $claimed = BackupTelegramDelivery::query()
            ->whereKey($delivery->id)
            ->whereNotIn('status', ['sent', 'too_large', 'skipped'])
            ->update([
                'status' => 'sending',
                'attempts' => DB::raw('attempts + 1'),
                'last_attempt_at' => now(),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            return;
        }

        $delivery->refresh();

        $caption = $this->caption($backup, $delivery);

        $delivery->forceFill([
            'message' => $caption,
            'file_size' => $size,
            'file_name' => $delivery->file_name ?: basename($delivery->staged_path),
        ])->save();

        try {
            $response = $this->telegram->client($token)->sendDocument(
                (string) $delivery->chat_id,
                $delivery->staged_path,
                (string) $delivery->file_name,
                $caption,
                $this->parseMode(),
                (int) config('telegram-notifications.backup_timeout', 600),
            );
        } catch (TelegramApiException $e) {
            $message = $this->sanitize($e->getMessage());

            $delivery->forceFill(['error' => Str::limit($message, 2000, '')])->save();
            $this->telegram->recordError($message);

            Log::error('ارسال فایل بکاپ به تلگرام ناموفق بود: ' . $message, [
                'delivery_id' => $delivery->id,
                'backup_id' => $backup->id,
                'chat_id' => $delivery->chat_id,
            ]);

            if ($e->isPermanent()) {
                $delivery->forceFill(['status' => 'failed'])->save();
                $this->finalizeBackup($backup);

                return;
            }

            // Transient: keep 'sending' so the queue can retry idempotently.
            throw $e;
        } catch (Throwable $e) {
            $message = $this->sanitize($e->getMessage());

            $delivery->forceFill(['error' => Str::limit($message, 2000, '')])->save();
            $this->telegram->recordError($message);

            throw $e;
        }

        $delivery->forceFill([
            'status' => 'sent',
            'error' => null,
            'sent_at' => now(),
            'telegram_message_id' => (int) ($response['result']['message_id'] ?? 0) ?: null,
        ])->save();

        Log::info('فایل بکاپ با موفقیت از تلگرام ارسال شد.', [
            'delivery_id' => $delivery->id,
            'backup_id' => $backup->id,
        ]);

        $this->finalizeBackup($backup);
    }

    /** Called by the job's failed() hook on the last attempt. */
    public function markFailed(int $deliveryId, ?string $error = null): void
    {
        $delivery = BackupTelegramDelivery::find($deliveryId);

        if (! $delivery || $delivery->status === 'sent') {
            return;
        }

        $message = $this->sanitize((string) ($error ?: 'ارسال فایل بکاپ ناموفق بود.'));

        $delivery->forceFill([
            'status' => 'failed',
            'error' => Str::limit($message, 2000, ''),
        ])->save();

        if ($delivery->backup) {
            $this->finalizeBackup($delivery->backup);
        }
    }

    public function retryDelivery(int $deliveryId): bool
    {
        $delivery = BackupTelegramDelivery::find($deliveryId);

        if (! $delivery || ! in_array($delivery->status, ['failed', 'too_large', 'pending'], true)) {
            return false;
        }

        if (! $delivery->staged_path || ! is_file($delivery->staged_path)) {
            return false;
        }

        $delivery->forceFill([
            'status' => 'pending',
            'error' => null,
            'attempts' => 0,
        ])->save();

        SendBackupToTelegramJob::dispatch($delivery->id)
            ->onQueue($this->queueName());

        return true;
    }

    /* ------------------------------------------------------------------ */
    /* Cleanup                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Delete the staged copy only when every delivery for the backup reached a
     * success/skip state. Failed or oversized rows keep the file until the
     * staging TTL so an operator can retry without a new backup.
     */
    public function finalizeBackup(Backup $backup): void
    {
        try {
            $rows = $backup->telegramDeliveries()->get();

            if ($rows->isEmpty()) {
                return;
            }

            $blocking = $rows->contains(
                fn (BackupTelegramDelivery $row) => ! in_array($row->status, ['sent', 'skipped'], true)
            );

            if ($blocking) {
                return;
            }

            foreach ($rows as $row) {
                if ($row->staged_path) {
                    $this->deleteFile($row->staged_path);
                    $row->forceFill(['staged_path' => null])->save();
                }
            }
        } catch (Throwable $e) {
            Log::warning('پاک‌سازی فایل مرحله‌بندی‌شده بکاپ ناموفق بود: ' . $this->sanitize($e->getMessage()));
        }
    }

    /** Remove every staged file for a backup that is being deleted. */
    public function discardStagedFiles(Backup $backup): void
    {
        try {
            foreach ($backup->telegramDeliveries()->get() as $row) {
                if ($row->staged_path) {
                    $this->deleteFile($row->staged_path);
                    $row->forceFill(['staged_path' => null])->save();
                }
            }
        } catch (Throwable $e) {
            Log::warning('حذف فایل مرحله‌بندی‌شده بکاپ ناموفق بود: ' . $this->sanitize($e->getMessage()));
        }
    }

    /**
     * Remove staged files older than the TTL and fail deliveries that were
     * abandoned by a crashed worker. Never touches a successful delivery.
     *
     * @return array{files: int, deliveries: int}
     */
    public function pruneStaging(?int $hours = null): array
    {
        $hours = max(1, $hours ?: (int) config('telegram-notifications.backup_staging_ttl_hours', 24));
        $thresholdDate = now()->subHours($hours);
        $threshold = $thresholdDate->getTimestamp();

        $files = 0;
        $deliveries = 0;
        $directory = $this->stagingDirectory();

        if (is_dir($directory)) {
            foreach (File::files($directory) as $file) {
                if ($file->getMTime() < $threshold) {
                    if (@unlink($file->getPathname())) {
                        $files++;
                    }
                }
            }
        }

        if (Schema::hasTable('backup_telegram_deliveries')) {
            $stale = BackupTelegramDelivery::query()
                ->whereIn('status', ['pending', 'sending'])
                ->where('created_at', '<', $thresholdDate)
                ->get();

            foreach ($stale as $row) {
                $row->forceFill([
                    'status' => 'failed',
                    'error' => 'مهلت نگهداری فایل موقت به پایان رسید و ارسال انجام نشد.',
                    'staged_path' => null,
                ])->save();
                $deliveries++;
            }
        }

        return ['files' => $files, 'deliveries' => $deliveries];
    }

    /* ------------------------------------------------------------------ */
    /* Message / test helpers                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Build the caption from the real state of both channels. The template is
     * the same per-event template editable in the Telegram settings page.
     */
    public function caption(Backup $backup, BackupTelegramDelivery $delivery): string
    {
        if (! $this->notifyStatusEnabled()) {
            return $this->clampCaption(
                (string) $delivery->file_name . ' — ' . $this->humanSize((int) ($delivery->file_size ?: $backup->size)),
                300
            );
        }

        $setting = $this->eventSetting();
        $template = $setting && filled($setting->template)
            ? (string) $setting->template
            : $this->event()->defaultTemplate();

        $caption = $this->telegram->render($template, $this->parseMode(), $this->captionData($backup, $delivery));

        return $this->clampCaption(
            $caption,
            (int) config('telegram-notifications.backup_caption_length', 1000)
        );
    }

    /** @return array<string, string> */
    public function captionData(Backup $backup, BackupTelegramDelivery $delivery): array
    {
        $size = (int) ($delivery->file_size ?: $backup->size ?: 0);

        return [
            'server' => (string) ($backup->device_name ?: config('app.name', 'Cmorgh App')),
            'type' => $backup->type_label,
            'filename' => (string) ($delivery->file_name ?: $backup->filename),
            'size' => $this->humanSize($size),
            'created' => JalaliDateTime::display($backup->created_at ?? now()),
            'upload_status' => match ($backup->status) {
                'success' => '✅ موفق',
                'failed' => '❌ ناموفق',
                default => '⏳ در حال انجام',
            },
            'upload_error' => NotificationText::excerpt($backup->error_message, 200),
            'remote_path' => (string) (filled($backup->path) && $backup->path !== 'pending' ? $backup->path : '—'),
            'telegram_status' => '✅ تحویل از تلگرام (همین پیام)',
            'url' => $this->adminUrl(),
            'time' => JalaliDateTime::display(now()),
        ];
    }

    /**
     * Send a tiny generated file through the exact same streaming path used
     * for real backups, so "test file" actually proves the channel works.
     *
     * @return array{ok: bool, error?: string}
     */
    public function sendTestFile(string $chatId): array
    {
        $token = $this->telegram->token();

        if (! $token) {
            return ['ok' => false, 'error' => 'توکن ربات تنظیم نشده است.'];
        }

        if (! $this->telegram->isGloballyEnabled()) {
            return ['ok' => false, 'error' => 'اعلان‌های تلگرام در تنظیمات غیرفعال هستند.'];
        }

        $directory = $this->stagingDirectory();
        File::ensureDirectoryExists($directory, 0700);

        $path = rtrim($directory, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'telegram-test-' . Str::random(12) . '.txt';

        file_put_contents(
            $path,
            "Cmorgh App - Telegram backup file delivery test\n"
            . 'Time: ' . now()->toDateTimeString() . "\n"
            . "If you can read this file, document uploads work.\n"
        );

        try {
            $this->telegram->client($token)->sendDocument(
                $chatId,
                $path,
                'cmorgh-telegram-test.txt',
                '✅ <b>تست ارسال فایل بکاپ</b>\n\n'
                . 'این فایل آزمایشی از همان مسیر ارسال فایل‌های بکاپ ارسال شد.\n'
                . 'زمان: ' . JalaliDateTime::display(now()),
                'HTML',
                max(60, (int) config('telegram-notifications.backup_timeout', 600)),
            );

            return ['ok' => true];
        } catch (Throwable $e) {
            $error = $this->sanitize($e->getMessage());
            $this->telegram->recordError($error);

            return ['ok' => false, 'error' => $error];
        } finally {
            $this->deleteFile($path);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Internals                                                           */
    /* ------------------------------------------------------------------ */

    protected function markSkipped(BackupTelegramDelivery $delivery, string $reason): void
    {
        $delivery->forceFill([
            'status' => 'skipped',
            'error' => Str::limit($this->sanitize($reason), 2000, ''),
        ])->save();

        if ($delivery->backup) {
            $this->finalizeBackup($delivery->backup);
        }
    }

    protected function markTooLarge(
        BackupTelegramDelivery $delivery,
        Backup $backup,
        int $size,
        int $limit
    ): void {
        $error = sprintf(
            'حجم فایل %s از سقف مجاز تلگرام (%s) بیشتر است. فایل ارسال نشد و آپلود اصلی دوباره اجرا نمی‌شود.',
            $this->humanSize($size),
            $this->humanSize($limit)
        );

        $delivery->forceFill([
            'status' => 'too_large',
            'file_size' => $size,
            'error' => Str::limit($error, 2000, ''),
        ])->save();

        Log::warning('فایل بکاپ برای ارسال تلگرام بیش از حد بزرگ است.', [
            'delivery_id' => $delivery->id,
            'backup_id' => $backup->id,
            'size' => $size,
            'limit' => $limit,
        ]);

        if (! $this->notifyStatusEnabled()) {
            return;
        }

        $text = "⚠️ <b>ارسال فایل بکاپ به تلگرام انجام نشد</b>\n\n"
            . '• فایل: <code>' . e($delivery->file_name) . "</code>\n"
            . '• حجم: ' . $this->humanSize($size) . "\n"
            . '• سقف مجاز: ' . $this->humanSize($limit) . "\n"
            . '• علت: حجم فایل از محدودیت Bot API بیشتر است.' . "\n\n"
            . 'فایل روی هاست دانلود ذخیره شد. برای فایل‌های بزرگ‌تر، Local Bot API Server را فعال کنید یا سقف را در تنظیمات بکاپ افزایش دهید.' . "\n"
            . 'پنل مدیریت: ' . $this->adminUrl();

        try {
            $this->telegram->client()->sendMessage((string) $delivery->chat_id, $text, 'HTML');

            $delivery->forceFill(['message' => $text])->save();
        } catch (Throwable $e) {
            Log::warning('اطلاع‌رسانی محدودیت حجم فایل بکاپ ارسال نشد: ' . $this->sanitize($e->getMessage()), [
                'delivery_id' => $delivery->id,
            ]);
        }
    }

    protected function parseMode(): string
    {
        $mode = strtolower((string) $this->eventSetting()?->parse_mode);

        return match ($mode) {
            'html' => 'HTML',
            'markdown' => 'Markdown',
            'markdownv2' => 'MarkdownV2',
            // "plain" must not parse the HTML tags of the default template.
            default => '',
        };
    }

    protected function adminUrl(): string
    {
        try {
            return route('admin.backups');
        } catch (Throwable) {
            return (string) config('telegram.panel_url', config('app.url', ''));
        }
    }

    protected function sanitize(string $message): string
    {
        try {
            return $this->telegram->sanitize($message);
        } catch (Throwable) {
            return $message;
        }
    }

    protected function deleteFile(?string $path): void
    {
        if ($path && is_file($path)) {
            @unlink($path);
        }
    }

    protected function humanSize(int $bytes): string
    {
        $bytes = max(0, $bytes);

        if ($bytes === 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return round($bytes / (1024 ** $index), 2) . ' ' . $units[$index];
    }

    protected function clampCaption(string $caption, int $limit): string
    {
        $limit = max(64, $limit);

        if (mb_strlen($caption) <= $limit) {
            return $caption;
        }

        $caption = mb_substr($caption, 0, $limit - 1);

        // Never cut an HTML tag in half; Telegram rejects malformed entities.
        if (str_contains($caption, '<')) {
            $caption = preg_replace('/<[^>]*$/u', '', $caption) ?? $caption;
        }

        return rtrim($caption) . '…';
    }
}
