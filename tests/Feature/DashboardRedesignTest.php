<?php

namespace Tests\Feature;

use App\Dashboard\DashboardScope;
use App\Dashboard\Period;
use App\Livewire\Admin\Dashboard as AdminDashboard;
use App\Livewire\Agent\Dashboard as AgentDashboard;
use App\Models\User;
use App\Services\Dashboard\ActionCenterService;
use App\Services\Dashboard\DashboardMetricsService;
use App\Services\Dashboard\ServerMonitorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardRedesignTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['dashboard.cache_bump_throttle' => 0]);

        $this->createSchema();
        $this->seedDashboardData();
    }

    private function createSchema(): void
    {
        $schema = Schema::getFacadeRoot();

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('customer');
            $t->integer('is_active')->default(1);
            $t->integer('creator')->default(0);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->decimal('sub_agent_markup', 5, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->integer('creator')->nullable();
            $t->string('service_group')->default('l2tp_cisco');
            $t->boolean('is_enabled')->default(true);
            $t->integer('expired')->default(0);
            $t->timestamp('expire_date')->nullable();
            $t->integer('wg_server_id')->default(0);
            $t->string('username')->nullable();
            $t->bigInteger('usage')->default(0);
            $t->bigInteger('max_usage')->default(0);
            $t->timestamps();
        });

        Schema::create('store_orders', function (Blueprint $t) {
            $t->id();
            $t->integer('agent_id')->nullable();
            $t->integer('user_id')->nullable();
            $t->integer('group_id')->nullable();
            $t->integer('account_id')->nullable();
            $t->decimal('price', 12, 2)->default(0);
            $t->string('status')->default('pending');
            $t->string('fulfillment_state')->nullable();
            $t->text('fulfillment_error')->nullable();
            $t->string('payment_method')->default('receipt');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });

        Schema::create('groups', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->timestamps();
        });

        Schema::create('financial', function (Blueprint $t) {
            $t->id();
            $t->integer('creator')->default(0);
            $t->integer('for');
            $t->string('type')->nullable();
            $t->integer('approved')->default(1);
            $t->integer('price')->default(0);
            $t->string('entry_kind')->nullable();
            $t->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->string('number');
            $t->integer('user_id');
            $t->string('subject');
            $t->string('status')->default('new');
            $t->string('priority')->default('normal');
            $t->timestamp('last_reply_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('support_messages', function (Blueprint $t) {
            $t->id();
            $t->integer('ticket_id');
            $t->integer('user_id')->nullable();
            $t->text('message');
            $t->boolean('is_internal')->default(false);
            $t->timestamps();
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('ipaddress')->nullable();
            $t->string('l2tp_address')->nullable();
            $t->string('server_location')->nullable();
            $t->string('server_type')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->integer('in_app')->default(1);
            $t->integer('mikrotik_server')->default(0);
            $t->string('mikrotik_domain')->nullable();
            $t->string('mikrotik_port')->nullable();
            $t->timestamps();
        });

        Schema::create('system_health_issues', function (Blueprint $t) {
            $t->id();
            $t->string('service');
            $t->string('server_id')->nullable();
            $t->string('severity')->default('warning');
            $t->string('status')->default('open');
            $t->timestamp('detected_at')->nullable();
            $t->timestamps();
        });

        Schema::create('system_health_checks', function (Blueprint $t) {
            $t->id();
            $t->string('service');
            $t->string('status');
            $t->json('summary')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('service_statuses', function (Blueprint $t) {
            $t->id();
            $t->string('service_name');
            $t->string('status');
            $t->string('last_change_log')->nullable();
            $t->timestamps();
        });

        Schema::create('radacct', function (Blueprint $t) {
            $t->bigIncrements('radacctid');
            $t->string('username');
            $t->string('nasipaddress')->nullable();
            $t->timestamp('acctstarttime')->nullable();
            $t->timestamp('acctupdatetime')->nullable();
            $t->timestamp('acctstoptime')->nullable();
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

        Schema::create('failed_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('uuid')->nullable();
            $t->string('queue')->nullable();
            $t->text('payload')->nullable();
            $t->text('exception')->nullable();
            $t->timestamp('failed_at')->nullable();
        });

        Schema::create('backups', function (Blueprint $t) {
            $t->id();
            $t->string('status')->default('success');
            $t->timestamps();
        });

        unset($schema);
    }

    private function seedDashboardData(): void
    {
        $now = now();

        $this->admin = $this->makeUser(['name' => 'مدیر تست', 'role' => 'admin']);
        $this->agentA = $this->makeUser(['name' => 'نماینده الف', 'role' => 'agent', 'creator' => $this->admin->id]);
        $this->agentB = $this->makeUser(['name' => 'نماینده ب', 'role' => 'agent', 'creator' => $this->admin->id]);
        $this->customerA = $this->makeUser(['name' => 'مشتری الف', 'role' => 'customer', 'creator' => $this->agentA->id]);
        $this->customerB = $this->makeUser(['name' => 'مشتری ب', 'role' => 'customer', 'creator' => $this->agentB->id]);

        // Two paid orders for agent A, one broken order that must be alerted.
        \App\Models\StoreOrder::create([
            'agent_id' => $this->agentA->id, 'user_id' => $this->customerA->id, 'group_id' => null,
            'price' => 500000, 'status' => 'approved', 'fulfillment_state' => 'completed',
            'account_id' => 1, 'paid_at' => $now->copy()->subDay(), 'payment_method' => 'wallet',
        ]);
        \App\Models\StoreOrder::create([
            'agent_id' => $this->agentA->id, 'user_id' => $this->customerA->id, 'group_id' => null,
            'price' => 300000, 'status' => 'paid', 'fulfillment_state' => 'failed',
            'account_id' => null, 'paid_at' => $now->copy()->subHours(2), 'payment_method' => 'wallet',
        ]);
        \App\Models\StoreOrder::create([
            'agent_id' => $this->agentB->id, 'user_id' => $this->customerB->id, 'group_id' => null,
            'price' => 700000, 'status' => 'approved', 'fulfillment_state' => 'completed',
            'account_id' => 2, 'paid_at' => $now->copy()->subHours(3), 'payment_method' => 'wallet',
        ]);

        // Accounts: active, expiring soon, already expired but enabled.
        foreach ([
            ['creator' => $this->agentA->id, 'service_group' => 'l2tp_cisco', 'expire_date' => $now->copy()->addDays(2)],
            ['creator' => $this->agentA->id, 'service_group' => 'l2tp', 'expire_date' => $now->copy()->addMonth()],
            ['creator' => $this->agentA->id, 'service_group' => 'wireguard', 'expire_date' => $now->copy()->subDay()],
            ['creator' => $this->agentB->id, 'service_group' => 'l2tp_cisco', 'expire_date' => $now->copy()->addMonth()],
        ] as $index => $row) {
            \App\Models\Accounts::create($row + [
                'username' => 'acc' . $index, 'is_enabled' => 1, 'expired' => 0, 'wg_server_id' => 1,
            ]);
        }

        // Wallets: agent A is below the low balance threshold, agent B is fine.
        \App\Models\Financial::create(['for' => $this->agentA->id, 'type' => 'plus', 'approved' => 1, 'price' => 20000]);
        \App\Models\Financial::create(['for' => $this->agentB->id, 'type' => 'plus', 'approved' => 1, 'price' => 900000]);
        // A pending manual payment that needs review.
        \App\Models\Financial::create(['for' => $this->agentB->id, 'type' => 'plus', 'approved' => 0, 'price' => 120000]);

        // Support: one waiting for support, one waiting for the customer.
        \App\Models\SupportTicket::create(['number' => 'TKT-A', 'user_id' => $this->customerA->id, 'subject' => 'قطعی سرویس', 'status' => 'new', 'priority' => 'high', 'last_reply_at' => $now->copy()->subHours(30), 'created_at' => $now->copy()->subHours(31)]);
        \App\Models\SupportTicket::create(['number' => 'TKT-B', 'user_id' => $this->customerB->id, 'subject' => 'سوال', 'status' => 'answered', 'priority' => 'normal', 'last_reply_at' => $now->copy()->subHour(), 'created_at' => $now->copy()->subHours(5)]);
        \App\Models\SupportMessage::create(['ticket_id' => 1, 'user_id' => $this->customerA->id, 'message' => 'سلام']);
        \App\Models\SupportMessage::create(['ticket_id' => 2, 'user_id' => $this->agentB->id, 'message' => 'پاسخ']);

        // Infrastructure: one node up, one down, and an open integrity issue.
        \App\Models\Nas::create(['name' => 'DE-1', 'ipaddress' => '10.0.0.1', 'server_type' => '["l2tp","wireguard"]', 'is_enabled' => 1, 'mikrotik_server' => 0]);
        \App\Models\Nas::create(['name' => 'DE-2', 'ipaddress' => '10.0.0.2', 'server_type' => 'l2tp', 'is_enabled' => 1, 'mikrotik_server' => 0]);
        \Illuminate\Support\Facades\DB::table('system_health_issues')->insert(['service' => 'wireguard', 'server_id' => '1', 'severity' => 'warning', 'status' => 'open', 'detected_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        \Illuminate\Support\Facades\DB::table('users_activity')->insert(['by' => (string) $this->agentA->id, 'user_id' => 1, 'content' => 'اکانت ایجاد شد!', 'created_at' => $now, 'updated_at' => $now]);
    }

    private array $data = [];

    private function makeUser(array $attributes): User
    {
        return User::create($attributes + ['password' => bcrypt('secret'), 'is_active' => 1]);
    }

    private function metrics(DashboardScope $scope, string $period = 'last7'): array
    {
        return app(DashboardMetricsService::class)->build($scope, Period::resolve($period));
    }

    public function test_period_resolves_presets_and_previous_window(): void
    {
        $period = Period::resolve('last7');
        $this->assertSame('last7', $period->key);
        $this->assertSame(7, (int) $period->from->diffInDays($period->to) + 1);
        $this->assertCount(7, $period->buckets());

        $previous = $period->previous();
        $this->assertTrue($previous->to->lessThan($period->from));
        $this->assertSame(7, (int) $previous->from->diffInDays($previous->to) + 1);
    }

    public function test_custom_period_accepts_persian_digits_and_rejects_garbage(): void
    {
        $range = Period::custom('۱۴۰۵/۰۹/۰۱', '1405/09/10');
        $this->assertNotNull($range);
        $this->assertSame('1405/09/01', $range->jalaliFrom());
        $this->assertSame('1405/09/10', $range->jalaliTo());

        $this->assertNull(Period::custom('نه', '۰۱'));
        $this->assertNull(Period::custom('', ''));
    }

    public function test_admin_metrics_use_real_rows_and_group_protocols(): void
    {
        $metrics = $this->metrics(DashboardScope::admin());

        $this->assertSame(3, $metrics['summary']['sales']['success_count']);
        $this->assertSame(1500000.0, (float) $metrics['summary']['sales']['success_total']);
        $this->assertSame(4, $metrics['accounts']['total']);
        $this->assertSame(1, $metrics['accounts']['expiring']['next3']);
        $this->assertSame(1, $metrics['accounts']['expiring']['expired_recent']);
        $this->assertSame(1, $metrics['support']['waiting_support']);
        $this->assertSame(1, $metrics['support']['waiting_customer']);
        $this->assertSame(1, $metrics['support']['high_priority']);
        $this->assertSame(1, $metrics['support']['sla_breached']);

        $protocols = collect($metrics['accounts']['protocols'])->keyBy('label');
        $this->assertSame(3, $protocols['L2TP']['count'], 'l2tp and l2tp_cisco must merge into one bucket');
        $this->assertSame(1, $protocols['WireGuard']['count']);
    }

    public function test_action_center_flags_broken_order_and_low_balance_as_critical_or_high(): void
    {
        $metrics = $this->metrics(DashboardScope::admin());
        $alerts = app(ActionCenterService::class)->build(DashboardScope::admin(), Period::resolve('last7'), $metrics);

        $byKey = collect($alerts['alerts'])->keyBy('key');

        $this->assertTrue($byKey->has('orders_failed'));
        $this->assertSame('critical', $byKey['orders_failed']['severity']);
        $this->assertSame(1, $byKey['orders_failed']['count']);
        $this->assertSame('critical', $alerts['alerts'][0]['severity'], 'critical alerts must be listed first');

        $this->assertTrue($byKey->has('support_waiting'));
        $this->assertSame('high', $byKey['support_waiting']['severity']);

        $this->assertTrue($byKey->has('resellers_low_balance'));
        $this->assertSame(1, $byKey['resellers_low_balance']['count']);

        $this->assertTrue($byKey->has('accounts_expiring_3'));
        $this->assertTrue($byKey->has('accounts_expired_enabled'));
    }

    public function test_action_center_is_empty_when_nothing_needs_attention(): void
    {
        \App\Models\StoreOrder::query()->update(['status' => 'approved', 'fulfillment_state' => 'completed', 'account_id' => 9]);
        \App\Models\SupportTicket::query()->update(['status' => 'closed', 'closed_at' => now()]);
        \App\Models\Financial::query()->where('approved', 0)->update(['approved' => 1]);
        \App\Models\Accounts::query()->update(['expire_date' => now()->addMonths(2)]);
        \Illuminate\Support\Facades\DB::table('system_health_issues')->update(['status' => 'resolved']);
        \App\Models\Nas::query()->update(['is_enabled' => 0]);
        \App\Models\Financial::create(['for' => $this->agentA->id, 'type' => 'plus', 'approved' => 1, 'price' => 500000]);

        $metrics = $this->metrics(DashboardScope::admin());
        $alerts = app(ActionCenterService::class)->build(DashboardScope::admin(), Period::resolve('last7'), $metrics);

        $this->assertTrue($alerts['healthy'], 'unexpected alerts: ' . implode(',', array_column($alerts['alerts'], 'key')));
        $this->assertSame(0, $alerts['total_cases']);
    }

    public function test_reseller_scope_never_leaks_another_reseller_data(): void
    {
        $scope = DashboardScope::forReseller($this->agentA);
        $metrics = $this->metrics($scope);

        $this->assertSame(2, $metrics['summary']['sales']['success_count']);
        $this->assertSame(3, $metrics['accounts']['total']);

        $customerNames = collect($metrics['orders']['recent'])->pluck('customer')->all();
        $this->assertNotContains('مشتری ب', $customerNames);

        // SupportTicket::visibleTo() only shows a reseller their own tickets,
        // so customer tickets must not appear on the reseller dashboard.
        $this->assertSame(0, $metrics['support']['open']);
        $this->assertSame((int) $this->agentA->balance, (int) $metrics['wallet']['balance']);

        $payload = app(\App\Services\Dashboard\DashboardService::class)->payload($scope, Period::resolve('last7'));
        $html = view('livewire.agent.dashboard', [
            'payload' => $payload,
            'range' => Period::resolve('last7'),
            'error' => null,
            'expiryWindow' => '7',
            'accountView' => 'expiring',
        ])->render();

        $this->assertStringContainsString('داشبورد نمایندگی', $html);
        $this->assertStringNotContainsString('نماینده ب', $html);
        $this->assertStringNotContainsString('700,000', $html);
    }

    public function test_admin_dashboard_component_renders_action_center_and_charts(): void
    {
        $this->actingAs($this->admin);

        $html = Livewire::test(AdminDashboard::class)
            ->assertOk()
            ->assertSee('نیازمند بررسی و اقدام')
            ->assertSee('سفارش پرداخت‌شده بدون اکانت')
            ->html();

        $this->assertStringContainsString('dash-action-center', $html);
        $this->assertStringContainsString('data-dash-charts', $html);
        $this->assertStringContainsString('مرکز کنترل کسب‌وکار', $html);
    }

    public function test_reseller_dashboard_component_renders_and_stays_scoped(): void
    {
        $this->actingAs($this->agentA);

        $html = Livewire::test(AgentDashboard::class)
            ->assertOk()
            ->assertSee('دسترسی سریع')
            ->html();

        $this->assertStringContainsString('کیف پول', $html);
        $this->assertStringNotContainsString('نماینده ب', $html);
    }

    public function test_customer_cannot_open_admin_dashboard_component(): void
    {
        $this->actingAs($this->customerA);

        // The component re-checks the role in mount() in addition to the route
        // middleware, so a customer can never load the admin dashboard.
        $component = new AdminDashboard;

        try {
            $component->mount();
            $this->fail('A customer must not be able to mount the admin dashboard.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_dashboard_renders_professional_empty_states_on_an_empty_database(): void
    {
        foreach (['store_orders', 'accounts', 'financial', 'support_tickets', 'support_messages', 'users_activity', 'system_health_issues', 'nas', 'failed_jobs', 'backups'] as $table) {
            \Illuminate\Support\Facades\DB::table($table)->delete();
        }

        $this->actingAs($this->admin);

        Livewire::test(AdminDashboard::class)
            ->assertOk()
            ->assertSee('تیکت بازی وجود ندارد')
            ->assertSee('سفارشی ثبت نشده است')
            ->assertSee('اکانتی در این بازه منقضی نمی‌شود')
            ->assertSee('پایش زنده در حال حاضر داده‌ای برنگردانده است')
            // With no wallet movement the two resellers have a zero balance,
            // which is a real (not fabricated) low-credit alert.
            ->assertSee('اعتبار کم نمایندگان');
    }

    public function test_custom_jalali_range_filter_drives_the_whole_dashboard(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(AdminDashboard::class)
            ->set('customFrom', '۱۴۰۵/۰۹/۰۱')
            ->set('customTo', '۱۴۰۵/۰۹/۰۷')
            ->call('applyCustomRange')
            ->assertSet('period', 'custom')
            ->assertSet('customFrom', '1405/09/01')
            ->assertSet('customTo', '1405/09/07')
            ->assertHasNoErrors();
    }

    public function test_invalid_custom_range_is_rejected_without_changing_the_period(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(AdminDashboard::class)
            ->call('setPeriod', 'last30')
            ->set('customFrom', 'نامعتبر')
            ->set('customTo', '')
            ->call('applyCustomRange')
            ->assertSet('period', 'last30')
            ->assertHasErrors('customRange');
    }

    public function test_unknown_period_key_falls_back_to_today(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(AdminDashboard::class)
            ->call('setPeriod', 'not-a-real-period')
            ->assertSet('period', 'today');
    }

    public function test_cached_payload_is_invalidated_when_an_order_is_written(): void
    {
        $scope = DashboardScope::admin();
        $period = Period::resolve('last7');
        $service = app(\App\Services\Dashboard\DashboardService::class);

        $before = $service->payload($scope, $period)['metrics']['summary']['sales']['success_count'];
        $this->assertSame(3, $before);

        \App\Models\StoreOrder::create([
            'agent_id' => $this->agentA->id, 'user_id' => $this->customerA->id,
            'price' => 100000, 'status' => 'approved', 'fulfillment_state' => 'completed',
            'account_id' => 3, 'paid_at' => now(), 'payment_method' => 'wallet',
        ]);

        $after = $service->payload($scope, $period)['metrics']['summary']['sales']['success_count'];

        $this->assertSame(4, $after, 'a new paid order must invalidate the cached dashboard payload');
    }

    public function test_server_monitor_is_skipped_inside_tests_and_reports_unknown(): void
    {
        $snapshot = app(ServerMonitorService::class)->snapshot();
        $this->assertSame([], $snapshot['nodes']);

        $metrics = $this->metrics(DashboardScope::admin());
        $this->assertGreaterThan(0, $metrics['servers']['unknown']);
        $this->assertSame(0, $metrics['servers']['online']);
    }
}
