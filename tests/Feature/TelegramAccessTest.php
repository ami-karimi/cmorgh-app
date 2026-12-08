<?php

namespace Tests\Feature;

use App\Models\Accounts;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Telegram\Handlers\AdminReceiptReviewHandler;
use App\Telegram\Handlers\AdminStoreOrderHandler;
use App\Telegram\Handlers\AgentAccountActionHandler;
use App\Telegram\Handlers\WireguardHandler;
use App\Telegram\Services\BotAuth;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\User\User as TelegramUser;
use Tests\TestCase;

class TelegramAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('telegram_id')->nullable();
            $t->string('role')->default('customer');
            $t->unsignedInteger('creator')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('username')->nullable();
            $t->string('service_group')->default('l2tp_cisco');
            $t->unsignedInteger('creator')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->timestamps();
        });

        Schema::create('store_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('agent_id')->nullable();
            $t->unsignedBigInteger('group_id')->nullable();
            $t->string('status')->default('pending');
            $t->string('payment_method')->nullable();
            $t->timestamps();
        });

        Schema::create('financial', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('creator');
            $t->unsignedInteger('for');
            $t->string('type')->nullable();
            $t->integer('price')->default(0);
            $t->integer('approved')->default(0);
            $t->string('description')->nullable();
            $t->string('attachment')->nullable();
            $t->timestamps();
        });

        Schema::create('wireguard_users', function (Blueprint $t) {
            $t->id();
            $t->string('profile_name')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->integer('server_id');
            $t->string('public_key')->nullable();
            $t->text('client_private_key')->nullable();
            $t->string('user_ip')->nullable();
            $t->string('config_limit')->default('10M/10M');
            $t->boolean('is_enabled')->default(true);
            $t->timestamps();
        });

        // Eloquent caches the users columns per model across tests; other test
        // classes create a narrower users table without telegram_id.
        $guardable = new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'guardableColumns');
        $guardable->setAccessible(true);
        $guardable->setValue(null, []);
    }

    private function telegramUser(int $id): TelegramUser
    {
        $user = new TelegramUser();
        $user->id = $id;
        $user->is_bot = false;
        $user->first_name = 'Telegram ' . $id;

        return $user;
    }

    private function fakeBot(int $telegramId): Nutgram
    {
        $bot = Nutgram::fake();
        $bot->setCommonUser($this->telegramUser($telegramId));
        $bot->hearText('/start');
        $this->syncUpdate($bot);

        return $bot;
    }

    /** FakeNutgram stores the update in the running mode; handlers read Nutgram::$update. */
    private function syncUpdate(Nutgram $bot): void
    {
        $mode = $bot->getContainer()->get(\SergiX44\Nutgram\RunningMode\RunningMode::class);
        $modeProperty = new \ReflectionProperty($mode, 'update');
        $modeProperty->setAccessible(true);

        $botProperty = new \ReflectionProperty($bot, 'update');
        $botProperty->setAccessible(true);
        $botProperty->setValue($bot, $modeProperty->getValue($mode));
    }

    private function user(string $role, int $telegramId): User
    {
        return User::create([
            'name' => $role,
            'telegram_id' => (string) $telegramId,
            'role' => $role,
            'creator' => 0,
            'is_active' => 1,
        ]);
    }

    public function test_guest_cannot_start_admin_order_review(): void
    {
        $bot = $this->fakeBot(9001);
        $bot->hearText('🛒 سفارشات در انتظار');
        $this->syncUpdate($bot);

        (new AdminStoreOrderHandler())->startReview($bot);

        $bot->assertReplyMessage(['text' => '⛔ شما دسترسی به این بخش را ندارید.']);
    }

    public function test_guest_cannot_approve_admin_receipt(): void
    {
        $bot = $this->fakeBot(9002);
        $bot->hearCallbackQueryData('admin_handle_receipt:123:approve');
        $this->syncUpdate($bot);

        (new AdminReceiptReviewHandler())->handle($bot, 123, 'approve');

        $bot->assertReply('answerCallbackQuery', [
            'text' => '⛔ شما دسترسی به این بخش را ندارید.',
            'show_alert' => true,
        ]);
    }

    public function test_guest_cannot_download_wireguard_config(): void
    {
        $bot = $this->fakeBot(9003);
        $bot->hearCallbackQueryData('dl_wg_conf:5');
        $this->syncUpdate($bot);

        (new WireguardHandler())->downloadConf($bot, 5);

        $bot->assertReply('answerCallbackQuery', [
            'text' => '⛔ حساب شما فعال نیست یا به تلگرام متصل نشده است.',
            'show_alert' => true,
        ]);
        $bot->assertCalled('sendDocument', 0);
    }

    public function test_agent_cannot_download_another_agents_wireguard_config(): void
    {
        $owner = $this->user('agent', 9101);
        $other = $this->user('agent', 9102);
        $customer = User::create([
            'name' => 'customer', 'role' => 'customer', 'creator' => $owner->id, 'is_active' => 1,
        ]);
        $account = Accounts::create([
            'username' => 'wg_other', 'service_group' => 'wireguard', 'creator' => $customer->id, 'is_enabled' => 1,
        ]);

        $bot = $this->fakeBot(9102);
        $bot->hearCallbackQueryData('dl_wg_conf:' . $account->id);
        $this->syncUpdate($bot);

        (new WireguardHandler())->downloadConf($bot, $account->id);

        $bot->assertReply('answerCallbackQuery', [
            'text' => '⛔ شما دسترسی به این بخش را ندارید.',
            'show_alert' => true,
        ]);
        $bot->assertCalled('sendDocument', 0);
    }

    public function test_admin_sees_empty_order_and_receipt_queues(): void
    {
        $this->user('admin', 9401);

        $orderBot = $this->fakeBot(9401);
        $orderBot->hearText('🛒 سفارشات در انتظار');
        $this->syncUpdate($orderBot);
        (new AdminStoreOrderHandler())->startReview($orderBot);
        $orderBot->assertReplyMessage([
            'text' => "🎉 <b>تبریک!</b>\nهیچ سفارش بررسی‌نشده‌ای در فروشگاه وجود ندارد.",
        ]);

        $receiptBot = $this->fakeBot(9401);
        $receiptBot->hearText('🧾 بررسی فیش‌های واریزی');
        $this->syncUpdate($receiptBot);
        (new AdminReceiptReviewHandler())->startReview($receiptBot);
        $receiptBot->assertReplyMessage([
            'text' => '🎉 هیچ فیش واریزی در انتظاری وجود ندارد!',
        ]);
    }

    public function test_admin_handling_missing_order_and_receipt_is_safe(): void
    {
        $this->user('admin', 9402);

        $orderBot = $this->fakeBot(9402);
        $orderBot->hearCallbackQueryData('admin_handle_order:99999:approve');
        $this->syncUpdate($orderBot);
        (new AdminStoreOrderHandler())->handle($orderBot, 99999, 'approve');
        $orderBot->assertReply('answerCallbackQuery', [
            'text' => '❌ سفارش یافت نشد یا قبلاً پردازش شده است.',
            'show_alert' => true,
        ]);

        $receiptBot = $this->fakeBot(9402);
        $receiptBot->hearCallbackQueryData('admin_handle_receipt:99999:approve');
        $this->syncUpdate($receiptBot);
        (new AdminReceiptReviewHandler())->handle($receiptBot, 99999, 'approve');
        $receiptBot->assertReply('answerCallbackQuery', [
            'text' => '❌ فیش یافت نشد یا قبلاً بررسی شده است.',
            'show_alert' => true,
        ]);
    }

    public function test_owner_can_download_wireguard_config_via_bot(): void
    {
        $agent = $this->user('agent', 9403);
        $customer = User::create(['name' => 'customer', 'role' => 'customer', 'creator' => $agent->id, 'is_active' => 1]);
        $account = Accounts::create([
            'username' => 'wg_owner', 'service_group' => 'wireguard', 'creator' => $customer->id, 'is_enabled' => 1,
        ]);
        WireGuardUsers::create([
            'profile_name' => 'tgtest',
            'user_id' => $account->id,
            'server_id' => 1,
            'public_key' => 'pub',
            'user_ip' => '12.11.10.2',
            'config_limit' => '10M/10M',
            'is_enabled' => 1,
        ]);

        $path = public_path('configs/tgtest.conf');
        @mkdir(dirname($path), 0755, true);
        file_put_contents($path, "PrivateKey = test\n");

        try {
            $bot = $this->fakeBot(9403);
            $bot->hearCallbackQueryData('dl_wg_conf:' . $account->id);
            $this->syncUpdate($bot);

            (new WireguardHandler())->downloadConf($bot, $account->id);

            $bot->assertCalled('sendDocument', 1);
        } finally {
            @unlink($path);
        }
    }

    public function test_agent_account_access_is_not_inverted(): void
    {
        $agentA = $this->user('agent', 9201);
        $agentB = $this->user('agent', 9202);
        $customerA = User::create(['name' => 'customer A', 'role' => 'customer', 'creator' => $agentA->id, 'is_active' => 1]);
        $accountA = Accounts::create(['username' => 'acc_a', 'service_group' => 'l2tp_cisco', 'creator' => $customerA->id, 'is_enabled' => 1]);

        $method = new \ReflectionMethod(AgentAccountActionHandler::class, 'hasAccess');
        $method->setAccessible(true);
        $handler = new AgentAccountActionHandler();

        $this->assertTrue($method->invoke($handler, $agentA, $accountA));
        $this->assertFalse($method->invoke($handler, $agentB, $accountA));
    }

    public function test_bot_auth_admin_and_ownership_rules(): void
    {
        $manager = $this->user('manager', 9301);
        $agent = $this->user('agent', 9302);
        $other = $this->user('agent', 9303);
        $customer = User::create(['name' => 'customer', 'role' => 'customer', 'creator' => $agent->id, 'is_active' => 1]);
        $account = Accounts::create(['username' => 'auth_acc', 'service_group' => 'l2tp_cisco', 'creator' => $customer->id, 'is_enabled' => 1]);

        $this->assertTrue(BotAuth::canAccessAccount($manager, $account));
        $this->assertTrue(BotAuth::canAccessAccount($agent, $account));
        $this->assertFalse(BotAuth::canAccessAccount($other, $account));

        $bot = $this->fakeBot(9301);
        $this->assertNotNull(BotAuth::requireRole($bot, ['admin', 'manager']));

        $guestBot = $this->fakeBot(9999);
        $this->assertNull(BotAuth::requireRole($guestBot, ['admin', 'manager']));
    }
}
