<?php

namespace Tests\Feature;

use App\Livewire\Admin\AgentTopUp;
use App\Mobile\MobileNavigation;
use App\Mobile\MobileNavigationBadges;
use App\Models\AuditLog;
use App\Models\Financial;
use App\Models\StoreOrder;
use App\Models\SupportTicket;
use App\Models\TopupRequest;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class MobileNavigationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createSchema();
    }

    public function test_each_role_gets_its_own_bottom_navigation(): void
    {
        $admin = $this->makeUser('admin', 'مدیر');
        $reseller = $this->makeUser('agent', 'نماینده');
        $customer = $this->makeUser('customer', 'مشتری');

        $adminNav = MobileNavigation::for($admin);
        $resellerNav = MobileNavigation::for($reseller);
        $customerNav = MobileNavigation::for($customer);

        $this->assertSame(['داشبورد', 'تیکت‌ها', 'ایجاد اکانت', 'اکانت‌ها', 'بیشتر'], array_column($adminNav['items'], 'label'));
        $this->assertSame(['خانه', 'اکانت‌ها', 'ایجاد اکانت', 'مشتریان', 'بیشتر'], array_column($resellerNav['items'], 'label'));
        $this->assertSame(['خانه', 'سرویس‌ها', 'خرید سرویس', 'پشتیبانی', 'حساب من'], array_column($customerNav['items'], 'label'));

        $this->assertTrue($adminNav['items'][2]['center']);
        $this->assertTrue($resellerNav['items'][2]['center']);
        $this->assertTrue($customerNav['items'][2]['center']);

        $this->assertStringContainsString('/admin/accounts/create', $adminNav['items'][2]['url']);
        $this->assertStringContainsString('/reseller/account/create', $resellerNav['items'][2]['url']);
        $this->assertStringContainsString('/store', $customerNav['items'][2]['url']);
    }

    public function test_guest_has_no_navigation_and_routes_are_role_scoped(): void
    {
        $this->assertNull(MobileNavigation::for(null));

        $customer = $this->makeUser('customer', 'مشتری');
        $nav = MobileNavigation::for($customer);
        $urls = collect($nav['items'])->pluck('url')->implode(' ');

        $this->assertStringNotContainsString('/admin', $urls);
        $this->assertStringNotContainsString('/reseller', $urls);
        $this->assertStringContainsString('/customer', $urls);
    }

    public function test_active_item_follows_the_current_route_and_nested_routes(): void
    {
        $admin = $this->makeUser('admin', 'مدیر');
        $this->actingAs($admin);

        request()->setRouteResolver(fn () => Route::getRoutes()->getByName('admin.accounts.show'));
        $nav = MobileNavigation::for($admin);
        $active = collect($nav['items'])->where('active', true)->pluck('id')->all();
        $this->assertSame(['accounts'], $active);

        request()->setRouteResolver(fn () => Route::getRoutes()->getByName('admin.financial'));
        $nav = MobileNavigation::for($admin);
        $active = collect($nav['items'])->where('active', true)->pluck('id')->all();
        $this->assertSame(['more'], $active);
    }

    public function test_rendered_navigation_marks_one_item_and_hides_zero_badges(): void
    {
        $admin = $this->makeUser('admin', 'مدیر');
        $this->actingAs($admin);
        request()->setRouteResolver(fn () => Route::getRoutes()->getByName('admin.support'));

        $nav = MobileNavigation::for($admin);
        $html = view('components.mobile.bottom-navigation', [
            'navigation' => $nav,
            'badges' => ['tickets' => 7, 'orders' => 0, 'topups' => 0, 'attention' => 12],
        ])->render();

        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString('m-nav-badge', $html);
        $this->assertStringContainsString('>۷<', $html);
        $this->assertStringContainsString('۹۹+', view('components.mobile.navigation-badge', ['count' => 120])->render());
        $this->assertSame('', trim(view('components.mobile.navigation-badge', ['count' => 0])->render()));
    }

    public function test_badges_use_real_records_and_are_role_aware(): void
    {
        $admin = $this->makeUser('admin', 'مدیر');
        $customer = $this->makeUser('customer', 'مشتری');

        SupportTicket::create(['user_id' => $customer->id, 'status' => 'new', 'subject' => 'تیکت']);
        SupportTicket::create(['user_id' => $customer->id, 'status' => 'answered', 'subject' => 'پاسخ']);
        StoreOrder::create(['agent_id' => $admin->id, 'user_id' => $customer->id, 'status' => 'pending']);
        TopupRequest::create(['status' => 'pending']);

        request()->setRouteResolver(fn () => Route::getRoutes()->getByName('admin.dashboard'));
        $adminBadges = MobileNavigationBadges::for($admin);
        $this->assertSame(1, $adminBadges['tickets']);
        $this->assertSame(1, $adminBadges['orders']);
        $this->assertSame(1, $adminBadges['topups']);
        $this->assertSame(2, $adminBadges['attention']);

        $customerBadges = MobileNavigationBadges::for($customer);
        $this->assertSame(1, $customerBadges['tickets']);
        $this->assertSame(1, $customerBadges['orders']);
    }

    public function test_admin_top_up_requires_a_final_confirmation_and_creates_an_audited_transaction(): void
    {
        $admin = $this->makeUser('admin', 'مدیر');
        $agent = $this->makeUser('agent', 'نماینده');
        $this->actingAs($admin);

        $component = Livewire::test(AgentTopUp::class)
            ->set('agentId', (string) $agent->id)
            ->set('amount', '150000')
            ->call('proceed')
            ->assertSet('step', 'confirm');

        $this->assertSame(0, Financial::count());

        $component->call('confirmTopUp')->assertSet('step', 'done');

        $this->assertSame(1, Financial::where('for', $agent->id)->where('type', 'plus')->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'create_financial',
            'entity' => 'financial',
        ]);
        $this->assertSame(150000, (int) $agent->fresh()->balance);

        // Repeating the confirmation must not credit the agent twice.
        $component->call('confirmTopUp');
        $this->assertSame(1, Financial::where('for', $agent->id)->count());
    }

    public function test_admin_top_up_rejects_inactive_users_and_invalid_amounts(): void
    {
        $admin = $this->makeUser('admin', 'مدیر');
        $customer = $this->makeUser('customer', 'مشتری');
        $this->actingAs($admin);

        Livewire::test(AgentTopUp::class)
            ->set('agentId', (string) $customer->id)
            ->set('amount', '100')
            ->call('proceed')
            ->assertHasErrors(['agentId', 'amount']);
    }

    public function test_customer_password_change_requires_the_current_password(): void
    {
        $customer = $this->makeUser('customer', 'مشتری');
        $customer->update(['password' => 'old-password']);
        $this->actingAs($customer);

        Livewire::test(\App\Livewire\Customer\Account::class)
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword')
            ->assertHasErrors('current_password');

        Livewire::test(\App\Livewire\Customer\Account::class)
            ->set('current_password', 'old-password')
            ->set('password', 'new-password')
            ->set('password_confirmation', 'new-password')
            ->call('updatePassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('new-password', $customer->fresh()->password));
    }

    private function makeUser(string $role, string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => $role . uniqid() . '@example.test',
            'phone' => '0912' . random_int(1000000, 9999999),
            'password' => 'password',
            'role' => $role,
            'creator' => 0,
            'is_active' => 1,
        ]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('phone', 20)->nullable();
            $table->string('password')->nullable();
            $table->string('role')->default('customer');
            $table->integer('creator')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status')->default('new');
            $table->string('subject')->nullable();
            $table->timestamps();
        });

        Schema::create('store_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('agent_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status')->default('pending');
            $table->string('fulfillment_state')->nullable();
            $table->bigInteger('price')->default(0);
            $table->timestamps();
        });

        Schema::create('topup_requests', function (Blueprint $table) {
            $table->id();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('financial', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('creator')->nullable();
            $table->unsignedBigInteger('for')->nullable();
            $table->string('type')->default('plus');
            $table->bigInteger('price')->default(0);
            $table->string('description')->nullable();
            $table->boolean('approved')->default(true);
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('entity')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->string('ip')->nullable();
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('creator')->nullable();
            $table->string('username')->nullable();
            $table->string('service_group')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->dateTime('expire_date')->nullable();
            $table->timestamps();
        });

        Schema::create('user_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('account_id');
            $table->timestamps();
        });
    }
}
