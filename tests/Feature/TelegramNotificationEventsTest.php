<?php

namespace Tests\Feature;

use App\Events\TicketReplied;
use App\Jobs\SendTelegramNotificationJob;
use App\Models\Backup;
use App\Models\BankMessage;
use App\Models\StoreOrder;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationLog;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramRecipient;
use App\Models\TopupRequest;
use App\Models\User;
use App\Services\BankPaymentService;
use App\Services\SupportService;
use App\Support\TelegramNotificationEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TelegramNotificationEventsTest extends TestCase
{
    use RefreshDatabase;

    private string $token = '123456789:AAH_test_token_abcdefghijklmnopqrstu';

    protected function setUp(): void
    {
        parent::setUp();

        $this->clearModelColumnCache();

        config([
            'telegram-notifications.enabled' => true,
            'telegram-notifications.token' => $this->token,
            'telegram-notifications.api_url' => 'https://api.telegram.org',
        ]);

        TelegramBotSetting::current()->update(['bot_token' => null, 'enabled' => true]);
        TelegramRecipient::create(['name' => 'مدیر', 'chat_id' => '100000001', 'is_active' => true]);
    }

    public function test_new_store_order_creates_a_telegram_delivery(): void
    {
        Queue::fake();
        $customer = $this->customer();

        $order = $this->order($customer);

        $this->assertDatabaseHas('telegram_notification_logs', [
            'event' => TelegramNotificationEvent::OrderCreated->value,
            'chat_id' => '100000001',
        ]);
        $this->assertStringContainsString('#'.$order->id, (string) TelegramNotificationLog::first()->message);
        Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    }

    public function test_order_paid_and_cancelled_transitions_are_notified(): void
    {
        Queue::fake();
        $customer = $this->customer();
        $order = $this->order($customer);

        $order->update(['status' => 'paid', 'paid_at' => now()]);
        $order->update(['status' => 'cancelled']);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::OrderPaid->value]);
        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::OrderCancelled->value]);
    }

    public function test_disabled_order_event_is_not_sent(): void
    {
        Queue::fake();
        TelegramNotificationSetting::forEvent(TelegramNotificationEvent::OrderCreated)
            ->update(['enabled' => false]);
        $customer = $this->customer();

        $this->order($customer);

        $this->assertDatabaseMissing('telegram_notification_logs', ['event' => TelegramNotificationEvent::OrderCreated->value]);
        Queue::assertNothingPushed();
    }

    public function test_new_ticket_reply_and_close_are_notified(): void
    {
        Queue::fake();
        $customer = $this->customer();

        $ticket = SupportService::createTicket([
            'user_id' => $customer->id,
            'subject' => 'مشکل در سرویس',
            'initial_message' => 'سرویس قطع است.',
            'priority' => 'high',
        ]);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::TicketCreated->value]);
        $message = TelegramNotificationLog::where('event', TelegramNotificationEvent::TicketCreated->value)->first();
        $this->assertStringContainsString('بالا', (string) $message->message);

        $reply = $ticket->messages()->create([
            'user_id' => $customer->id,
            'message' => 'هنوز مشکل دارم.',
        ]);
        event(new TicketReplied($reply));

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::TicketReplied->value]);

        $ticket->update(['status' => 'closed', 'closed_at' => now()]);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::TicketClosed->value]);
    }

    public function test_user_registration_and_block_are_notified(): void
    {
        Queue::fake();

        $user = User::create([
            'name' => 'مشتری جدید',
            'phone' => '09120000001',
            'role' => 'customer',
            'password' => 'secret123',
            'is_active' => 1,
        ]);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::UserRegistered->value]);

        $user->update(['is_active' => 0]);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::UserBlocked->value]);
    }

    public function test_user_role_change_is_notified(): void
    {
        Queue::fake();
        $user = $this->customer();

        $user->update(['role' => 'agent']);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::UserRoleChanged->value]);
        $log = TelegramNotificationLog::where('event', TelegramNotificationEvent::UserRoleChanged->value)->first();
        $this->assertStringContainsString('نماینده فروش', (string) $log->message);
    }

    public function test_wallet_topup_completion_is_notified(): void
    {
        Queue::fake();
        $customer = $this->customer();

        $request = TopupRequest::create([
            'user_id' => $customer->id,
            'requested_amount' => 50000,
            'unique_amount' => 10,
            'payable_amount' => 500010,
            'status' => 'pending',
            'purpose' => 'wallet',
            'expires_at' => now()->addMinutes(20),
        ]);

        $request->update(['status' => 'completed', 'settled_at' => now()]);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::PaymentTopupSucceeded->value]);
    }

    public function test_telegram_failure_does_not_break_order_creation(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Gateway', 'error_code' => 502], 502),
        ]);

        $customer = $this->customer();

        $order = $this->order($customer);

        $this->assertDatabaseHas('store_orders', ['id' => $order->id, 'user_id' => $customer->id]);

        $log = TelegramNotificationLog::where('event', TelegramNotificationEvent::OrderCreated->value)->first();
        $this->assertNotNull($log);
        $this->assertNotSame('sent', $log->status);
        $this->assertNotNull($log->error);
        $this->assertNotNull(TelegramBotSetting::current()->fresh()->last_error);
    }

    public function test_backup_failure_is_notified(): void
    {
        Queue::fake();

        $backup = Backup::create([
            'type' => 'database',
            'disk' => 'local',
            'filename' => 'test.sql.gz',
            'path' => 'backups/test.sql.gz',
            'status' => 'running',
        ]);
        $backup->update(['status' => 'failed', 'error_message' => 'disk full']);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::BackupFailed->value]);
        $log = TelegramNotificationLog::where('event', TelegramNotificationEvent::BackupFailed->value)->first();
        $this->assertStringContainsString('disk full', (string) $log->message);
    }

    public function test_bank_transaction_without_a_matching_request_is_flagged_for_review(): void
    {
        Queue::fake();

        $message = BankMessage::create([
            'account_number' => '12345678',
            'deposit_amount' => 999999,
            'balance' => 0,
            'transaction_datetime' => now(),
            'processed' => false,
        ]);

        app(BankPaymentService::class)->processMessage($message->id);

        $this->assertDatabaseHas('telegram_notification_logs', ['event' => TelegramNotificationEvent::PaymentNeedsReview->value]);
    }

    private function clearModelColumnCache(): void
    {
        $property = new \ReflectionProperty(Model::class, 'guardableColumns');
        $property->setAccessible(true);
        $property->setValue(null, []);
    }

    private function customer(): User
    {
        return User::withoutEvents(fn () => User::create([
            'name' => 'مشتری آزمایشی',
            'phone' => '0912'.random_int(1000000, 9999999),
            'role' => 'customer',
            'password' => 'secret123',
            'is_active' => 1,
        ]));
    }

    private function order(User $customer): StoreOrder
    {
        return StoreOrder::create([
            'user_id' => $customer->id,
            'agent_id' => 0,
            'group_id' => 0,
            'price' => 120000,
            'status' => 'pending',
            'payment_method' => 'wallet',
            'fulfillment_state' => 'waiting',
        ]);
    }
}
