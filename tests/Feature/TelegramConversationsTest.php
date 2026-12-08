<?php

namespace Tests\Feature;

use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Models\User;
use App\Telegram\Conversations\CustomerOrderServiceConversation;
use App\Telegram\Conversations\CustomerRenewAccountConversation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\User\User as TelegramUser;
use Tests\TestCase;

class TelegramConversationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable()->unique();
            $t->string('telegram_id')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('customer');
            $t->unsignedInteger('creator')->default(0);
            $t->boolean('is_active')->default(true);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('sub_agent_markup', 5, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('groups', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->integer('first_login')->default(0);
            $t->bigInteger('group_volume')->default(0);
            $t->integer('charge_id')->default(0);
            $t->string('group_type')->default('expire');
            $t->bigInteger('price')->default(200000);
            $t->bigInteger('price_reseler')->default(100000);
            $t->string('expire_type')->default('days');
            $t->string('expire_value')->default('30');
            $t->bigInteger('exp_val_minute')->nullable();
            $t->integer('multi_login')->default(1);
            $t->boolean('is_enabled')->default(true);
            $t->timestamps();
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->integer('wg_server_id')->nullable()->default(0);
            $t->unsignedInteger('group_id')->default(0);
            $t->unsignedInteger('creator')->nullable();
            $t->string('username', 20)->nullable();
            $t->string('password')->nullable();
            $t->string('name')->nullable();
            $t->string('phonenumber', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('service_group')->default('l2tp_cisco');
            $t->integer('multi_login')->default(1);
            $t->string('expire_type')->default('days');
            $t->string('expire_value')->default('30');
            $t->timestamp('expire_date')->nullable();
            $t->dateTime('first_login')->nullable();
            $t->integer('expire_set')->default(0);
            $t->integer('exp_val_minute')->default(0);
            $t->bigInteger('usage')->default(0);
            $t->bigInteger('upload_usage')->default(0);
            $t->bigInteger('download_usage')->default(0);
            $t->bigInteger('max_usage')->default(0);
            $t->integer('limited')->default(0);
            $t->integer('in_app')->default(1);
            $t->string('role')->default('user');
            $t->integer('expired')->default(0);
            $t->integer('is_online')->default(0);
            $t->boolean('is_enabled')->default(true);
            $t->integer('can_create_wg')->default(1);
            $t->integer('can_create_op')->default(1);
            $t->integer('can_create_v2')->default(1);
            $t->string('default_password')->nullable();
            $t->string('telegram_id')->nullable();
            $t->string('remember_token', 100)->nullable();
            $t->timestamps();
        });

        Schema::create('user_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('account_id');
            $t->timestamps();
            $t->unique(['user_id', 'account_id']);
        });

        Schema::create('financial', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('creator');
            $t->unsignedInteger('for');
            $t->string('type')->nullable();
            $t->integer('price')->default(0);
            $t->integer('approved')->default(1);
            $t->string('description')->nullable();
            $t->string('attachment')->nullable();
            $t->string('entry_kind')->nullable();
            $t->unsignedBigInteger('store_order_id')->nullable();
            $t->unsignedBigInteger('top_up_request_id')->nullable();
            $t->timestamps();
        });

        Schema::create('agent_plan_prices', function (Blueprint $t) {
            $t->id();
            $t->bigInteger('agent_id');
            $t->bigInteger('group_id');
            $t->decimal('selling_price', 15, 2);
            $t->timestamps();
        });

        Schema::create('users_activity', function (Blueprint $t) {
            $t->id();
            $t->string('by')->nullable();
            $t->integer('user_id')->nullable();
            $t->string('content')->nullable();
            $t->integer('agent_view')->default(0);
            $t->integer('admin_view')->default(0);
            $t->timestamps();
        });
    }

    private function user(string $role, int $creator = 0, array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => $role . ' ' . Str::random(4),
            'phone' => '09' . random_int(100000000, 999999999),
            'email' => Str::random(8) . '@example.test',
            'telegram_id' => (string) random_int(1000000, 9999999),
            'password' => Hash::make('secret'),
            'role' => $role,
            'creator' => $creator,
            'is_active' => 1,
        ], $attributes));
    }

    private function group(): Group
    {
        return Group::create([
            'name' => 'L2TP Test',
            'first_login' => 0,
            'group_volume' => 0,
            'charge_id' => 0,
            'group_type' => 'expire',
            'price' => 200000,
            'price_reseler' => 100000,
            'expire_type' => 'days',
            'expire_value' => '30',
            'multi_login' => 1,
            'is_enabled' => 1,
        ]);
    }

    private function credit(User $user, int $amount): void
    {
        Financial::create([
            'creator' => 2,
            'for' => $user->id,
            'type' => 'plus',
            'price' => $amount,
            'approved' => 1,
            'description' => 'test credit',
        ]);
    }

    private function account(User $customer, Group $group): Accounts
    {
        $account = Accounts::create([
            'username' => 'conv' . Str::random(6),
            'password' => 'pass1234',
            'name' => $customer->name,
            'group_id' => $group->id,
            'creator' => $customer->id,
            'service_group' => 'l2tp_cisco',
            'multi_login' => 1,
            'expire_type' => 'days',
            'expire_value' => '10',
            'expire_date' => now()->addDays(5),
            'first_login' => now(),
            'expire_set' => 1,
            'usage' => 1234,
            'max_usage' => 100000,
            'is_enabled' => 1,
        ]);

        DB::table('user_accounts')->insert([
            'user_id' => $customer->id,
            'account_id' => $account->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $account;
    }

    private function telegramUser(int $id): TelegramUser
    {
        $user = new TelegramUser();
        $user->id = $id;
        $user->is_bot = false;
        $user->first_name = 'Customer';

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

    private function syncUpdate(Nutgram $bot): void
    {
        $mode = $bot->getContainer()->get(\SergiX44\Nutgram\RunningMode\RunningMode::class);
        $modeProperty = new \ReflectionProperty($mode, 'update');
        $modeProperty->setAccessible(true);

        $botProperty = new \ReflectionProperty($bot, 'update');
        $botProperty->setAccessible(true);
        $botProperty->setValue($bot, $modeProperty->getValue($mode));
    }

    public function test_customer_order_conversation_creates_account_and_charges_wallets(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id, ['telegram_id' => '50001']);
        $group = $this->group();
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);

        $telegramId = (int) $customer->telegram_id;
        $bot = $this->fakeBot($telegramId);
        $bot->hearText('🛍 سفارش سرویس جدید');
        $this->syncUpdate($bot);

        $conversation = CustomerOrderServiceConversation::begin($bot, $telegramId, $telegramId);

        $bot->hearCallbackQueryData('type:l2tp_cisco');
        $this->syncUpdate($bot);
        $conversation($bot);

        $bot->hearCallbackQueryData('buy_group:' . $group->id);
        $this->syncUpdate($bot);
        $conversation($bot);

        $bot->hearCallbackQueryData('confirm_buy');
        $this->syncUpdate($bot);
        $conversation($bot);

        $account = Accounts::where('creator', $customer->id)->firstOrFail();
        $this->assertSame($group->id, $account->group_id);
        $this->assertSame('l2tp_cisco', $account->service_group);
        $this->assertDatabaseHas('user_accounts', ['user_id' => $customer->id, 'account_id' => $account->id]);
        $this->assertSame(300000, $customer->fresh()->balance);
        $this->assertSame(400000, $agent->fresh()->balance);
        $this->assertSame(1, Financial::where('for', $agent->id)->where('type', 'minus')->count());
        $this->assertNotNull($account->expire_date);
    }

    public function test_customer_renew_conversation_extends_account_and_charges_wallets(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id, ['telegram_id' => '50002']);
        $group = $this->group();
        $account = $this->account($customer, $group);
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);

        $telegramId = (int) $customer->telegram_id;
        $bot = $this->fakeBot($telegramId);
        $bot->hearCallbackQueryData('cust_renew_acc:' . $account->id);
        $this->syncUpdate($bot);

        $conversation = CustomerRenewAccountConversation::begin($bot, $telegramId, $telegramId, [$account->id]);

        $bot->hearCallbackQueryData('confirm_renew');
        $this->syncUpdate($bot);
        $conversation($bot);

        $account->refresh();
        $this->assertSame(0, (int) $account->usage);
        $this->assertTrue(\Carbon\Carbon::parse($account->expire_date)->isFuture());
        $this->assertSame(300000, $customer->fresh()->balance);
        $this->assertSame(400000, $agent->fresh()->balance);
        $this->assertSame(1, Financial::where('for', $agent->id)->where('type', 'minus')->count());
    }
}
