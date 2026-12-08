<?php

namespace Tests\Feature;

use App\Livewire\Admin\AccountCreate as AdminAccountCreate;
use App\Livewire\Agent\AccountCreate as AgentAccountCreate;
use App\Models\Accounts;
use App\Models\Group;
use App\Models\Nas;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\AccountProvisioningService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class AccountCreationRedesignTest extends TestCase
{
    private User $manager;

    private User $agent;

    private Group $wireguardGroup;

    private Group $radiusGroup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('password')->nullable();
            $table->string('role')->default('customer');
            $table->integer('creator')->default(0);
            $table->boolean('is_active')->default(true);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('sub_agent_markup', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('first_login')->default(0);
            $table->integer('sort_order')->default(0);
            $table->bigInteger('group_volume')->default(0);
            $table->integer('charge_id')->nullable();
            $table->string('expire_type')->default('days');
            $table->string('expire_value')->default('30');
            $table->integer('multi_login')->default(1);
            $table->bigInteger('price')->default(200000);
            $table->bigInteger('price_reseler')->default(150000);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->string('service_group')->default('l2tp_cisco');
            $table->unsignedInteger('group_id')->default(0);
            $table->unsignedInteger('creator')->default(0);
            $table->string('email')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_hidden_groups', function (Blueprint $table) {
            $table->id();
            $table->integer('agent_id');
            $table->integer('group_id');
        });

        Schema::create('nas', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('ipaddress')->nullable();
            $table->string('l2tp_address')->nullable();
            $table->string('server_location')->nullable();
            $table->text('server_type')->default('l2tp');
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('financial', function (Blueprint $table) {
            $table->id();
            $table->integer('creator')->default(0);
            $table->integer('for');
            $table->string('type');
            $table->integer('price');
            $table->boolean('approved')->default(1);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('wireguard_users', function (Blueprint $table) {
            $table->id();
            $table->string('profile_name')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->integer('server_id');
            $table->string('public_key')->nullable();
            $table->text('client_private_key')->nullable();
            $table->string('user_ip')->nullable();
            $table->string('config_limit')->default('10M/10M');
            $table->bigInteger('rx')->default(0);
            $table->bigInteger('tx')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });

        $this->manager = $this->makeUser('manager');
        $this->agent = $this->makeUser('agent');

        DB::table('financial')->insert([
            'creator' => $this->agent->id,
            'for' => $this->agent->id,
            'type' => 'plus',
            'price' => 500000,
            'approved' => 1,
        ]);

        $this->wireguardGroup = Group::create([
            'name' => 'وایرگارد - 10 گیگابایت - 1 ماهه',
            'group_volume' => 10,
            'price' => 300000,
            'price_reseler' => 200000,
            'multi_login' => 1,
            'sort_order' => 1,
        ]);

        $this->radiusGroup = Group::create([
            'name' => 'حجمی - 20 گیگابایت - 1 ماهه',
            'group_volume' => 20,
            'price' => 270000,
            'price_reseler' => 180000,
            'multi_login' => 3,
            'sort_order' => 2,
        ]);

        Nas::create([
            'name' => 'S20-Germany',
            'ipaddress' => '185.126.15.205',
            'l2tp_address' => 's20.arta20.xyz',
            'server_location' => 'آلمان',
            'server_type' => json_encode(['wireguard', 'l2tp']),
            'is_enabled' => 1,
        ]);

        Nas::create([
            'name' => 'L2TP-France',
            'ipaddress' => '185.126.15.198',
            'l2tp_address' => 's2.arta20.xyz',
            'server_location' => 'فرانسه',
            'server_type' => 'l2tp',
            'is_enabled' => 1,
        ]);
    }

    private function makeUser(string $role, int $creator = 0): User
    {
        return User::create([
            'name' => $role . ' user',
            'role' => $role,
            'creator' => $creator,
            'is_active' => 1,
        ]);
    }

    private function fakeProvisioning(int $expectedCalls = 1): void
    {
        $service = Mockery::mock(AccountProvisioningService::class)->makePartial();
        $service->shouldReceive('createFullAccount')->times($expectedCalls)->andReturnUsing(function (array $userData, array $configData, $existingUserId = null) {
            $account = Accounts::create([
                'username' => $configData['username'],
                'password' => $configData['password'],
                'service_group' => $configData['service_group'],
                'group_id' => $configData['group_id'],
                'creator' => $existingUserId ?? 0,
            ]);

            if ($configData['service_group'] === 'wireguard') {
                WireGuardUsers::create([
                    'profile_name' => 'preview_' . $account->id,
                    'user_id' => $account->id,
                    'server_id' => 1,
                    'public_key' => 'public-key',
                    'client_private_key' => 'private-key',
                    'user_ip' => '10.0.0.' . $account->id,
                    'is_enabled' => 1,
                ]);
            }

            return $account;
        });

        $this->app->instance(AccountProvisioningService::class, $service);
    }

    private function adminForm(string $protocol = 'l2tp_cisco', int $groupId = 0, string $username = 'admin_new'): Testable
    {
        return Livewire::test(AdminAccountCreate::class)
            ->set('creator', $this->manager->id)
            ->set('service_group', $protocol)
            ->set('group_id', $groupId ?: $this->radiusGroup->id)
            ->set('customer_id', 'new')
            ->set('newCustomerName', 'مشتری آزمایشی')
            ->set('username', $username)
            ->set('password', '123456')
            ->set('payFromAgentWallet', false)
            ->set('payFromUserWallet', false);
    }

    private function agentForm(string $protocol = 'l2tp_cisco', int $groupId = 0, string $username = 'agent_new'): Testable
    {
        return Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', $protocol)
            ->set('group_id', $groupId ?: $this->radiusGroup->id)
            ->set('customer_id', 'new')
            ->set('newCustomerName', 'مشتری آزمایشی')
            ->set('username', $username)
            ->set('password', '123456');
    }

    public function test_both_panels_render_wireguard_and_the_merged_radius_service(): void
    {
        $this->actingAs($this->manager);
        $admin = Livewire::test(AdminAccountCreate::class);
        $admin->assertSee('WireGuard')->assertSee('L2TP / OpenVPN')->assertDontSee('V2Ray');

        $this->actingAs($this->agent);
        $agent = Livewire::test(AgentAccountCreate::class);
        $agent->assertSee('WireGuard')->assertSee('L2TP / OpenVPN')->assertDontSee('V2Ray');
    }

    public function test_protocol_specific_fields_follow_the_selection(): void
    {
        $this->actingAs($this->manager);

        $component = Livewire::test(AdminAccountCreate::class)
            ->assertDontSee('سرور وایرگارد')
            ->call('setServiceGroup', 'wireguard')
            ->assertSee('سرور وایرگارد')
            ->assertSee('S20-Germany')
            ->call('setServiceGroup', 'l2tp_cisco')
            ->assertDontSee('سرور وایرگارد')
            ->assertSee('شبکه رادیوس');

        $this->assertTrue($component->instance()->protocolMeta('wireguard')['needs_server']);
        $this->assertFalse($component->instance()->protocolMeta('l2tp_cisco')['needs_server']);
        $this->assertFalse($component->instance()->protocolMeta('openvpn')['needs_server']);
    }

    public function test_protocol_change_with_entered_data_requires_confirmation(): void
    {
        $this->actingAs($this->agent);

        $component = Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'wireguard')
            ->set('username', 'keep_me')
            ->set('password', '123456')
            ->set('group_id', $this->wireguardGroup->id)
            ->call('requestProtocolChange', 'l2tp_cisco')
            ->assertSet('service_group', 'wireguard')
            ->assertSet('pendingProtocol', 'l2tp_cisco')
            ->assertSee('تغییر پروتکل به L2TP / OpenVPN');

        $component->call('cancelProtocolChange')
            ->assertSet('pendingProtocol', null)
            ->assertSet('username', 'keep_me');

        $component->call('requestProtocolChange', 'l2tp_cisco')
            ->call('confirmProtocolChange')
            ->assertSet('service_group', 'l2tp_cisco')
            ->assertSet('pendingProtocol', null)
            ->assertSet('username', '')
            ->assertSet('group_id', '');
    }

    public function test_step_status_and_progress_are_computed_live(): void
    {
        $this->actingAs($this->manager);

        $component = Livewire::test(AdminAccountCreate::class)->set('service_group', 'l2tp_cisco');
        $states = $component->instance()->stepStates();
        $this->assertSame('completed', $states[1]);
        $this->assertSame('pending', $states[2]);

        $component->set('username', 'live_user')
            ->set('password', '123456')
            ->set('group_id', $this->radiusGroup->id)
            ->set('newCustomerName', 'مشتری زنده');

        $states = $component->instance()->stepStates();
        $this->assertSame('completed', $states[2]);
        $this->assertSame('completed', $states[3]);
        $this->assertSame('completed', $states[4]);

        $progress = $component->instance()->progressData($states);
        $this->assertSame(4, $progress['completed']);
        $this->assertSame(100, $progress['percent']);
        $this->assertTrue($progress['ready']);
    }

    public function test_plan_lists_are_scoped_to_the_selected_protocol(): void
    {
        $this->actingAs($this->agent);

        Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'wireguard')
            ->set('username', 'plan_user')
            ->set('password', '123456')
            ->call('advanceCurrentStep')
            ->assertSee('وایرگارد - 10 گیگابایت - 1 ماهه')
            ->assertDontSee('حجمی - 20 گیگابایت - 1 ماهه')
            ->call('setServiceGroup', 'l2tp_cisco')
            ->assertSee('حجمی - 20 گیگابایت - 1 ماهه')
            ->assertDontSee('وایرگارد - 10 گیگابایت - 1 ماهه');
    }

    public function test_live_summary_reflects_selected_plan_and_price(): void
    {
        $this->actingAs($this->agent);
        $price = (float) $this->radiusGroup->getFinalPriceFor($this->agent);

        Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'l2tp_cisco')
            ->set('group_id', $this->radiusGroup->id)
            ->assertSee('خلاصه اکانت')
            ->assertSee($this->radiusGroup->name)
            ->assertSee(number_format($price));
    }

    public function test_admin_can_create_radius_and_wireguard_with_separate_results(): void
    {
        $this->actingAs($this->manager);
        $this->fakeProvisioning(2);

        $radius = $this->adminForm('l2tp_cisco', $this->radiusGroup->id, 'admin_radius')->call('submitAccount');
        $radius->assertHasNoErrors()
            ->assertSet('isSuccessModalOpen', true)
            ->assertSet('createdAccountsList.0.service_group', 'l2tp_cisco')
            ->assertSet('createdAccountsList.0.protocol_name', 'L2TP / OpenVPN')
            ->assertSee('اکانت با موفقیت ساخته شد')
            ->assertSee('ساخت اکانت دیگر');

        $wireguard = $this->adminForm('wireguard', $this->wireguardGroup->id, 'admin_wireguard')
            ->set('wg_server_id', 1)
            ->call('submitAccount');

        $wireguard->assertHasNoErrors()
            ->assertSet('createdAccountsList.0.service_group', 'wireguard')
            ->assertSee('دانلود فایل کانفیگ');

        $created = $wireguard->get('createdAccountsList');
        $this->assertStringContainsString('download-wg', (string) $created[0]['config_url']);
        $this->assertStringContainsString('S20-Germany', (string) $created[0]['server_name']);
    }

    public function test_agent_can_create_l2tp_and_wireguard_for_their_own_customer(): void
    {
        $this->actingAs($this->agent);
        $customer = $this->makeUser('customer', $this->agent->id);
        $this->fakeProvisioning(2);

        $l2tp = $this->agentForm('l2tp_cisco', $this->radiusGroup->id, 'agent_l2tp')
            ->set('customer_id', (string) $customer->id)
            ->call('submitAccount');

        $l2tp->assertHasNoErrors()->assertSet('isSuccessModalOpen', true);
        $this->assertSame($customer->id, Accounts::where('username', 'agent_l2tp')->firstOrFail()->creator);

        $wireguard = $this->agentForm('wireguard', $this->wireguardGroup->id, 'agent_wg')
            ->set('customer_id', 'me')
            ->set('wg_server_id', 1)
            ->call('submitAccount');

        $wireguard->assertHasNoErrors();
        $created = $wireguard->get('createdAccountsList');
        $this->assertSame('wireguard', $created[0]['service_group']);
        $this->assertSame('S20-Germany', $created[0]['server_name']);
        $this->assertSame('185.126.15.205', (string) $created[0]['server_host']);
        $this->assertSame([], $created[0]['connection_hosts']);
    }

    public function test_l2tp_result_lists_the_real_radius_servers(): void
    {
        $this->actingAs($this->agent);
        $this->fakeProvisioning();

        $component = $this->agentForm('l2tp_cisco', $this->radiusGroup->id, 'agent_radius')
            ->set('customer_id', 'me')
            ->call('submitAccount')
            ->assertHasNoErrors();

        $created = $component->get('createdAccountsList');
        $this->assertSame('L2TP / OpenVPN', $created[0]['protocol_name']);
        $this->assertGreaterThanOrEqual(2, count($created[0]['connection_hosts']));
        $this->assertContains('s2.arta20.xyz', array_column($created[0]['connection_hosts'], 'host'));
    }

    public function test_validation_errors_are_inline_and_mark_the_matching_steps(): void
    {
        $this->actingAs($this->agent);

        $component = Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'l2tp_cisco')
            ->call('createAccounts')
            ->assertHasErrors(['group_id', 'username', 'password', 'newCustomerName'])
            ->assertSee('انتخاب تعرفه الزامی است.')
            ->assertSee('صدور انجام نشد');

        $states = $component->instance()->stepStates();
        $this->assertSame('error', $states[2]);
        $this->assertSame('error', $states[3]);
    }

    public function test_technical_failure_is_hidden_behind_a_friendly_message_with_details(): void
    {
        $this->actingAs($this->agent);

        $service = Mockery::mock(AccountProvisioningService::class)->makePartial();
        $service->shouldReceive('createFullAccount')->once()->andThrow(new \Error('SQLSTATE[HY000] connection lost'));
        $this->app->instance(AccountProvisioningService::class, $service);

        $component = $this->agentForm('l2tp_cisco', $this->radiusGroup->id, 'agent_fail')
            ->set('customer_id', 'me')
            ->call('createAccounts')
            ->assertSet('isErrorModalOpen', true)
            ->assertSet('isSuccessModalOpen', false)
            ->assertSee('جزئیات فنی برای پیگیری')
            ->assertSee('SQLSTATE[HY000] connection lost');

        $this->assertSame('ساخت اکانت انجام نشد. لطفاً دوباره تلاش کنید یا با پشتیبانی تماس بگیرید.', $component->get('errorMessage'));
    }

    public function test_duplicate_submit_is_ignored_while_a_request_is_in_flight(): void
    {
        $this->actingAs($this->agent);

        $service = Mockery::mock(AccountProvisioningService::class)->makePartial();
        $service->shouldNotReceive('createFullAccount');
        $this->app->instance(AccountProvisioningService::class, $service);

        $this->agentForm('l2tp_cisco', $this->radiusGroup->id, 'agent_double')
            ->set('customer_id', 'me')
            ->set('isSubmitting', true)
            ->call('createAccounts')
            ->assertSet('isSuccessModalOpen', false);
    }

    public function test_reseller_customer_list_is_limited_to_own_customers(): void
    {
        $otherAgent = $this->makeUser('agent');
        $own = $this->makeUser('customer', $this->agent->id);
        $foreign = $this->makeUser('customer', $otherAgent->id);
        $own->update(['name' => 'مشتری خودم']);
        $foreign->update(['name' => 'مشتری نماینده دیگر']);

        $this->actingAs($this->agent);
        $agentOptions = Livewire::test(AgentAccountCreate::class)->instance()->render()->getData()['customerOptions'];
        $agentLabels = array_column($agentOptions, 'label');
        $this->assertContains('مشتری خودم', $agentLabels);
        $this->assertNotContains('مشتری نماینده دیگر', $agentLabels);

        $this->actingAs($this->manager);
        $adminOptions = Livewire::test(AdminAccountCreate::class)->instance()->render()->getData()['customerOptions'];
        $adminLabels = array_column($adminOptions, 'label');
        $this->assertContains('مشتری خودم', $adminLabels);
        $this->assertContains('مشتری نماینده دیگر', $adminLabels);
    }

    public function test_disabled_protocol_cannot_be_selected(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->string('group')->nullable();
            $table->text('value')->nullable();
            $table->string('type')->nullable();
        });
        DB::table('settings')->insert(['key' => 'CREATE_WG_ACCOUNT', 'value' => '0']);

        $this->actingAs($this->manager);

        $component = Livewire::test(AdminAccountCreate::class)
            ->call('requestProtocolChange', 'wireguard')
            ->assertHasErrors(['service_group'])
            ->assertSet('service_group', '');

        $this->assertFalse($component->instance()->protocolMeta('wireguard')['enabled']);
    }

    public function test_form_opens_one_step_and_collapses_completed_steps(): void
    {
        $this->actingAs($this->agent);

        $component = Livewire::test(AgentAccountCreate::class);

        $this->assertSame('', $component->get('service_group'));
        $this->assertSame(1, $component->get('activeStep'));
        $component->assertSee('سرویس موردنظر را انتخاب کنید')->assertDontSee('سرور وایرگارد');

        $component->call('setServiceGroup', 'wireguard');
        $this->assertSame(2, $component->get('activeStep'));
        $component->assertSee('سرور وایرگارد')->assertSee('ویرایش');

        $component->set('username', 'step_user')
            ->set('password', '123456')
            ->call('advanceCurrentStep');

        $this->assertSame(3, $component->get('activeStep'));
        $component->assertSee('حالت صدور');

        $component->set('group_id', $this->wireguardGroup->id)
            ->set('customer_id', 'me')
            ->call('advanceCurrentStep');

        $this->assertSame(4, $component->get('activeStep'));
        $component->assertSee('بررسی نهایی');

        $component->call('openStep', 1);
        $this->assertSame(1, $component->get('activeStep'));
        $this->assertTrue($component->get('editingStep'));
        $component->assertSee('سرویس موردنظر را انتخاب کنید');
    }

    public function test_plan_tabs_split_volume_and_unlimited_plans(): void
    {
        Group::create([
            'name' => 'نامحدود - 1 ماهه - 3 مگابیت',
            'group_volume' => 0,
            'price' => 250000,
            'price_reseler' => 170000,
            'multi_login' => 1,
            'sort_order' => 3,
        ]);

        $this->actingAs($this->agent);

        $component = Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'l2tp_cisco')
            ->set('username', 'tabs_user')
            ->set('password', '123456')
            ->call('advanceCurrentStep');

        $this->assertSame(3, $component->get('activeStep'));
        $this->assertSame('volume', $component->get('planTab'));
        $component->assertSee('حجمی - 20 گیگابایت - 1 ماهه')
            ->assertDontSee('نامحدود - 1 ماهه - 3 مگابیت');

        $component->call('setPlanTab', 'unlimited')
            ->assertSee('نامحدود - 1 ماهه - 3 مگابیت')
            ->assertDontSee('حجمی - 20 گیگابایت - 1 ماهه');

        $counts = $component->instance()->render()->getData()['planTabCounts'];
        $this->assertSame(1, $counts['volume']);
        $this->assertSame(1, $counts['unlimited']);

        $component->set('group_id', $this->radiusGroup->id)
            ->call('setPlanTab', 'unlimited')
            ->assertSet('group_id', '');
    }

    public function test_customer_list_is_limited_to_five_and_searchable(): void
    {
        $target = null;

        foreach (range(1, 7) as $i) {
            $customer = $this->makeUser('customer', $this->agent->id);
            $customer->update(['name' => 'مشتری شماره ' . $i, 'phone' => '0912000000' . $i]);
            if ($i === 1) {
                $target = $customer;
            }
        }

        $archive = $this->makeUser('customer', $this->agent->id);
        $archive->update(['name' => '🗂️ آرشیو اکانت‌های من', 'email' => 'archive_' . $this->agent->id . '@local.system']);

        $this->actingAs($this->agent);
        $component = Livewire::test(AgentAccountCreate::class);

        $options = $component->instance()->render()->getData()['customerOptions'];
        $this->assertCount(7, $options);
        $this->assertNotContains('🗂️ آرشیو اکانت‌های من', array_column($options, 'label'));
        $labels = array_column($options, 'label');
        $this->assertNotContains('مشتری شماره 1', $labels);

        $component->set('customerSearch', 'مشتری شماره 1');
        $options = $component->instance()->render()->getData()['customerOptions'];
        $this->assertCount(3, $options);
        $this->assertContains('مشتری شماره 1', array_column($options, 'label'));

        $component->call('selectCustomer', (string) $target->id);
        $this->assertSame((string) $target->id, (string) $component->get('customer_id'));
        $this->assertSame('', $component->get('customerSearch'));
    }

    public function test_wireguard_single_creation_requires_explicit_credentials(): void
    {
        $this->actingAs($this->agent);

        $service = Mockery::mock(AccountProvisioningService::class)->makePartial();
        $service->shouldNotReceive('createFullAccount');
        $this->app->instance(AccountProvisioningService::class, $service);

        Livewire::test(AgentAccountCreate::class)
            ->call('setServiceGroup', 'wireguard')
            ->set('group_id', $this->wireguardGroup->id)
            ->set('customer_id', 'me')
            ->call('createAccounts')
            ->assertHasErrors(['username', 'password']);

        $this->assertSame(0, Accounts::count());
    }
}
