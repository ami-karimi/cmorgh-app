<?php

namespace Tests\Feature;

use App\Livewire\Admin\AccountCreate as AdminAccountCreate;
use App\Livewire\Admin\AccountDetails as AdminAccountDetails;
use App\Livewire\Admin\AccountManager as AdminAccountManager;
use App\Livewire\Agent\AccountCreate as AgentAccountCreate;
use App\Livewire\Agent\AccountDetail as AgentAccountDetail;
use App\Livewire\Agent\AccountManager as AgentAccountManager;
use App\Livewire\Agent\FinancialManager as AgentFinancialManager;
use App\Livewire\Agent\SubAgentManager;
use App\Livewire\Customer\Dashboard as CustomerDashboard;
use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Models\User;
use App\Services\VpnManagerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AccountLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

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
            $t->integer('can_create_wg')->default(1);
            $t->integer('can_create_op')->default(1);
            $t->integer('can_create_v2')->default(1);
            $t->string('default_password')->nullable();
            $t->string('telegram_id')->nullable();
            $t->string('remember_token', 100)->nullable();
            // Columns added by the reconciliation/account-management migrations.
            $t->timestamp('disabled_at')->nullable();
            $t->timestamp('quota_exhausted_at')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->text('admin_note')->nullable();
            $t->json('admin_tags')->nullable();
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
            $t->unsignedBigInteger('store_order_id')->nullable();
            $t->string('entry_kind')->nullable();
            $t->unsignedBigInteger('top_up_request_id')->nullable();
            $t->unsignedBigInteger('bonus_topup_id')->nullable();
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

        Schema::create('agent_bank_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('type')->default('card');
            $t->string('bank_name')->nullable();
            $t->string('account_name')->nullable();
            $t->string('card_number')->nullable();
            $t->string('sheba_number')->nullable();
            $t->integer('is_show')->default(1);
            $t->string('account_number')->nullable();
            $t->timestamps();
        });

        Schema::create('agent_stores', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->boolean('is_active')->default(false);
            $t->string('title')->nullable();
            $t->string('support_id')->nullable();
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

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('user_id')->nullable();
            $t->string('action');
            $t->string('entity')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('old_value')->nullable();
            $t->text('new_value')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamps();
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('ipaddress')->nullable();
            $t->string('l2tp_address')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->text('server_type')->default('l2tp');
            $t->timestamps();
        });

        Schema::create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username')->nullable();
            $t->timestamp('acctstarttime')->nullable();
            $t->timestamp('acctstoptime')->nullable();
            $t->unsignedInteger('acctsessiontime')->nullable();
            $t->string('nasipaddress')->nullable();
            $t->string('framedipaddress')->nullable();
            $t->string('callingstationid')->nullable();
            $t->string('acctterminatecause')->nullable();
            $t->integer('saved')->default(0);
        });

        Schema::create('radpostauth', function (Blueprint $t) {
            $t->id();
            $t->string('username')->nullable();
            $t->string('pass')->nullable();
            $t->string('reply')->nullable();
            $t->string('message')->nullable();
            $t->timestamps();
        });

        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('content');
            $t->string('target')->default('all');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('service_statuses', function (Blueprint $t) {
            $t->id();
            $t->string('service_name');
            $t->string('status')->default('operational');
            $t->string('last_change_log')->nullable();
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

        Schema::create('store_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('agent_id')->nullable();
            $t->string('status')->default('pending');
            $t->decimal('price', 12, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('topup_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->integer('requested_amount')->default(0);
            $t->integer('unique_amount')->default(0);
            $t->integer('payable_amount')->default(0);
            $t->string('status')->default('pending');
            $t->timestamp('expires_at')->nullable();
            $t->string('purpose')->default('wallet');
            $t->unsignedBigInteger('store_order_id')->nullable();
            $t->integer('bonus_amount')->default(0);
            $t->timestamps();
        });
    }

    private function makeUser(string $role, int $creator = 0, array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => $role . ' ' . Str::random(4),
            'phone' => '09' . random_int(100000000, 999999999),
            'email' => Str::random(8) . '@example.test',
            'password' => Hash::make('secret'),
            'role' => $role,
            'creator' => $creator,
            'is_active' => 1,
        ], $attributes));
    }

    private function makeGroup(array $attributes = []): Group
    {
        return Group::create(array_merge([
            'name' => 'L2TP Test',
            'first_login' => 0,
            'sort_order' => 0,
            'group_volume' => 0,
            'charge_id' => 0,
            'group_type' => 'expire',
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
        Financial::create([
            'creator' => 2,
            'for' => $user->id,
            'type' => 'plus',
            'price' => $amount,
            'approved' => 1,
            'description' => 'test credit',
        ]);
    }

    private function makeAccount(User $customer, Group $group, array $attributes = []): Accounts
    {
        $account = Accounts::create(array_merge([
            'username' => 'acc' . Str::random(8),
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
        ], $attributes));

        DB::table('user_accounts')->insert([
            'user_id' => $customer->id,
            'account_id' => $account->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $account;
    }

    public function test_agent_creates_account_for_new_customer_and_charges_wholesale(): void
    {
        $agent = $this->makeUser('agent');
        $group = $this->makeGroup();
        $this->credit($agent, 500000);
        $this->actingAs($agent);

        $component = Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'l2tp_cisco')
            ->set('group_id', $group->id)
            ->set('username', 'agent_new_acc')
            ->set('password', '123456')
            ->set('customer_id', 'new')
            ->set('newCustomerName', 'New Customer')
            ->set('newCustomerPhone', '09120000001')
            ->set('newCustomerEmail', 'new@example.test')
            ->call('createAccounts');

        $component->assertHasNoErrors()->assertSet('isSuccessModalOpen', true);

        $customer = User::where('email', 'new@example.test')->firstOrFail();
        $account = Accounts::where('username', 'agent_new_acc')->firstOrFail();

        $this->assertSame('customer', $customer->role);
        $this->assertSame($agent->id, $customer->creator);
        $this->assertSame($customer->id, $account->creator);
        $this->assertSame($group->id, $account->group_id);
        $this->assertSame('l2tp_cisco', $account->service_group);
        $this->assertNotNull($account->expire_date);
        $this->assertDatabaseHas('user_accounts', ['user_id' => $customer->id, 'account_id' => $account->id]);
        $this->assertSame(400000, $agent->fresh()->balance);
        $this->assertSame(100000, (int) Financial::where('for', $agent->id)->where('type', 'minus')->sum('price'));
    }

    public function test_agent_bulk_creates_exact_count_and_uses_archive_customer(): void
    {
        $agent = $this->makeUser('agent');
        $group = $this->makeGroup();
        $this->credit($agent, 500000);
        $this->actingAs($agent);

        Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'l2tp_cisco')
            ->set('group_id', $group->id)
            ->call('setCreationType', 'bulk')
            ->set('bulkCount', 2)
            ->set('prefix', 'bulk')
            ->call('createAccounts')
            ->assertHasNoErrors();

        $this->assertSame(2, Accounts::count());
        $this->assertTrue(User::where('creator', $agent->id)
            ->where('email', 'archive_' . $agent->id . '@local.system')->exists());
        $this->assertSame(300000, $agent->fresh()->balance);
    }

    public function test_agent_cannot_issue_hidden_plan(): void
    {
        $agent = $this->makeUser('agent');
        $group = $this->makeGroup();
        $this->credit($agent, 500000);
        DB::table('agent_hidden_groups')->insert(['agent_id' => $agent->id, 'group_id' => $group->id]);
        $this->actingAs($agent);

        Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'l2tp_cisco')
            ->set('group_id', $group->id)
            ->set('username', 'hidden_acc')
            ->set('password', '123456')
            ->set('customer_id', 'new')
            ->set('newCustomerName', 'Hidden Customer')
            ->call('createAccounts')
            ->assertHasErrors(['group_id']);

        $this->assertSame(0, Accounts::count());
        $this->assertSame(500000, $agent->fresh()->balance);
    }

    public function test_agent_recharges_account_from_agent_wallet(): void
    {
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $account = $this->makeAccount($customer, $group);
        $oldExpire = \Carbon\Carbon::parse($account->expire_date);
        $this->credit($agent, 500000);
        $this->actingAs($agent);

        Livewire::test(AgentAccountDetail::class, ['id' => $account->id])
            ->set('selectedGroupId', $group->id)
            ->set('pay_from_agent_wallet', true)
            ->set('pay_from_user_wallet', false)
            ->call('confirmRecharge')
            ->assertHasNoErrors();

        $account->refresh();
        $this->assertSame(0, (int) $account->usage);
        $this->assertTrue(\Carbon\Carbon::parse($account->expire_date)->greaterThan($oldExpire));
        $this->assertSame(400000, $agent->fresh()->balance);
        $this->assertSame(0, (int) $customer->fresh()->balance);
    }

    public function test_agent_recharge_rolls_back_when_agent_has_no_balance(): void
    {
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $account = $this->makeAccount($customer, $group);
        $oldExpire = \Carbon\Carbon::parse($account->expire_date)->toDateTimeString();
        $this->actingAs($agent);

        Livewire::test(AgentAccountDetail::class, ['id' => $account->id])
            ->set('selectedGroupId', $group->id)
            ->set('pay_from_agent_wallet', true)
            ->set('pay_from_user_wallet', false)
            ->call('confirmRecharge')
            ->assertHasErrors(['wallet']);

        $account->refresh();
        $this->assertSame(1234, (int) $account->usage);
        $this->assertSame($oldExpire, \Carbon\Carbon::parse($account->expire_date)->toDateTimeString());
        $this->assertSame(0, Financial::count());
    }

    public function test_agent_edits_only_own_hierarchy_and_manager_list_hides_others(): void
    {
        $agentA = $this->makeUser('agent');
        $agentB = $this->makeUser('agent');
        $customerA = $this->makeUser('customer', $agentA->id);
        $customerB = $this->makeUser('customer', $agentB->id);
        $group = $this->makeGroup();
        $own = $this->makeAccount($customerA, $group);
        $other = $this->makeAccount($customerB, $group);
        $this->actingAs($agentA);

        Livewire::test(AgentAccountDetail::class, ['id' => $own->id])
            ->call('openEditModal')
            ->set('username', 'edited_own')
            ->set('password', 'newpass1')
            ->set('name', 'Edited Name')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('edited_own', $own->fresh()->username);

        Livewire::test(AgentAccountManager::class)
            ->assertSee('edited_own')
            ->assertDontSee($other->username);
    }

    public function test_admin_can_create_free_account_without_ledger_debit(): void
    {
        $manager = $this->makeUser('manager');
        $group = $this->makeGroup();
        $this->actingAs($manager);

        Livewire::test(AdminAccountManager::class)
            ->set('username', 'admin_free_acc')
            ->set('password', '123456')
            ->set('group_id', $group->id)
            ->set('multi_login', 1)
            ->call('save')
            ->assertHasNoErrors();

        $account = Accounts::where('username', 'admin_free_acc')->firstOrFail();
        $this->assertSame($manager->id, $account->creator);
        $this->assertSame(0, Financial::count());
        $this->assertTrue(DB::table('users_activity')->where('user_id', $account->id)->exists());
    }

    public function test_admin_provisioned_create_charges_manager_wholesale(): void
    {
        $manager = $this->makeUser('manager');
        $group = $this->makeGroup();
        $this->credit($manager, 500000);
        $this->actingAs($manager);

        Livewire::test(AdminAccountCreate::class)
            ->set('creator', $manager->id)
            ->set('group_id', $group->id)
            ->set('service_group', 'l2tp_cisco')
            ->set('creationType', 'single')
            ->set('customer_id', 'new')
            ->set('newCustomerName', 'Admin New Customer')
            ->set('newCustomerPhone', '09120000002')
            ->set('newCustomerEmail', 'adminnew@example.test')
            ->set('username', 'admin_prov_acc')
            ->set('password', '123456')
            ->set('payFromAgentWallet', true)
            ->set('payFromUserWallet', false)
            ->call('save')
            ->assertHasNoErrors();

        $account = Accounts::where('username', 'admin_prov_acc')->firstOrFail();
        $this->assertSame('l2tp_cisco', $account->service_group);
        $this->assertSame(400000, $manager->fresh()->balance);
        $this->assertNotNull($account->creator);
    }

    public function test_admin_can_edit_and_recharge_any_account(): void
    {
        $manager = $this->makeUser('manager');
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $account = $this->makeAccount($customer, $group);
        $this->credit($manager, 500000);
        $this->credit($customer, 500000);
        $this->actingAs($manager);

        Livewire::test(AdminAccountDetails::class, ['id' => $account->id])
            ->call('openEditModal')
            ->set('username', 'admin_edited')
            ->set('password', 'newpass2')
            ->set('group_id', $group->id)
            ->set('creator', $agent->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('admin_edited', $account->fresh()->username);
        $this->assertSame($agent->id, $account->fresh()->creator);
    }

    public function test_customer_can_change_own_password_and_recharge_own_account(): void
    {
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $account = $this->makeAccount($customer, $group);
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $this->actingAs($customer);

        Livewire::test(CustomerDashboard::class)
            ->set('changingPasswordAccountId', $account->id)
            ->set('newPassword', 'customernew')
            ->call('changePassword')
            ->assertHasNoErrors();

        $this->assertSame('customernew', $account->fresh()->password);

        Livewire::test(CustomerDashboard::class)
            ->set('selectedAccountId', $account->id)
            ->set('selectedGroupId', $group->id)
            ->call('confirmAccRecharge')
            ->assertHasNoErrors();

        $this->assertSame(300000, $customer->fresh()->balance);
        $this->assertSame(400000, $agent->fresh()->balance);
        $this->assertSame(0, (int) $account->fresh()->usage);
    }

    public function test_manual_subagent_balance_does_not_debit_upline_agent(): void
    {
        $agent = $this->makeUser('agent');
        $subAgent = $this->makeUser('sub_agent', $agent->id);
        $this->actingAs($agent);

        Livewire::test(SubAgentManager::class)
            ->set('editingAgentId', $subAgent->id)
            ->set('walletType', 'plus')
            ->set('walletAmount', 100000)
            ->call('processWalletTransaction')
            ->assertHasNoErrors();

        $this->assertSame(100000, $subAgent->fresh()->balance);
        $this->assertSame(0, $agent->fresh()->balance);
        $this->assertSame(1, Financial::count());
        $this->assertSame(0, Financial::where('for', $agent->id)->count());
    }

    public function test_agent_creates_account_for_existing_customer(): void
    {
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $this->credit($agent, 500000);
        $this->actingAs($agent);

        Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'l2tp_cisco')
            ->set('group_id', $group->id)
            ->set('username', 'exist_cust_acc')
            ->set('password', '123456')
            ->set('customer_id', (string) $customer->id)
            ->call('createAccounts')
            ->assertHasNoErrors()
            ->assertSet('isSuccessModalOpen', true);

        $account = Accounts::where('username', 'exist_cust_acc')->firstOrFail();
        $this->assertSame($customer->id, $account->creator);
        $this->assertDatabaseHas('user_accounts', ['user_id' => $customer->id, 'account_id' => $account->id]);
        $this->assertSame(400000, $agent->fresh()->balance);
    }

    public function test_agent_cannot_open_another_agents_account(): void
    {
        $agentA = $this->makeUser('agent');
        $agentB = $this->makeUser('agent');
        $customerB = $this->makeUser('customer', $agentB->id);
        $group = $this->makeGroup();
        $other = $this->makeAccount($customerB, $group);
        $this->actingAs($agentA);

        $this->get(route('reseller.accounts.show', $other->id))->assertForbidden();
    }

    public function test_agent_customer_picker_never_lists_another_resellers_customers(): void
    {
        $agentA = $this->makeUser('agent');
        $agentB = $this->makeUser('agent');
        $myCustomer = $this->makeUser('customer', $agentA->id, ['name' => 'Pickable Own Customer']);
        $this->makeUser('customer', $agentB->id, ['name' => 'Leaked Foreign Customer']);
        $group = $this->makeGroup();
        $account = $this->makeAccount($myCustomer, $group);
        $this->actingAs($agentA);

        Livewire::test(AgentAccountDetail::class, ['id' => $account->id])
            ->call('openEditModal')
            ->set('searchCustomer', 'Customer')
            ->assertSee('Pickable Own Customer')
            ->assertDontSee('Leaked Foreign Customer');
    }

    public function test_customer_cannot_change_password_of_another_account(): void
    {
        $agent = $this->makeUser('agent');
        $owner = $this->makeUser('customer', $agent->id);
        $intruder = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $account = $this->makeAccount($owner, $group);
        $this->actingAs($intruder);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::test(CustomerDashboard::class)
            ->set('changingPasswordAccountId', $account->id)
            ->set('newPassword', 'hacked1')
            ->call('changePassword');
    }

    public function test_admin_recharges_any_account_with_wallet_and_agent_charge(): void
    {
        $manager = $this->makeUser('manager');
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $account = $this->makeAccount($customer, $group);
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $this->actingAs($manager);

        Livewire::test(AdminAccountDetails::class, ['id' => $account->id])
            ->set('recharge_group_id', $group->id)
            ->set('pay_from_agent_wallet', true)
            ->call('confirmRecharge')
            ->assertHasNoErrors();

        $this->assertSame(300000, $customer->fresh()->balance);
        $this->assertSame(400000, $agent->fresh()->balance);
        $this->assertSame(0, (int) $account->fresh()->usage);
    }

    public function test_two_agent_payment_attempts_cannot_overdraw_wallet(): void
    {
        // SQLite runs these sequentially; the production row lock/atomic check
        // is the same code path. The second attempt must see the reduced balance.
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $group = $this->makeGroup();
        $account = $this->makeAccount($customer, $group);
        $this->credit($agent, 150000);

        $first = VpnManagerService::processCascadePayment($account, $group, $customer->id, false);
        $second = VpnManagerService::processCascadePayment($account, $group, $customer->id, false);

        $this->assertTrue($first['status']);
        $this->assertFalse($second['status']);
        $this->assertStringContainsString('موجودی', (string) $second['message']);
        $this->assertSame(50000, $agent->fresh()->balance);
        $this->assertSame(1, Financial::where('for', $agent->id)->where('type', 'minus')->count());
    }

    public function test_receipt_approval_does_not_debit_agent_wallet(): void
    {
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer', $agent->id);
        $receipt = Financial::create([
            'creator' => $customer->id,
            'for' => $customer->id,
            'type' => 'plus',
            'price' => 100000,
            'approved' => 0,
            'description' => 'customer receipt',
            'attachment' => 'attachments/financial/receipt.jpg',
        ]);
        $this->actingAs($agent);

        Livewire::test(AgentFinancialManager::class)
            ->call('toggleSubAgentReceipt', $receipt->id, 1)
            ->assertHasNoErrors();

        $this->assertSame(1, (int) $receipt->fresh()->approved);
        $this->assertSame(100000, $customer->fresh()->balance);
        $this->assertSame(0, $agent->fresh()->balance);
        $this->assertSame(0, Financial::where('for', $agent->id)->count());
    }
}
