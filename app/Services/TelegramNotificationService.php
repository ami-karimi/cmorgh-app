<?php

namespace App\Services;

use App\Jobs\SendTelegramNotificationJob;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramRecipient;
use App\Services\Telegram\TelegramApiException;
use App\Services\Telegram\TelegramClient;
use App\Support\JalaliDateTime;
use App\Support\TelegramNotificationEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Central orchestration for administrator notifications over Telegram.
 *
 * Event listeners call notify(); delivery is persisted first (with a unique
 * idempotency key per event/recipient) and then handed to the queue. The
 * method never throws into the caller's business flow: a Telegram outage
 * must not roll back an order, ticket or payment.
 */
class TelegramNotificationService
{
    public function botSettings(): TelegramBotSetting
    {
        return TelegramBotSetting::current();
    }

    public function storedToken(): ?string
    {
        if (! Schema::hasTable('telegram_bot_settings')) {
            return null;
        }

        try {
            return $this->botSettings()->bot_token;
        } catch (\Throwable $e) {
            Log::warning('خواندن توکن تلگرام ناموفق بود: '.$this->sanitize($e->getMessage()));

            return null;
        }
    }

    public function token(): ?string
    {
        $stored = $this->storedToken();

        if (filled($stored)) {
            return $stored;
        }

        $fallback = config('telegram-notifications.token');

        return filled($fallback) ? (string) $fallback : null;
    }

    public function tokenSource(): string
    {
        if (filled($this->storedToken())) {
            return 'database';
        }

        return filled(config('telegram-notifications.token')) ? 'environment' : 'none';
    }

    public function maskedToken(): ?string
    {
        $token = $this->token();

        if (! $token) {
            return null;
        }

        if (strlen($token) <= 8) {
            return '••••••••';
        }

        return '••••••••'.substr($token, -4);
    }

    public function isGloballyEnabled(): bool
    {
        if (! (bool) config('telegram-notifications.enabled', true)) {
            return false;
        }

        try {
            return (bool) $this->botSettings()->enabled;
        } catch (\Throwable) {
            return false;
        }
    }

    public function isConfigured(): bool
    {
        return $this->isGloballyEnabled() && filled($this->token());
    }

    /** @return Collection<int, TelegramRecipient> */
    public function activeRecipients(): Collection
    {
        if (! Schema::hasTable('telegram_recipients')) {
            return collect();
        }

        return TelegramRecipient::query()->active()->orderBy('name')->get();
    }

    /** @return Collection<int, TelegramRecipient> */
    public function recipientsFor(TelegramNotificationEvent $event, ?TelegramNotificationSetting $setting = null): Collection
    {
        $setting ??= TelegramNotificationSetting::forEvent($event);
        $ids = $setting->recipientIds();

        if ($ids === []) {
            return $this->activeRecipients();
        }

        return TelegramRecipient::query()->active()->whereIn('id', $ids)->orderBy('name')->get();
    }

    /**
     * Persist one delivery row per recipient and queue it. Returns the number
     * of newly queued deliveries (duplicates return zero).
     */
    public function notify(
        TelegramNotificationEvent|string $event,
        array $data,
        string $dedupeKey,
    ): int {
        $event = $event instanceof TelegramNotificationEvent
            ? $event
            : TelegramNotificationEvent::tryFrom($event);

        if (! $event || ! Schema::hasTable('telegram_notification_logs')) {
            return 0;
        }

        try {
            if (! $this->isGloballyEnabled()) {
                return 0;
            }

            if (! $this->token()) {
                Log::warning('اعلان تلگرام ارسال نشد: توکن ربات تنظیم نشده است.', ['event' => $event->value]);

                return 0;
            }

            $setting = TelegramNotificationSetting::forEvent($event);

            if (! $setting->enabled) {
                return 0;
            }

            $recipients = $this->recipientsFor($event, $setting);

            if ($recipients->isEmpty()) {
                Log::warning('اعلان تلگرام ارسال نشد: هیچ گیرنده فعالی وجود ندارد.', ['event' => $event->value]);

                return 0;
            }

            $template = filled($setting->template) ? $setting->template : $event->defaultTemplate();
            $message = $this->render($template, $setting->parse_mode, $data);
            $dedupeKey = $this->normalizeDedupeKey($dedupeKey);
            $queued = 0;

            foreach ($recipients as $recipient) {
                try {
                    $log = TelegramNotificationLog::query()->firstOrCreate(
                        [
                            'event' => $event->value,
                            'dedupe_key' => $dedupeKey,
                            'chat_id' => (string) $recipient->chat_id,
                        ],
                        [
                            'recipient_id' => $recipient->id,
                            'status' => 'pending',
                            'attempts' => 0,
                            'parse_mode' => $setting->parse_mode ?: 'HTML',
                            'message' => $message,
                        ]
                    );
                } catch (UniqueConstraintViolationException) {
                    // A concurrent dispatcher already created this delivery.
                    continue;
                }

                if (! $log->wasRecentlyCreated) {
                    continue;
                }

                SendTelegramNotificationJob::dispatch($log->id)
                    ->onQueue((string) config('telegram-notifications.queue', 'default'));
                $queued++;
            }

            return $queued;
        } catch (\Throwable $e) {
            // Never let notification infrastructure break the primary flow.
            Log::error('ثبت اعلان تلگرام ناموفق بود: '.$this->sanitize($e->getMessage()), [
                'event' => $event->value,
                'dedupe_key' => $dedupeKey,
            ]);

            return 0;
        }
    }

    public function render(string $template, string $parseMode, array $data): string
    {
        $message = preg_replace_callback(
            '/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/',
            function (array $matches) use ($data, $parseMode): string {
                $value = $data[$matches[1]] ?? '';

                if (is_bool($value)) {
                    $value = $value ? 'بله' : 'خیر';
                } elseif (is_array($value)) {
                    $value = implode(', ', array_map('strval', $value));
                }

                $value = $value === null || $value === '' ? '—' : (string) $value;

                return $this->escapeForParseMode($value, $parseMode);
            },
            $template
        ) ?? $template;

        $limit = (int) config('telegram-notifications.max_length', 4000);

        if (mb_strlen($message) > $limit) {
            $message = mb_substr($message, 0, $limit - 1).'…';
        }

        return $message;
    }

    public function escapeForParseMode(string $value, string $parseMode): string
    {
        return match (strtolower($parseMode)) {
            'html' => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            'markdownv2' => preg_replace('/([_*\[\]()~`>#+\-=|{}.!\\\\])/u', '\\\\$1', $value) ?? $value,
            'markdown' => preg_replace('/([_*`\[\]\\\\])/u', '\\\\$1', $value) ?? $value,
            default => $value,
        };
    }

    /**
     * Deliver one persisted row. Called only from the queue job.
     */
    public function sendLog(TelegramNotificationLog $log): void
    {
        $log->refresh();

        if ($log->status === 'sent') {
            return;
        }

        $event = TelegramNotificationEvent::tryFrom($log->event);

        if (! $this->isGloballyEnabled()) {
            $log->update(['status' => 'skipped', 'error' => 'اعلان‌ها در تنظیمات غیرفعال هستند.']);

            return;
        }

        if ($event) {
            $setting = TelegramNotificationSetting::forEvent($event);

            if (! $setting->enabled) {
                $log->update(['status' => 'skipped', 'error' => 'این نوع اعلان غیرفعال شده است.']);

                return;
            }
        }

        $token = $this->token();

        if (! $token) {
            $e = new TelegramApiException('توکن ربات اعلان‌ها تنظیم نشده است.');
            $this->recordFailure($log, $e);

            throw $e;
        }

        $log->forceFill([
            'attempts' => (int) $log->attempts + 1,
            'status' => 'pending',
        ])->save();

        try {
            $client = $this->client($token);
            $client->sendMessage(
                (string) $log->chat_id,
                (string) $log->message,
                $this->normalizeParseMode($log->parse_mode),
            );

            $log->forceFill([
                'status' => 'sent',
                'error' => null,
                'sent_at' => now(),
            ])->save();

            $this->markSuccess();
        } catch (\Throwable $e) {
            $this->recordFailure($log, $e);

            throw $e;
        }
    }

    /**
     * Verify the token with getMe and remember the result for the admin UI.
     *
     * @return array{ok: bool, bot?: array<string, mixed>, error?: string}
     */
    public function testConnection(): array
    {
        $settings = $this->botSettings();
        $token = $this->token();

        if (! $token) {
            $error = 'توکن ربات تنظیم نشده است.';
            $settings->update([
                'last_tested_at' => now(),
                'last_test_ok' => false,
                'last_test_error' => $error,
            ]);

            return ['ok' => false, 'error' => $error];
        }

        try {
            $response = $this->client($token)->getMe();
            $bot = (array) ($response['result'] ?? []);

            $settings->update([
                'last_tested_at' => now(),
                'last_test_ok' => true,
                'last_test_error' => null,
                'bot_username' => $bot['username'] ?? $settings->bot_username,
                'bot_name' => $bot['first_name'] ?? $settings->bot_name,
            ]);

            return ['ok' => true, 'bot' => $bot];
        } catch (\Throwable $e) {
            $error = $this->sanitize($e->getMessage());
            $settings->update([
                'last_tested_at' => now(),
                'last_test_ok' => false,
                'last_test_error' => $error,
            ]);

            return ['ok' => false, 'error' => $error];
        }
    }

    /**
     * Send a real test message to one recipient or every active recipient.
     *
     * @return array{ok: bool, sent: int, failed: int, errors: array<int, string>, error?: string}
     */
    public function sendTestMessage(?int $recipientId = null): array
    {
        $token = $this->token();

        if (! $token) {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'errors' => [], 'error' => 'توکن ربات تنظیم نشده است.'];
        }

        $recipients = $recipientId
            ? TelegramRecipient::query()->active()->whereKey($recipientId)->get()
            : $this->activeRecipients();

        if ($recipients->isEmpty()) {
            return ['ok' => false, 'sent' => 0, 'failed' => 0, 'errors' => [], 'error' => 'هیچ گیرنده فعالی ثبت نشده است.'];
        }

        $message = $this->testMessageText();
        $client = $this->client($token);
        $sent = 0;
        $failed = 0;
        $errors = [];

        foreach ($recipients as $recipient) {
            try {
                $client->sendMessage((string) $recipient->chat_id, $message, 'HTML');
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
                $errors[] = $recipient->name.': '.$this->sanitize($e->getMessage());
            }
        }

        if ($sent > 0) {
            $this->markSuccess();
        }

        if ($failed > 0) {
            $this->recordError(implode(' | ', array_slice($errors, 0, 3)));
        }

        return [
            'ok' => $failed === 0,
            'sent' => $sent,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    /**
     * Queue the test message instead of sending it immediately. This is the
     * only safe way to verify that a production queue worker is running.
     *
     * @return array{ok: bool, queued: int, error?: string}
     */
    public function queueTestMessage(?int $recipientId = null): array
    {
        $token = $this->token();

        if (! $token) {
            return ['ok' => false, 'queued' => 0, 'error' => 'توکن ربات تنظیم نشده است.'];
        }

        $recipients = $recipientId
            ? TelegramRecipient::query()->active()->whereKey($recipientId)->get()
            : $this->activeRecipients();

        if ($recipients->isEmpty()) {
            return ['ok' => false, 'queued' => 0, 'error' => 'هیچ گیرنده فعالی ثبت نشده است.'];
        }

        $queued = 0;
        $message = $this->testMessageText();

        foreach ($recipients as $recipient) {
            $log = TelegramNotificationLog::create([
                'event' => 'system.test',
                'dedupe_key' => 'test:'.Str::uuid(),
                'chat_id' => (string) $recipient->chat_id,
                'recipient_id' => $recipient->id,
                'status' => 'pending',
                'attempts' => 0,
                'parse_mode' => 'HTML',
                'message' => $message,
            ]);

            SendTelegramNotificationJob::dispatch($log->id)
                ->onQueue((string) config('telegram-notifications.queue', 'default'));
            $queued++;
        }

        return ['ok' => true, 'queued' => $queued];
    }

    /**
     * Send the test message to an arbitrary Chat ID (useful from the CLI
     * before the Chat ID has been saved as a recipient).
     *
     * @return array{ok: bool, error?: string}
     */
    public function sendTestToChat(string $chatId): array
    {
        $token = $this->token();

        if (! $token) {
            return ['ok' => false, 'error' => 'توکن ربات تنظیم نشده است.'];
        }

        try {
            $this->client($token)->sendMessage($chatId, $this->testMessageText(), 'HTML');
            $this->markSuccess();

            return ['ok' => true];
        } catch (\Throwable $e) {
            $error = $this->sanitize($e->getMessage());
            $this->recordError($error);

            return ['ok' => false, 'error' => $error];
        }
    }

    protected function testMessageText(): string
    {
        return "🔔 <b>پیام تست اعلان‌ها</b>\n\n"
            ."اتصال ربات اعلان‌های Cmorgh App برقرار است.\n"
            .'زمان: '.JalaliDateTime::display(now());
    }

    public function retryLog(int $logId): bool
    {
        $log = TelegramNotificationLog::find($logId);

        if (! $log || $log->status === 'sent') {
            return false;
        }

        $log->update(['status' => 'pending', 'error' => null, 'attempts' => 0]);
        SendTelegramNotificationJob::dispatch($log->id)
            ->onQueue((string) config('telegram-notifications.queue', 'default'));

        return true;
    }

    public function ensureEventSettings(): void
    {
        if (! Schema::hasTable('telegram_notification_settings')) {
            return;
        }

        foreach (TelegramNotificationEvent::cases() as $event) {
            TelegramNotificationSetting::forEvent($event);
        }
    }

    /** @return array<int, string> */
    public function parseModeOptions(): array
    {
        return ['HTML' => 'HTML', 'Markdown' => 'Markdown', 'MarkdownV2' => 'MarkdownV2', 'plain' => 'متن ساده'];
    }

    /**
     * Shared HTTP client. Public so the backup-file channel can reuse the same
     * token/API/timeout configuration instead of building a second client.
     */
    public function client(?string $token = null): TelegramClient
    {
        return new TelegramClient(
            (string) ($token ?? $this->token() ?? ''),
            (string) config('telegram-notifications.api_url', 'https://api.telegram.org'),
            (int) config('telegram-notifications.timeout', 10),
            (int) config('telegram-notifications.connect_timeout', 5),
        );
    }

    protected function normalizeParseMode(?string $parseMode): string
    {
        return match (strtolower((string) $parseMode)) {
            'html' => 'HTML',
            'markdown' => 'Markdown',
            'markdownv2' => 'MarkdownV2',
            default => '',
        };
    }

    protected function normalizeDedupeKey(string $dedupeKey): string
    {
        $dedupeKey = trim($dedupeKey);

        if ($dedupeKey === '') {
            $dedupeKey = (string) Str::uuid();
        }

        return Str::limit($dedupeKey, 190, '');
    }

    protected function markSuccess(): void
    {
        try {
            $this->botSettings()->update(['last_success_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('ثبت زمان موفقیت اعلان تلگرام ناموفق بود: '.$this->sanitize($e->getMessage()));
        }
    }

    protected function recordFailure(TelegramNotificationLog $log, \Throwable $e): void
    {
        $message = $this->sanitize($e->getMessage());

        $log->forceFill(['error' => Str::limit($message, 2000, '')])->save();
        $this->recordError($message);
    }

    public function recordError(string $message): void
    {
        try {
            $this->botSettings()->update([
                'last_error' => Str::limit($this->sanitize($message), 2000, ''),
                'last_error_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('ثبت خطای اعلان تلگرام ناموفق بود: '.$this->sanitize($e->getMessage()));
        }
    }

    public function sanitize(string $message): string
    {
        $token = $this->token();

        if (filled($token)) {
            $message = str_replace((string) $token, '***', $message);
        }

        return $message;
    }
}
