<?php

namespace Tests\Feature;

use App\Livewire\Admin\NotificationSettings;
use App\Models\TelegramBotSetting;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramRecipient;
use App\Models\User;
use App\Support\TelegramNotificationEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramSettingsPageTest extends TestCase
{
    use RefreshDatabase;

    private string $token = '987654321:AAH_ui_test_token_abcdefghijklmnopqrst';

    protected function setUp(): void
    {
        parent::setUp();

        $this->clearModelColumnCache();

        config([
            'telegram-notifications.enabled' => true,
            'telegram-notifications.token' => $this->token,
            'telegram-notifications.api_url' => 'https://api.telegram.org',
        ]);

        TelegramBotSetting::current()->update(['bot_token' => $this->token, 'enabled' => true]);
        TelegramRecipient::create(['name' => 'مدیر اصلی', 'chat_id' => '100000001', 'is_active' => true]);
    }

    public function test_only_admins_can_open_the_settings_page(): void
    {
        $customer = $this->user('customer');

        $this->actingAs($customer)
            ->get(route('admin.notifications.settings'))
            ->assertForbidden();
    }

    public function test_page_never_renders_the_full_bot_token(): void
    {
        $admin = $this->user('admin');

        $response = $this->actingAs($admin)->get(route('admin.notifications.settings'));

        $response->assertOk();
        $response->assertSee('تنظیمات اعلان‌های تلگرام');
        $response->assertDontSee($this->token);
        $response->assertSee(substr($this->token, -4));
    }

    public function test_admin_can_save_a_new_token_without_echoing_it_back(): void
    {
        $admin = $this->user('admin');
        $newToken = '111222333:AAH_new_token_abcdefghijklmnopqrstuvwx';

        Livewire::actingAs($admin)
            ->test(NotificationSettings::class)
            ->set('botToken', $newToken)
            ->call('saveBotSettings')
            ->assertHasNoErrors()
            ->assertSet('botToken', '');

        $this->assertSame($newToken, TelegramBotSetting::current()->fresh()->bot_token);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $admin = $this->user('admin');

        Livewire::actingAs($admin)
            ->test(NotificationSettings::class)
            ->set('botToken', 'not-a-token')
            ->call('saveBotSettings')
            ->assertHasErrors('botToken');
    }

    public function test_admin_can_add_and_toggle_recipients(): void
    {
        $admin = $this->user('admin');

        Livewire::actingAs($admin)
            ->test(NotificationSettings::class)
            ->set('recipientName', 'مدیر فنی')
            ->set('recipientChatId', '100000099')
            ->call('addRecipient')
            ->assertHasNoErrors();

        $recipient = TelegramRecipient::where('chat_id', '100000099')->first();
        $this->assertNotNull($recipient);

        Livewire::actingAs($admin)
            ->test(NotificationSettings::class)
            ->call('toggleRecipient', $recipient->id);

        $this->assertFalse($recipient->fresh()->is_active);
    }

    public function test_admin_can_toggle_an_event_and_change_its_template(): void
    {
        $admin = $this->user('admin');
        $key = str_replace('.', '_', TelegramNotificationEvent::OrderPaid->value);

        Livewire::actingAs($admin)
            ->test(NotificationSettings::class)
            ->set('events.'.$key.'.enabled', false)
            ->set('events.'.$key.'.template', 'قالب سفارشی {{ order_id }}')
            ->call('saveEvents')
            ->assertHasNoErrors();

        $setting = TelegramNotificationSetting::forEvent(TelegramNotificationEvent::OrderPaid)->fresh();
        $this->assertFalse($setting->enabled);
        $this->assertSame('قالب سفارشی {{ order_id }}', $setting->template);
    }

    public function test_test_connection_updates_bot_identity(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => 'cmorgh_alert_bot', 'first_name' => 'Cmorgh Alert']], 200),
        ]);

        $admin = $this->user('admin');

        Livewire::actingAs($admin)
            ->test(NotificationSettings::class)
            ->call('testConnection')
            ->assertSee('اتصال برقرار است');

        $settings = TelegramBotSetting::current()->fresh();
        $this->assertSame('cmorgh_alert_bot', $settings->bot_username);
        $this->assertTrue($settings->last_test_ok);
    }

    public function test_send_test_message_reaches_selected_recipient(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5]], 200),
        ]);

        $admin = $this->user('admin');
        $recipient = TelegramRecipient::first();

        Livewire::actingAs($admin)
            ->test(NotificationSettings::class)
            ->set('testRecipientId', (string) $recipient->id)
            ->call('sendTestMessage')
            ->assertSee('پیام تست');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage'));
        $this->assertNotNull(TelegramBotSetting::current()->fresh()->last_success_at);
    }

    public function test_events_tab_can_be_deep_linked(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)
            ->get(route('admin.notifications.settings', ['tab' => 'events']))
            ->assertOk()
            ->assertSee('مدیریت رویدادها');
    }

    public function test_cli_command_tests_connection_and_sends_to_a_chat(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['id' => 1, 'username' => 'cmorgh_alert_bot', 'message_id' => 8]], 200),
        ]);

        $this->artisan('telegram:test', ['--chat' => '100000001'])->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage'));
    }

    private function clearModelColumnCache(): void
    {
        $property = new \ReflectionProperty(Model::class, 'guardableColumns');
        $property->setAccessible(true);
        $property->setValue(null, []);
    }

    private function user(string $role): User
    {
        return User::withoutEvents(fn () => User::create([
            'name' => $role,
            'phone' => '0912'.random_int(1000000, 9999999),
            'role' => $role,
            'password' => 'secret123',
            'is_active' => 1,
        ]));
    }
}
