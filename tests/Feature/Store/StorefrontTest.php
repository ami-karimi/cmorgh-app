<?php

namespace Tests\Feature\Store;

use App\Livewire\Store\Storefront;
use App\Models\Group;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    private function plan(string $name, array $overrides = []): Group
    {
        return Group::create(array_merge([
            'name' => $name,
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 10,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 100000,
            'price_reseler' => 70000,
            'multi_login' => 2,
            'is_enabled' => 1,
        ], $overrides));
    }

    public function test_store_page_renders_for_a_guest_over_http(): void
    {
        $this->plan('V2Ray HTTP');

        $this->get('/store')
            ->assertOk()
            ->assertSee('اتصال سریع، پایدار و امن')
            ->assertSee('V2Ray HTTP')
            ->assertSee('سوالات متداول');
    }

    public function test_store_page_renders_for_a_logged_in_customer(): void
    {
        $this->plan('V2Ray Auth');
        $customer = \App\Models\User::create([
            'name' => 'مشتری تست', 'email' => 'cust@test.local', 'password' => bcrypt('secret'),
            'role' => 'customer', 'creator' => 0, 'is_active' => 1,
        ]);

        $this->actingAs($customer)->get('/store')
            ->assertOk()
            ->assertSee('مشتری تست');
    }

    public function test_wallet_checkout_creates_a_real_paid_order(): void
    {
        $plan = $this->plan('پلن کیف پول', ['price' => 100000]);

        $customer = \App\Models\User::create([
            'name' => 'خریدار', 'email' => 'buyer@test.local', 'password' => bcrypt('secret'),
            'role' => 'customer', 'creator' => 0, 'is_active' => 1,
        ]);
        \App\Models\Financial::create([
            'creator' => $customer->id, 'for' => $customer->id, 'type' => 'plus',
            'price' => 500000, 'approved' => 1, 'description' => 'شارژ تست',
        ]);

        $component = Livewire::actingAs($customer)
            ->test(Storefront::class)
            ->call('selectPlan', $plan->id)
            ->call('goToPayment')
            ->set('paymentMethod', 'wallet')
            ->call('submitOrder')
            ->assertHasNoErrors()
            ->assertSet('step', 4);

        $this->assertDatabaseHas('store_orders', [
            'user_id' => $customer->id,
            'group_id' => $plan->id,
            'status' => 'paid',
            'payment_method' => 'wallet',
        ]);

        $component->assertSee('سفارش #');
    }

    public function test_catalogue_lists_only_enabled_plans_from_the_real_table(): void
    {
        $this->plan('V2Ray 10GB');
        $this->plan('Disabled plan', ['is_enabled' => 0]);

        Livewire::test(Storefront::class)
            ->assertOk()
            ->assertSee('V2Ray 10GB')
            ->assertDontSee('Disabled plan')
            ->assertSee('خرید سرویس');
    }

    public function test_category_filter_uses_the_service_group_not_the_name(): void
    {
        $this->plan('محصول ویژه ۱', ['service_group' => 'wireguard', 'name' => 'محصول ویژه ۱']);
        $this->plan('سرویس X', ['service_group' => 'v2ray', 'name' => 'سرویس X']);

        Livewire::test(Storefront::class)
            ->call('setCategory', 'wireguard')
            ->assertSee('محصول ویژه ۱')
            ->assertDontSee('سرویس X');
    }

    public function test_sorting_by_price_orders_the_cards(): void
    {
        $this->plan('گران', ['price' => 500000]);
        $this->plan('ارزان', ['price' => 50000]);

        Livewire::test(Storefront::class)
            ->set('sortBy', 'price_asc')
            ->assertSeeInOrder(['50,000', '500,000']);
    }

    public function test_volume_filter_and_empty_state_and_reset(): void
    {
        $this->plan('کوچک', ['group_volume' => 10]);
        $this->plan('بزرگ', ['group_volume' => 100]);

        $component = Livewire::test(Storefront::class)
            ->set('volumeFilter', 'large')
            ->assertSee('بزرگ')
            ->assertDontSee('کوچک')
            ->set('volumeFilter', 'all')
            ->assertSee('کوچک');

        Livewire::test(Storefront::class)
            ->set('volumeFilter', 'unlimited')
            ->assertSee('پلنی با این فیلترها پیدا نشد')
            ->call('clearFilters')
            ->assertSee('کوچک');
    }

    public function test_store_respects_the_global_service_switch(): void
    {
        \App\Models\Setting::set('CREATE_V2_ACCOUNT', '0');
        $this->plan('V2Ray turned off', ['service_group' => 'v2ray']);
        $this->plan('WireGuard still on', ['service_group' => 'wireguard']);

        $this->get('/store')
            ->assertOk()
            ->assertDontSee('V2Ray turned off')
            ->assertSee('WireGuard still on');
    }

    public function test_store_query_parameters_select_category_and_open_plan(): void
    {
        $v2 = $this->plan('Query V2', ['service_group' => 'v2ray']);
        $this->plan('Query WG', ['service_group' => 'wireguard']);
        $plan = $v2;

        $this->get('/store?category=wireguard')
            ->assertOk()
            ->assertSee('Query WG')
            ->assertDontSee('Query V2');

        $this->get('/store?plan=' . $plan->id)
            ->assertOk()
            ->assertSee('این پلن شامل');
    }

    public function test_price_filter_buckets(): void
    {
        $this->plan('ارزان‌قیمت', ['price' => 50000]);
        $this->plan('میان‌قیمت', ['price' => 200000]);
        $this->plan('گران‌قیمت', ['price' => 500000]);

        Livewire::test(Storefront::class)
            ->set('priceFilter', 'mid')
            ->assertSee('میان‌قیمت')
            ->assertDontSee('ارزان‌قیمت')
            ->assertDontSee('گران‌قیمت');
    }

    public function test_plan_details_modal_opens_with_real_data(): void
    {
        $plan = $this->plan('پلن جزئیات');

        Livewire::test(Storefront::class)
            ->call('openDetails', $plan->id)
            ->assertSee('این پلن شامل')
            ->assertSee('دستگاه هم‌زمان')
            ->call('closeDetails')
            ->assertDontSee('این پلن شامل');
    }

    public function test_guest_checkout_step_asks_for_login_instead_of_a_fake_form(): void
    {
        $plan = $this->plan('پلن خرید');

        Livewire::test(Storefront::class)
            ->call('selectPlan', $plan->id)
            ->assertSee('ورود / ثبت‌نام و ادامه')
            ->assertSee('خلاصه سفارش')
            ->assertDontSee('نام و نام خانوادگی');
    }
}
