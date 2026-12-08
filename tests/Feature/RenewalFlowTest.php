<?php

namespace Tests\Feature;

use App\Livewire\Shared\RenewServicePage;
use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Models\Nas;
use App\Models\RenewalOperation;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\Renewal\AccountAccessService;
use App\Services\Renewal\RenewalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class RenewalFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable()->unique();
            $t->string('password')->nullable();
            $t->string('role')->default('customer');
            $t->unsignedInteger('creator')->default(0);
            $t->boolean('is_active')->default(true);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('sub_agent_markup', 5, 2)->default(0);
            $t->string('telegram_id')->nullable();
            $t->timestamps();
        });

        Schema::create('groups', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('service_group', 30)->nullable();
            $t->integer('first_login')->default(0);
            $t->integer('sort_order')->default(0);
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
            $t->timestamps();
        });

        Schema::create('agent_hidden_groups', function (Blueprint $t) {
            $t->id();
            $t->integer('agent_id');
            $t->integer('group_id');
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

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('ipaddress')->nullable();
            $t->string('l2tp_address')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->text('server_type')->default('l2tp');
            $t->string('mikrotik_domain')->nullable();
            $t->integer('mikrotik_port')->default(443);
            $t->string('mikrotik_username')->nullable();
            $t->string('mikrotik_password')->nullable();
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
            $t->bigInteger('rx')->default(0);
            $t->bigInteger('tx')->default(0);
            $t->boolean('is_enabled')->default(true);
            $t->timestamps();
        });

        Schema::create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username')->nullable();
            $t->timestamp('acctstarttime')->nullable();
            $t->timestamp('acctstoptime')->nullable();
            $t->timestamp('acctupdatetime')->nullable();
            $t->string('acctterminatecause')->nullable();
        });

        Schema::create('radcheck', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('attribute');
            $t->string('op');
            $t->string('value');
        });

        Schema::create('radreply', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('attribute');
            $t->string('op')->default('=');
            $t->string('value');
            $t->timestamps();
        });

        Schema::create('renewal_operations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id')->index();
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('actor_role', 30)->nullable();
            $t->string('type', 20)->default('renewal');
            $t->string('status', 20)->default('processing');
            $t->string('request_token', 80)->nullable()->unique();
            $t->unsignedInteger('from_group_id')->nullable();
            $t->unsignedInteger('to_group_id')->nullable();
            $t->string('from_service_group', 30)->nullable();
            $t->string('to_service_group', 30)->nullable();
            $t->timestamp('from_expire_date')->nullable();
            $t->timestamp('to_expire_date')->nullable();
            $t->decimal('price', 15, 2)->default(0);
            $t->text('payload')->nullable();
            $t->text('failure_reason')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });
    }

    private function user(string $role, int $creator = 0, array $attributes = []): User
    {
        // forceCreate keeps this test helper independent from any mass
        // assignment state left behind by other test classes.
        return User::forceCreate(array_merge([
            'name' => $role . ' ' . Str::random(4),
            'phone' => '09' . random_int(100000000, 999999999),
            'email' => Str::random(8) . '@example.test',
            'password' => Hash::make('secret'),
            'role' => $role,
            'creator' => $creator,
            'is_active' => 1,
        ], $attributes));
    }

    private function group(string $protocol, string $planType = 'volume', array $attributes = []): Group
    {
        return Group::forceCreate(array_merge([
            'name' => strtoupper($protocol) . ' ' . $planType . ' ' . Str::random(3),
            'service_group' => $protocol,
            'first_login' => 1,
            'sort_order' => 0,
            'group_volume' => $planType === 'volume' ? 100 : 0,
            'charge_id' => 0,
            'group_type' => $planType === 'volume' ? 'both' : 'expire',
            'price' => 200000,
            'price_reseler' => 100000,
            'expire_type' => 'days',
            'expire_value' => '30',
            'multi_login' => 1,
            'is_enabled' => 1,
        ], $attributes));
    }

    private function credit(User $user, int $amount): void
    {
        Financial::forceCreate([
            'creator' => 1,
            'for' => $user->id,
            'type' => 'plus',
            'price' => $amount,
            'approved' => 1,
            'description' => 'test credit',
        ]);
    }

    private function account(User $customer, Group $group, array $attributes = []): Accounts
    {
        $account = Accounts::forceCreate(array_merge([
            'username' => 'acc' . Str::lower(Str::random(6)),
            'password' => 'pass1234',
            'name' => $customer->name,
            'group_id' => $group->id,
            'creator' => $customer->id,
            'service_group' => $group->resolvedServiceGroup(),
            'multi_login' => 1,
            'expire_type' => 'days',
            'expire_value' => '10',
            'expire_date' => now()->addDays(5),
            'first_login' => now()->subDays(5),
            'expire_set' => 1,
            'usage' => 1234,
            'max_usage' => 100000,
            'is_enabled' => 1,
        ], $attributes));

        DB::table('user_accounts')->insert([
            'user_id' => $customer->id,
            'account_id' => $account->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $account;
    }

    private function wgServer(): Nas
    {
        return Nas::forceCreate([
            'name' => 'WG Test',
            'ipaddress' => '10.0.0.1',
            'l2tp_address' => '1.2.3.4',
            'is_enabled' => 1,
            'server_type' => 'wireguard',
            'mikrotik_domain' => 'router.test',
            'mikrotik_port' => 443,
            'mikrotik_username' => 'admin',
            'mikrotik_password' => 'secret',
        ]);
    }

    private function l2tpServer(): Nas
    {
        return Nas::forceCreate([
            'name' => 'L2TP Test',
            'ipaddress' => '10.0.0.2',
            'l2tp_address' => '5.6.7.8',
            'is_enabled' => 1,
            'server_type' => 'l2tp',
        ]);
    }

    private function fakeRouter(array &$peers, bool $failCreate = false, bool $failDelete = false): void
    {
        Http::fake(function ($request) use (&$peers, $failCreate, $failDelete) {
            $url = $request->url();
            $method = strtoupper($request->method());

            if (str_contains($url, '/system/package')) {
                return Http::response([['version' => '7.15']], 200);
            }

            if (str_contains($url, '/interface/wireguard/peers') && $method === 'GET') {
                return Http::response(array_values($peers), 200);
            }

            if (str_contains($url, '/interface/wireguard/peers') && in_array($method, ['POST', 'PUT'], true)) {
                if ($failCreate) {
                    return Http::response(['error' => 'router rejected peer'], 500);
                }
                $key = 'new-' . count($peers) . '-' . random_int(100, 999);
                $peers[] = [
                    '.id' => '*new',
                    'public-key' => $key,
                    'allowed-address' => '12.11.10.2/32',
                    'interface' => 'ROS_WG_USERS',
                ];

                return Http::response(['.id' => '*new'], 201);
            }

            if (str_contains($url, '/interface/wireguard/peers/') && $method === 'DELETE') {
                if ($failDelete) {
                    return Http::response(['error' => 'router rejected delete'], 500);
                }
                $id = urldecode(basename((string) parse_url($url, PHP_URL_PATH)));
                $peers = array_values(array_filter($peers, fn ($peer) => (string) ($peer['.id'] ?? '') !== $id));

                return Http::response('', 204);
            }

            if (str_contains($url, '/interface/wireguard') && $method === 'GET') {
                return Http::response([['public-key' => 'server-public-key', 'listen-port' => '51820']], 200);
            }

            if (str_contains($url, '/queue/simple') && $method === 'GET') {
                return Http::response([], 200);
            }

            if (str_contains($url, '/queue/simple') && in_array($method, ['POST', 'PUT'], true)) {
                return Http::response(['.id' => '*2'], 201);
            }

            return Http::response(['ok' => true], 200);
        });
    }

    private function addWgConfig(Accounts $account, Nas $server): WireGuardUsers
    {
        return WireGuardUsers::forceCreate([
            'profile_name' => 'wg' . $account->id,
            'user_id' => $account->id,
            'server_id' => $server->id,
            'public_key' => 'old-public-key',
            'client_private_key' => 'old-private-key',
            'user_ip' => '12.11.10.2',
            'config_limit' => '10M/10M',
            'is_enabled' => 1,
        ]);
    }

    public function test_page_defaults_to_current_protocol_group_and_plan_type(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $group = $this->group('wireguard', 'volume', ['name' => 'WG Volume 30d', 'first_login' => 0]);
        $account = $this->account($customer, $group);
        $this->actingAs($agent);

        Livewire::test(RenewServicePage::class, ['id' => $account->id])
            ->assertSet('protocol', 'wireguard')
            ->assertSet('planType', 'volume')
            ->assertSet('groupId', $group->id)
            ->assertSee('WG Volume 30d')
            ->assertSee('Current Service: WireGuard');
    }

    public function test_same_protocol_renewal_preserves_wireguard_identity_and_extends_expiry(): void
    {
        $agent = $this->user('manager');
        $customer = $this->user('customer');
        $server = $this->wgServer();
        $group = $this->group('wireguard', 'volume', ['first_login' => 0]);
        $account = $this->account($customer, $group);
        $config = $this->addWgConfig($account, $server);
        $oldExpire = $account->expire_date->copy();
        $peers = [[
            '.id' => '*old',
            'public-key' => $config->public_key,
            'allowed-address' => $config->user_ip . '/32',
            'interface' => 'ROS_WG_USERS',
        ]];
        $this->fakeRouter($peers);

        $result = app(RenewalService::class)->execute($account, $group, $agent, [
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account->refresh();
        $config->refresh();
        $this->assertSame('old-public-key', $config->public_key);
        $this->assertSame('12.11.10.2', $config->user_ip);
        $this->assertTrue($account->expire_date->greaterThan($oldExpire));
        $this->assertSame(0, (int) $account->usage);
        $this->assertSame(1, RenewalOperation::where('type', 'renewal')->where('status', 'completed')->count());
    }

    public function test_first_login_activated_renewal_keeps_activation_and_sets_real_expiry(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $group = $this->group('wireguard', 'volume', ['first_login' => 1]);
        $account = $this->account($customer, $group, [
            'first_login' => now()->subDays(10),
            'expire_set' => 1,
            'expire_date' => now()->addDays(5),
        ]);
        $this->actingAs($admin);

        $result = app(RenewalService::class)->execute($account, $group, $admin, [
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account->refresh();
        $this->assertNotNull($account->expire_date);
        $this->assertSame(1, (int) $account->expire_set);
        $this->assertNotNull($account->first_login);
        $this->assertTrue($account->expire_date->isFuture());
    }

    public function test_pending_first_login_renewal_stays_pending(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $group = $this->group('wireguard', 'volume', ['first_login' => 1]);
        $account = $this->account($customer, $group, [
            'first_login' => null,
            'expire_set' => 0,
            'expire_date' => null,
        ]);
        $this->actingAs($admin);

        $result = app(RenewalService::class)->execute($account, $group, $admin, [
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account->refresh();
        $this->assertNull($account->expire_date);
        $this->assertSame(0, (int) $account->expire_set);
    }

    public function test_protocol_change_requires_explicit_confirmation(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $wg = $this->group('wireguard', 'volume');
        $l2tp = $this->group('l2tp_cisco', 'volume', ['name' => 'L2TP 30d']);
        $server = $this->wgServer();
        $this->l2tpServer();
        $account = $this->account($customer, $wg);
        $this->addWgConfig($account, $server);
        $this->actingAs($admin);

        $result = app(RenewalService::class)->execute($account, $l2tp, $admin, [
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertFalse($result['status']);
        $this->assertTrue($result['requires_confirmation'] ?? false);
        $this->assertSame('wireguard', $account->fresh()->service_group);
        $this->assertSame(1, WireGuardUsers::where('user_id', $account->id)->count());
    }

    public function test_wireguard_to_l2tp_migration_removes_peer_and_records_history(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $wg = $this->group('wireguard', 'volume');
        $l2tp = $this->group('l2tp_cisco', 'volume', ['name' => 'L2TP 30d']);
        $server = $this->wgServer();
        $this->l2tpServer();
        $account = $this->account($customer, $wg);
        $config = $this->addWgConfig($account, $server);
        $peers = [[
            '.id' => '*old',
            'public-key' => $config->public_key,
            'allowed-address' => $config->user_ip . '/32',
            'interface' => 'ROS_WG_USERS',
        ]];
        $this->fakeRouter($peers);
        $this->actingAs($admin);

        $result = app(RenewalService::class)->execute($account, $l2tp, $admin, [
            'confirm_migration' => true,
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account->refresh();
        $this->assertSame('l2tp_cisco', $account->service_group);
        $this->assertSame($l2tp->id, $account->group_id);
        $this->assertSame(0, WireGuardUsers::where('user_id', $account->id)->count());
        $this->assertSame(0, count($peers));
        $operation = RenewalOperation::where('account_id', $account->id)->latest('id')->first();
        $this->assertSame('migration', $operation->type);
        $this->assertSame('completed', $operation->status);
        $this->assertSame('wireguard', $operation->from_service_group);
        $this->assertSame('l2tp_cisco', $operation->to_service_group);
    }

    public function test_l2tp_to_wireguard_migration_creates_new_config(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $l2tp = $this->group('l2tp_cisco', 'volume');
        $wg = $this->group('wireguard', 'volume', ['name' => 'WG 30d']);
        $this->wgServer();
        $account = $this->account($customer, $l2tp);
        $peers = [];
        $this->fakeRouter($peers);
        $this->actingAs($admin);

        $result = app(RenewalService::class)->execute($account, $wg, $admin, [
            'confirm_migration' => true,
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account->refresh();
        $this->assertSame('wireguard', $account->service_group);
        $config = WireGuardUsers::where('user_id', $account->id)->first();
        $this->assertNotNull($config);
        $this->assertNotEmpty($config->public_key);
        $this->assertSame('migration', RenewalOperation::where('account_id', $account->id)->latest('id')->first()->type);
    }

    public function test_migration_creation_failure_leaves_old_service_and_balance_intact(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $l2tp = $this->group('l2tp_cisco', 'volume');
        $wg = $this->group('wireguard', 'volume');
        $this->wgServer();
        $account = $this->account($customer, $l2tp);
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $peers = [];
        $this->fakeRouter($peers, failCreate: true);
        $this->actingAs($agent);

        $result = app(RenewalService::class)->execute($account, $wg, $agent, [
            'confirm_migration' => true,
            'pay_from_agent_wallet' => true,
            'pay_from_user_wallet' => true,
        ]);

        $this->assertFalse($result['status']);
        $account->refresh();
        $this->assertSame('l2tp_cisco', $account->service_group);
        $this->assertSame(0, WireGuardUsers::where('user_id', $account->id)->count());
        $this->assertSame(500000, $customer->fresh()->balance);
        $this->assertSame(500000, $agent->fresh()->balance);
        $this->assertSame('failed', RenewalOperation::where('account_id', $account->id)->latest('id')->first()->status);
    }

    public function test_available_groups_are_filtered_by_protocol_plan_type_and_hidden_agent_rules(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $wgVolume = $this->group('wireguard', 'volume', ['name' => 'WG Volume']);
        $wgUnlimited = $this->group('wireguard', 'unlimited', ['name' => 'WG Unlimited', 'group_volume' => 0]);
        $l2tpVolume = $this->group('l2tp_cisco', 'volume', ['name' => 'L2TP Volume']);
        $disabled = $this->group('wireguard', 'volume', ['name' => 'WG Disabled', 'is_enabled' => 0]);
        $hidden = $this->group('wireguard', 'volume', ['name' => 'WG Hidden']);
        DB::table('agent_hidden_groups')->insert(['agent_id' => $agent->id, 'group_id' => $hidden->id]);
        $account = $this->account($customer, $wgVolume);
        $this->actingAs($agent);

        $service = app(RenewalService::class);
        $names = $service->availableGroups($account, $agent, 'wireguard', 'volume')->pluck('name')->all();

        $this->assertContains('WG Volume', $names);
        $this->assertNotContains('WG Unlimited', $names);
        $this->assertNotContains('L2TP Volume', $names);
        $this->assertNotContains('WG Disabled', $names);
        $this->assertNotContains('WG Hidden', $names);
    }

    public function test_admin_reseller_and_customer_renewal_pages_render(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $admin = $this->user('manager');
        $group = $this->group('wireguard', 'volume');
        $account = $this->account($customer, $group);
        $this->wgServer();

        $this->actingAs($admin);
        $this->get(route('admin.accounts.renew', $account->id))->assertOk();

        $this->actingAs($agent);
        $this->get(route('reseller.accounts.renew', $account->id))->assertOk();

        $this->actingAs($customer);
        $this->get(route('customer.services.renew', $account->id))->assertOk();
    }

    public function test_migration_warning_is_shown_before_ui_execution(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $wg = $this->group('wireguard', 'volume');
        $l2tp = $this->group('l2tp_cisco', 'volume', ['name' => 'L2TP UI']);
        $wgServer = $this->wgServer();
        $this->l2tpServer();
        $account = $this->account($customer, $wg);
        $config = $this->addWgConfig($account, $wgServer);
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $peers = [[
            '.id' => '*old',
            'public-key' => $config->public_key,
            'allowed-address' => $config->user_ip . '/32',
            'interface' => 'ROS_WG_USERS',
        ]];
        $this->fakeRouter($peers);
        $this->actingAs($agent);

        $component = Livewire::test(RenewServicePage::class, ['id' => $account->id])
            ->call('selectProtocol', 'l2tp_cisco')
            ->call('selectGroup', $l2tp->id)
            ->call('submit')
            ->assertSet('showMigrationWarning', true);

        $this->assertSame('wireguard', $account->fresh()->service_group);
        $this->assertSame(1, WireGuardUsers::where('user_id', $account->id)->count());

        $component->call('confirmMigration');
        $this->assertSame('l2tp_cisco', $account->fresh()->service_group);
        $this->assertNotNull($component->get('success'));
    }

    public function test_wireguard_to_l2tp_delete_failure_keeps_old_service_and_balance(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $wg = $this->group('wireguard', 'volume');
        $l2tp = $this->group('l2tp_cisco', 'volume');
        $wgServer = $this->wgServer();
        $this->l2tpServer();
        $account = $this->account($customer, $wg);
        $config = $this->addWgConfig($account, $wgServer);
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $peers = [[
            '.id' => '*old',
            'public-key' => $config->public_key,
            'allowed-address' => $config->user_ip . '/32',
            'interface' => 'ROS_WG_USERS',
        ]];
        $this->fakeRouter($peers, failDelete: true);
        $this->actingAs($agent);

        $result = app(RenewalService::class)->execute($account, $l2tp, $agent, [
            'confirm_migration' => true,
            'pay_from_agent_wallet' => true,
            'pay_from_user_wallet' => true,
        ]);

        $this->assertFalse($result['status']);
        $this->assertSame('wireguard', $account->fresh()->service_group);
        $this->assertSame(1, WireGuardUsers::where('user_id', $account->id)->count());
        $this->assertSame(1, count($peers));
        $this->assertSame(500000, $customer->fresh()->balance);
        $this->assertSame(500000, $agent->fresh()->balance);
    }

    public function test_l2tp_monthly_plan_uses_calendar_month_and_correct_expiry(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $group = $this->group('l2tp_cisco', 'volume', [
            'first_login' => 0,
            'expire_type' => 'month',
            'expire_value' => '1',
        ]);
        $account = $this->account($customer, $group, [
            'expire_date' => \Carbon\Carbon::parse('2026-01-01 12:00:00'),
            'expired' => 1,
            'expire_set' => 1,
        ]);
        $this->actingAs($admin);
        $this->travelTo(\Carbon\Carbon::parse('2026-01-15 12:00:00'));

        $result = app(RenewalService::class)->execute($account, $group, $admin, [
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account->refresh();
        $this->assertSame('2026-02-15 12:00:00', $account->expire_date->format('Y-m-d H:i:s'));
        $this->assertSame(1, (int) $account->expire_set);
    }

    public function test_unlimited_plan_clears_quota_and_updates_allowed_users(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $old = $this->group('l2tp_cisco', 'volume', ['multi_login' => 1]);
        $new = $this->group('l2tp_cisco', 'unlimited', [
            'name' => 'L2TP Unlimited 3 users',
            'group_volume' => 0,
            'multi_login' => 3,
        ]);
        $account = $this->account($customer, $old);
        $this->actingAs($admin);

        $result = app(RenewalService::class)->execute($account, $new, $admin, [
            'pay_from_agent_wallet' => false,
            'pay_from_user_wallet' => false,
        ]);

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account->refresh();
        $this->assertSame(0, (int) $account->max_usage);
        $this->assertSame(3, (int) $account->multi_login);
        $this->assertSame($new->id, $account->group_id);
    }

    public function test_idempotent_request_token_does_not_charge_twice(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $group = $this->group('l2tp_cisco', 'volume');
        $account = $this->account($customer, $group);
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $this->actingAs($agent);

        $token = (string) Str::uuid();
        $first = app(RenewalService::class)->execute($account, $group, $agent, [
            'request_token' => $token,
            'pay_from_agent_wallet' => true,
            'pay_from_user_wallet' => true,
        ]);
        $second = app(RenewalService::class)->execute($account->fresh(), $group, $agent, [
            'request_token' => $token,
            'pay_from_agent_wallet' => true,
            'pay_from_user_wallet' => true,
        ]);

        $this->assertTrue($first['status'], $first['message'] ?? '');
        $this->assertTrue($second['status'], $second['message'] ?? '');
        $this->assertTrue($second['idempotent'] ?? false);
        $this->assertSame(1, RenewalOperation::where('request_token', $token)->count());
        $this->assertSame(1, Financial::where('for', $customer->id)->where('type', 'minus')->count());
        $this->assertSame(1, Financial::where('for', $agent->id)->where('type', 'minus')->count());
    }

    public function test_legacy_wrapper_rejects_protocol_change_without_confirmation(): void
    {
        $admin = $this->user('manager');
        $customer = $this->user('customer');
        $wg = $this->group('wireguard', 'volume');
        $l2tp = $this->group('l2tp_cisco', 'volume');
        $this->wgServer();
        $this->l2tpServer();
        $account = $this->account($customer, $wg);
        $this->actingAs($admin);

        $result = \App\Services\VpnManagerService::rechargeAccount($account, $l2tp, false, $admin->id, false);

        $this->assertFalse($result['status']);
        $this->assertStringContainsString('تغییر نوع سرویس', $result['message']);
        $this->assertSame('wireguard', $account->fresh()->service_group);
    }

    public function test_disabled_current_group_is_replaced_with_compatible_plan(): void
    {
        $agent = $this->user('agent');
        $customer = $this->user('customer', $agent->id);
        $current = $this->group('wireguard', 'volume', ['name' => 'WG Old', 'is_enabled' => 0]);
        $alternative = $this->group('wireguard', 'volume', ['name' => 'WG New']);
        $account = $this->account($customer, $current);
        $this->actingAs($agent);

        Livewire::test(RenewServicePage::class, ['id' => $account->id])
            ->assertSet('groupId', $alternative->id)
            ->assertSee('گروه فعلی غیرفعال است');
    }

    public function test_customer_cannot_renew_another_customers_account(): void
    {
        $agent = $this->user('agent');
        $owner = $this->user('customer', $agent->id);
        $intruder = $this->user('customer', $agent->id);
        $group = $this->group('wireguard', 'volume');
        $account = $this->account($owner, $group);
        $this->actingAs($intruder);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(AccountAccessService::class)->assertCanManage($intruder, $account);
    }
}
