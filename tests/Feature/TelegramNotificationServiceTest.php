<?php

namespace Tests\Feature;

use App\Jobs\SendTelegramNotificationJob;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramRecipient;
use App\Services\Telegram\TelegramApiException;
use App\Services\TelegramNotificationService;
use App\Support\TelegramNotificationEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TelegramNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $token = '123456789:AAH_test_token_abcdefghijklmnopqrstu';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'telegram-notifications.enabled' => true,
            'telegram-notifications.token' => $this->token,
            'telegram-notifications.api_url' => 'https://api.telegram.org',
        ]);

        TelegramBotSetting::current()->update(['bot_token' => null, 'enabled' => true]);
        TelegramRecipient::create(['name' => 'مدیر یک', 'chat_id' => '100000001', 'is_active' => true]);
    }

    public function test_notify_queues_one_delivery_per_recipient(): void
    {
        Queue::fake();
        TelegramRecipient::create(['name' => 'مدیر دو', 'chat_id' => '100000002', 'is_active' => true]);

        $queued = app(TelegramNotificationService::class)->notify(
            TelegramNotificationEvent::OrderCreated,
            ['order_id' => 10, 'customer' => 'مشتری', 'amount' => '100,000', 'payment_method' => 'کیف پول', 'payment_status' => 'پرداخت شده', 'url' => 'https://example.test', 'time' => '۱۴۰۵/۰۱/۰۱'],
            'order:10:created'
        );

        $this->assertSame(2, $queued);
        $this->assertDatabaseCount('telegram_notification_logs', 2);
        Queue::assertPushed(SendTelegramNotificationJob::class, 2);
    }

    public function test_notify_is_idempotent_for_the_same_event_key(): void
    {
        Queue::fake();
        $service = app(TelegramNotificationService::class);
        $data = ['order_id' => 11, 'customer' => 'مشتری', 'amount' => '50,000', 'url' => 'https://example.test', 'time' => 'اکنون'];

        $first = $service->notify(TelegramNotificationEvent::OrderCreated, $data, 'order:11:created');
        $second = $service->notify(TelegramNotificationEvent::OrderCreated, $data, 'order:11:created');

        $this->assertSame(1, $first);
        $this->assertSame(0, $second);
        $this->assertDatabaseCount('telegram_notification_logs', 1);
        Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    }

    public function test_disabled_event_is_not_queued(): void
    {
        Queue::fake();
        TelegramNotificationSetting::forEvent(TelegramNotificationEvent::OrderCreated)
            ->update(['enabled' => false]);

        $queued = app(TelegramNotificationService::class)->notify(
            TelegramNotificationEvent::OrderCreated,
            ['order_id' => 12, 'url' => 'https://example.test'],
            'order:12:created'
        );

        $this->assertSame(0, $queued);
        $this->assertDatabaseCount('telegram_notification_logs', 0);
        Queue::assertNothingPushed();
    }

    public function test_globally_disabled_bot_is_not_queued(): void
    {
        Queue::fake();
        TelegramBotSetting::current()->update(['enabled' => false]);

        $queued = app(TelegramNotificationService::class)->notify(
            TelegramNotificationEvent::UserRegistered,
            ['user_id' => 3, 'name' => 'کاربر', 'role' => 'مشتری', 'url' => 'https://example.test'],
            'user:3:registered'
        );

        $this->assertSame(0, $queued);
        Queue::assertNothingPushed();
    }

    public function test_templates_escape_values_for_html(): void
    {
        $message = app(TelegramNotificationService::class)->render(
            '<b>{{ name }}</b> {{ amount }}',
            'HTML',
            ['name' => '<script>alert(1)</script>', 'amount' => '۱٬۰۰۰']
        );

        $this->assertStringNotContainsString('<script>', $message);
        $this->assertStringContainsString('&lt;script&gt;', $message);
    }

    public function test_templates_escape_values_for_markdown_v2(): void
    {
        $message = app(TelegramNotificationService::class)->render('{{ value }}', 'MarkdownV2', ['value' => 'a_b*c']);

        $this->assertSame('a\_b\*c', $message);
    }

    public function test_token_is_encrypted_hidden_and_masked(): void
    {
        $settings = TelegramBotSetting::current();
        $settings->update(['bot_token' => $this->token]);

        $raw = DB::table('telegram_bot_settings')->value('bot_token');
        $this->assertNotSame($this->token, $raw);
        $this->assertStringNotContainsString($this->token, (string) $raw);

        $fresh = $settings->fresh();
        $this->assertSame($this->token, $fresh->bot_token);
        $this->assertArrayNotHasKey('bot_token', $fresh->toArray());

        $masked = app(TelegramNotificationService::class)->maskedToken();
        $this->assertStringEndsWith(substr($this->token, -4), $masked);
        $this->assertStringNotContainsString('AAH_test', $masked);
    }

    public function test_send_log_marks_success_and_updates_last_success(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]], 200),
        ]);

        $log = $this->log(['status' => 'pending']);

        app(TelegramNotificationService::class)->sendLog($log);

        $log->refresh();
        $this->assertSame('sent', $log->status);
        $this->assertNotNull($log->sent_at);
        $this->assertSame(1, $log->attempts);
        $this->assertNotNull(TelegramBotSetting::current()->fresh()->last_success_at);
    }

    public function test_send_log_failure_is_recorded_without_leaking_the_token(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized', 'error_code' => 401], 401),
        ]);

        $log = $this->log(['status' => 'pending']);

        try {
            app(TelegramNotificationService::class)->sendLog($log);
            $this->fail('Expected TelegramApiException.');
        } catch (TelegramApiException $e) {
            $this->assertStringNotContainsString($this->token, $e->getMessage());
        }

        $log->refresh();
        $this->assertSame('pending', $log->status);
        $this->assertSame(1, $log->attempts);
        $this->assertNotNull($log->error);
        $this->assertStringNotContainsString($this->token, (string) $log->error);
        $this->assertNotNull(TelegramBotSetting::current()->fresh()->last_error);
    }

    public function test_failed_job_marks_delivery_as_failed(): void
    {
        $log = $this->log(['status' => 'pending']);

        (new SendTelegramNotificationJob($log->id))->failed(new \RuntimeException('network down'));

        $this->assertSame('failed', $log->fresh()->status);
        $this->assertStringContainsString('network down', (string) $log->fresh()->error);
    }

    public function test_retry_resets_failed_delivery_and_queues_it_again(): void
    {
        Queue::fake();
        $log = $this->log(['status' => 'failed', 'attempts' => 4, 'error' => 'boom']);

        $this->assertTrue(app(TelegramNotificationService::class)->retryLog($log->id));

        $log->refresh();
        $this->assertSame('pending', $log->status);
        $this->assertSame(0, $log->attempts);
        $this->assertNull($log->error);
        Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    }

    public function test_queue_test_message_creates_a_pending_delivery(): void
    {
        Queue::fake();

        $result = app(TelegramNotificationService::class)->queueTestMessage();

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['queued']);
        $this->assertDatabaseHas('telegram_notification_logs', [
            'event' => 'system.test',
            'status' => 'pending',
            'chat_id' => '100000001',
        ]);
        Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    }

    public function test_job_uses_bounded_retries_and_backoff(): void
    {
        $job = new SendTelegramNotificationJob(1);

        $this->assertSame(4, $job->tries);
        $this->assertSame([30, 120, 600], $job->backoff);
        $this->assertSame('default', $job->queue);
    }

    private function log(array $overrides = []): TelegramNotificationLog
    {
        return TelegramNotificationLog::create(array_merge([
            'event' => TelegramNotificationEvent::OrderCreated->value,
            'dedupe_key' => 'order:99:created',
            'chat_id' => '100000001',
            'recipient_id' => TelegramRecipient::first()->id,
            'status' => 'pending',
            'attempts' => 0,
            'parse_mode' => 'HTML',
            'message' => '🛒 سفارش جدید',
        ], $overrides));
    }
}
