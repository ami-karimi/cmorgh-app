<?php

namespace Tests\Feature;

use App\Models\Accounts;
use App\Models\BankMessage;
use App\Models\Financial;
use App\Models\Group;
use App\Models\Promotion;
use App\Models\StoreOrder;
use App\Models\User;
use App\Services\AccountProvisioningService;
use App\Services\BankPaymentService;
use App\Services\OrderFulfillmentService;
use App\Services\PromotionService;
use App\Services\StoreCheckoutService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class PromotionsCheckoutTest extends TestCase
{
    private User $customer;
    private User $agent;
    private User $admin;
    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();
        // These tests extend the fixture schema used by earlier suites; clear Eloquent's class-level column cache.
        (new \ReflectionProperty(\Illuminate\Database\Eloquent\Model::class, 'guardableColumns'))->setValue(null, []);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->freezeTime();
        // No queue fake: post-payment account issuance must execute in the same request without a worker.
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('role'); $t->integer('creator')->nullable();
            foreach(['phone','email','custom_domain','domain_status','brand_name','brand_logo'] as $f) { $t->string($f)->nullable(); }
            $t->timestamps();
        });
        Schema::create('groups', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->integer('price'); $t->integer('price_reseler'); $t->boolean('is_enabled')->default(true); $t->timestamps();
        });
        Schema::create('financial', function (Blueprint $t) {
            $t->id(); $t->integer('creator'); $t->integer('for'); $t->integer('price'); $t->string('type');
            $t->boolean('approved'); $t->string('description')->nullable(); $t->timestamps();
        });
        Schema::create('store_orders', function (Blueprint $t) {
            $t->id(); $t->integer('agent_id')->nullable(); $t->integer('user_id'); $t->integer('group_id'); $t->integer('account_id')->nullable();
            $t->string('phone')->nullable(); $t->string('email')->nullable(); $t->integer('price'); $t->string('receipt_image');
            $t->string('status')->default('pending'); $t->timestamps();
        });
        Schema::create('agent_bank_accounts', function (Blueprint $t) {
            $t->id(); $t->integer('user_id'); $t->string('type')->default('card'); $t->boolean('is_show')->default(true);
            $t->string('bank_name')->nullable(); $t->string('account_name')->nullable(); $t->string('card_number')->nullable(); $t->string('sheba_number')->nullable(); $t->timestamps();
        });
        Schema::create('agent_hidden_groups', function (Blueprint $t) { $t->integer('agent_id'); $t->integer('group_id'); });
        Schema::create('agent_plan_prices', function (Blueprint $t) { $t->integer('agent_id'); $t->integer('group_id'); $t->integer('selling_price'); });
        Schema::create('agent_stores', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->boolean('is_active'); $t->string('title')->nullable(); $t->string('support_id')->nullable(); });
        Schema::create('accounts', function (Blueprint $t) {
            $t->id(); $t->string('username');
            foreach (['name','password','phonenumber','service_group','expire_type'] as $field) { $t->string($field)->nullable(); }
            foreach (['creator','group_id','multi_login','expire_value','exp_val_minute','wg_server_id'] as $field) { $t->integer($field)->nullable(); }
            $t->unsignedBigInteger('max_usage')->default(0);
            $t->boolean('is_enabled')->default(true); $t->boolean('expire_set')->default(false);
            $t->timestamp('expire_date')->nullable(); $t->timestamp('first_login')->nullable(); $t->timestamps();
            // Deliberately NO speed_limit column, just like the application DB.
        });
        Schema::create('user_accounts', function (Blueprint $t) { $t->integer('user_id'); $t->integer('account_id'); $t->timestamps(); });
        Schema::create('users_activity', function (Blueprint $t) {
            $t->id(); $t->integer('by'); $t->integer('user_id'); $t->text('content');
            $t->boolean('admin_view')->default(false); $t->boolean('agent_view')->default(false); $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->string('value')->nullable(); });
        foreach (['091034_create_topup_requests_table','092154_create_bank_messages_table','111346_create_audit_logs_table'] as $name) {
            (require database_path('migrations/2026_09_04_'.$name.'.php'))->up();
        }
        (require database_path('migrations/2026_11_12_000001_complete_bank_payment_workflow.php'))->up();
        (require database_path('migrations/2026_11_12_000002_add_promotions_and_order_payments.php'))->up();
        $this->admin = User::create(['name'=>'مدیر','role'=>'manager']);
        $this->agent = User::create(['name'=>'نماینده','role'=>'agent']);
        $this->customer = User::create(['name'=>'مشتری','role'=>'customer','phone'=>'09120000000']);
        $this->group = Group::unguarded(fn () => Group::create(['name'=>'L2TP Test', 'price'=>10000, 'price_reseler'=>5000]));
        $this->actingAs($this->customer);
        DB::table('agent_bank_accounts')->insert(['user_id'=>$this->admin->id, 'account_number'=>'12345678', 'card_number'=>'6037990000000000', 'account_name'=>'مدیر','type'=>'card', 'is_show'=>true]);
    }

    private function promotion(array $data = []): Promotion
    {
        return Promotion::create(array_merge(['name'=>'تست','kind'=>'coupon','code'=>'SAVE10','audience'=>'customer','value_type'=>'percent','value'=>10,'is_active'=>true], $data));
    }
    private function checkout(string $method = 'wallet', ?string $code = null, ?int $seller = null, string $key = 'checkout-1'): StoreOrder
    {
        return app(StoreCheckoutService::class)->create($this->customer,$this->group->id,$seller,$method,$key,$code,$method==='receipt' ? 'receipts/test.png' : null,'12345678');
    }
    private function deposit(User $user, int $amount): void
    {
        Financial::create(['creator'=>$user->id,'for'=>$user->id,'type'=>'plus','approved'=>1,'price'=>$amount]);
    }
    private function fakeProvisioning(bool $fail = false): void
    {
        $mock = Mockery::mock(AccountProvisioningService::class)->makePartial();
        if ($fail) { $mock->shouldReceive('createFullAccount')->once()->andThrow(new \RuntimeException('VPN unavailable')); }
        else {
            $mock->shouldReceive('createFullAccount')->once()->with(Mockery::type('array'),Mockery::type('array'),$this->customer->id,false,false)
                ->andReturnUsing(fn () => Accounts::create(['username'=>'created-account']));
        }
        $this->app->instance(AccountProvisioningService::class,$mock);
    }

    public function test_coupon_exact_price_debited_once_and_account_created_once(): void
    {
        $this->promotion(); $this->deposit($this->customer,50000); $this->fakeProvisioning();
        $order = $this->checkout('wallet','SAVE10');
        $this->assertSame(9000,(int)$order->price); $this->assertSame(1000,$order->discount_amount);
        $this->assertSame(41000,$this->customer->fresh()->balance);
        $this->assertSame('approved',$order->status,$order->fresh()->fulfillment_error ?? '');
        $this->assertFalse(app(OrderFulfillmentService::class)->fulfill($order->id));
        $this->assertSame('approved',$order->fresh()->status); $this->assertSame(1,Accounts::count());
        $this->assertSame($order->id,$this->checkout('wallet','SAVE10')->id);
        $this->assertSame(1,Financial::where('entry_kind','order_payment')->count());
    }

    public function test_bank_order_waits_for_genuine_matching_account_then_fulfills(): void
    {
        $this->promotion(); $this->fakeProvisioning();
        $order = $this->checkout('bank','SAVE10'); $request = $order->bankPayment;
        $this->assertSame('pending',$order->status); $this->assertNull($order->paid_at); $this->assertSame('order',$request->purpose);
        $bad = BankMessage::create(['account_number'=>'wrong','deposit_amount'=>$request->payable_amount,'transaction_datetime'=>now(),'processed'=>false]);
        $this->assertFalse(app(BankPaymentService::class)->processMessage($bad->id));
        $good = BankMessage::create(['account_number'=>'12345678','deposit_amount'=>$request->payable_amount,'transaction_datetime'=>now(),'processed'=>false]);
        $this->assertTrue(app(BankPaymentService::class)->processMessage($good->id));
        $this->assertSame(0,$this->customer->fresh()->balance);
        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertSame('approved',$order->fresh()->status,$order->fresh()->fulfillment_error ?? '');
        $this->assertSame(1,Accounts::count());
        $this->assertFalse(app(BankPaymentService::class)->processMessage($good->id));
    }

    public function test_agent_bonus_has_cap_and_is_paid_only_once(): void
    {
        $this->promotion(['kind'=>'topup_bonus','code'=>null,'audience'=>'agent','value'=>20,'max_discount'=>1500]);
        $request = app(BankPaymentService::class)->createRequest($this->agent->id,10000,null,'12345678');
        $this->assertSame(1500,$request->bonus_amount);
        app(BankPaymentService::class)->approve($request->id);
        $this->assertSame(11500,$this->agent->fresh()->balance);
        try { app(BankPaymentService::class)->approve($request->id); $this->fail('Duplicate bonus'); } catch (ValidationException) {}
        $this->assertSame(1,Financial::where('bonus_topup_id',$request->id)->count());
    }

    public function test_direct_order_payment_never_gets_wallet_bonus(): void
    {
        $this->promotion(['kind'=>'topup_bonus','code'=>null,'audience'=>'all','value'=>100]);
        $order=$this->checkout('bank'); $request=$order->bankPayment;
        app(BankPaymentService::class)->approve($request->id);
        $this->assertSame(0,(int)$request->bonus_amount); $this->assertSame(0,$this->customer->fresh()->balance);
        $this->assertSame(0,Financial::whereNotNull('bonus_topup_id')->count());
    }

    public function test_limits_are_reserved_and_cancel_releases_coupon(): void
    {
        $this->promotion(['usage_limit'=>1,'per_user_limit'=>1]);
        $order=$this->checkout('bank','SAVE10');
        try { app(PromotionService::class)->quote(10000,$this->customer,$this->group->id,'plan_discount','SAVE10'); $this->fail('Reserved coupon reused'); } catch (ValidationException) {}
        app(BankPaymentService::class)->cancelRequest($order->bankPayment->id,$this->customer->id);
        $quote=app(PromotionService::class)->quote(10000,$this->customer,$this->group->id,'plan_discount','SAVE10');
        $this->assertSame(9000,$quote['total']); $this->assertSame('cancelled',$order->fresh()->status);
    }

    public function test_expired_wrong_role_wrong_plan_and_minimum_coupon_are_rejected(): void
    {
        $p=$this->promotion(['ends_at'=>now()->subMinute()]);
        foreach([['ends_at'=>now()->subMinute()],['ends_at'=>null,'audience'=>'agent'],['audience'=>'customer','group_ids'=>[999]],['group_ids'=>[],'min_amount'=>20000]] as $data){
            $p->update($data);
            try { app(PromotionService::class)->quote(10000,$this->customer,$this->group->id,'plan_discount','SAVE10'); $this->fail('Ineligible coupon'); } catch (ValidationException) {}
        }
        $this->assertSame(0,StoreOrder::count());
    }

    public function test_best_automatic_discount_not_stacked_with_coupon_and_agent_plan_price_changes(): void
    {
        $this->promotion(['kind'=>'plan_discount','code'=>null,'audience'=>'all','value'=>20]);
        $this->promotion(['code'=>'FIXED','value_type'=>'fixed','value'=>500]);
        $this->assertSame(8000,app(StoreCheckoutService::class)->quote($this->customer,$this->group->id,null)['total']);
        $this->assertSame(9500,app(StoreCheckoutService::class)->quote($this->customer,$this->group->id,null,'FIXED')['total']);
        $this->assertSame(4000.0,$this->group->getFinalPriceFor($this->agent));
    }

    public function test_external_failure_holds_paid_order_for_review_without_double_debit_or_retry(): void
    {
        $this->deposit($this->customer,10000); $this->fakeProvisioning(true); $order=$this->checkout();
        $this->assertFalse(app(OrderFulfillmentService::class)->fulfill($order->id));
        $this->assertSame('requires_review',$order->fresh()->fulfillment_state);
        $this->assertFalse(app(OrderFulfillmentService::class)->fulfill($order->id));
        $this->assertSame(0,Accounts::count()); $this->assertSame(1,Financial::where('entry_kind','order_payment')->count());
        app(StoreCheckoutService::class)->refund($order->id,$this->admin);
        $this->assertSame(10000,$this->customer->fresh()->balance);
        try { app(StoreCheckoutService::class)->refund($order->id,$this->admin); $this->fail('Duplicate refund'); } catch (ValidationException) {}
    }

    public function test_seller_cost_debit_does_not_change_customer_parent_or_double_charge_customer(): void
    {
        $this->deposit($this->customer,10000); $this->deposit($this->agent,10000); $this->fakeProvisioning();
        $order=$this->checkout('wallet',null,$this->agent->id);
        $this->assertSame('approved',$order->fresh()->status,$order->fresh()->fulfillment_error ?? '');
        $this->assertSame(5000,$this->agent->fresh()->balance); $this->assertNull($this->customer->fresh()->creator);
        $this->assertSame(0,$this->customer->fresh()->balance);
    }

    public function test_disabled_hidden_plan_and_empty_wallet_cannot_create_paid_order(): void
    {
        try { $this->checkout(); $this->fail('Empty wallet accepted'); } catch (ValidationException) {}
        $this->assertSame(0,StoreOrder::count());
        DB::table('agent_hidden_groups')->insert(['agent_id'=>$this->agent->id,'group_id'=>$this->group->id]);
        try { $this->checkout('bank',null,$this->agent->id); $this->fail('Hidden plan'); } catch (ValidationException) {}
        $this->assertSame(0,StoreOrder::count());
    }

    public function test_manual_receipt_approval_uses_snapshot_and_reject_cannot_reverse_payment(): void
    {
        $this->promotion(); $order=$this->checkout('receipt','SAVE10');
        app(StoreCheckoutService::class)->approveReceipt($order->id,$this->admin);
        $this->assertSame(0,$this->customer->fresh()->balance); $this->assertSame(9000,(int)$order->fresh()->price);
        try { app(StoreCheckoutService::class)->rejectReceipt($order->id,$this->admin); $this->fail('Paid receipt rejected'); } catch (ValidationException) {}
        $this->assertSame('approved',$order->fresh()->status);
    }

    public function test_customer_wallet_and_admin_promotions_views_render_and_roles_are_protected(): void
    {
        Livewire::test(\App\Livewire\Customer\Wallet::class)->assertSee('کیف پول و شارژ خودکار')->set('amount',10000)->call('createRequest')->assertHasNoErrors();
        Livewire::test(\App\Livewire\Admin\PromotionsManager::class)->assertForbidden();
        $this->actingAs($this->admin);
        Livewire::test(\App\Livewire\Admin\PromotionsManager::class)->set('name','کد جدید')->set('code','new10')->call('save')->assertHasNoErrors();
        $this->assertTrue(Promotion::where('code','NEW10')->exists());
    }

    public function test_discount_cannot_make_agent_store_sell_below_wholesale_cost(): void
    {
        $this->promotion(['value'=>99]);
        $quote=app(StoreCheckoutService::class)->quote($this->customer,$this->group->id,$this->agent->id,'SAVE10');
        $this->assertSame(5000,$quote['total']); $this->assertSame(5000,$quote['discount']);
    }

    public function test_expired_campaign_does_not_change_order_or_agent_cost_snapshot(): void
    {
        $this->promotion(['kind'=>'plan_discount','code'=>null,'audience'=>'agent','value'=>20,'ends_at'=>now()->addMinute()]);
        $this->deposit($this->customer,10000); $this->deposit($this->agent,10000); $this->fakeProvisioning();
        $order=$this->checkout('bank',null,$this->agent->id);
        $this->assertSame(4000,$order->agent_costs[$this->agent->id]);
        $this->travel(2)->minutes();
        app(BankPaymentService::class)->approve($order->bankPayment->id);
        $this->assertSame('approved',$order->fresh()->status);
        $this->assertSame(6000,$this->agent->fresh()->balance);
    }

    public function test_unpaid_order_never_creates_an_account_and_other_user_cannot_refund(): void
    {
        $order=$this->checkout('bank');
        $this->assertFalse(app(OrderFulfillmentService::class)->fulfill($order->id));
        $this->assertSame(0,Accounts::count());
        try { app(StoreCheckoutService::class)->refund($order->id,$this->customer); $this->fail('Customer refunded order'); } catch (ValidationException) {}
        $this->assertSame('pending',$order->fresh()->status);
    }

    public function test_free_direct_platform_order_uses_wallet_without_bank_deposit(): void
    {
        $this->promotion(['value'=>100]); $this->fakeProvisioning();
        $order=$this->checkout('wallet','SAVE10');
        $this->assertSame(0,(int)$order->price); $this->assertNotNull($order->paid_at);
        $this->assertSame('approved',$order->fresh()->status);
    }

    public function test_customer_can_reopen_own_payment_and_admin_can_review_failed_order(): void
    {
        $order=$this->checkout('bank');
        Livewire::test(\App\Livewire\Customer\MyOrders::class)->call('showPayment',$order->id)->assertSee('شناسه یکتای واریز');
        $this->actingAs($this->admin);
        Livewire::test(\App\Livewire\Admin\StoreOrdersManager::class)->call('viewReceipt',$order->id)->assertSee('روش پرداخت: bank');
    }

    public function test_migration_down_keeps_paid_order_and_ledger_history(): void
    {
        $this->deposit($this->customer,10000); $order=$this->checkout();
        (require database_path('migrations/2026_11_12_000002_add_promotions_and_order_payments.php'))->down();
        $this->assertTrue(DB::table('store_orders')->where('id',$order->id)->exists());
        $this->assertSame(2,Financial::count());
        $this->assertFalse(Schema::hasTable('promotions'));
    }

    public function test_price_change_requires_confirmation_before_wallet_debit(): void
    {
        $this->deposit($this->customer,10000);
        try {
            app(StoreCheckoutService::class)->create($this->customer,$this->group->id,null,'wallet','old-price',null,null,null,9000);
            $this->fail('Higher price charged without confirmation');
        } catch (ValidationException) {}
        $this->assertSame(10000,$this->customer->fresh()->balance);
        $this->assertSame(0,StoreOrder::count());
    }

    public function test_configuring_sms_account_does_not_reassign_agent_bank_ownership(): void
    {
        $id=DB::table('agent_bank_accounts')->insertGetId(['user_id'=>$this->agent->id,'type'=>'card','is_show'=>true,'account_name'=>'نماینده','card_number'=>'6037990000000001']);
        $this->actingAs($this->admin);
        Livewire::test(\App\Livewire\Admin\AdminPaymentMethods::class)->call('openModal',$id)
            ->set('account_number','87654321')->call('save')->assertHasNoErrors();
        $this->assertSame($this->agent->id,DB::table('agent_bank_accounts')->where('id',$id)->value('user_id'));
    }

    public function test_jalali_campaign_dates_are_saved_as_gregorian_and_edited_as_jalali(): void
    {
        $this->actingAs($this->admin);
        $test=Livewire::test(\App\Livewire\Admin\PromotionsManager::class)->set('name','پیشنهاد پاییز')->set('code','AUTUMN')
            ->set('starts_at','۱۴۰۵/۰۸/۲۱ ۱۴:۳۰')->set('ends_at','۱۴۰۵/۰۸/۲۲ ۱۶:۰۰')->call('save')->assertHasNoErrors();
        $promotion=Promotion::where('code','AUTUMN')->firstOrFail();
        $this->assertSame(\App\Support\JalaliDateTime::parse('1405/08/21 14:30'),$promotion->starts_at->toDateTimeString());
        $test->call('edit',$promotion->id)->assertSet('starts_at','1405/08/21 14:30')->assertSet('ends_at','1405/08/22 16:00')
            ->assertSee('زمان‌بندی شمسی')->assertDontSeeHtml('datetime-local');
    }

    public function test_invalid_jalali_date_and_reversed_range_do_not_save(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(\App\Livewire\Admin\PromotionsManager::class)->set('name','تست')->set('code','INVALID')
            ->set('starts_at','1404/12/30 12:00')->call('save')->assertHasErrors('starts_at')
            ->set('starts_at','1405/08/22 12:00')->set('ends_at','1405/08/21 12:00')->call('save')->assertHasErrors('ends_at');
        $this->assertSame(0,Promotion::count());
    }

    public function test_redesigned_pages_render_with_shamsi_dates_and_optional_visual_fixtures(): void
    {
        $this->actingAs($this->admin);
        $this->promotion(['name'=>'پیشنهاد ویژه پاییز','code'=>'AUTUMN20','value'=>20,'starts_at'=>now()->subDay(),'ends_at'=>now()->addDays(7)]);
        $campaigns=Livewire::test(\App\Livewire\Admin\PromotionsManager::class)->assertSee('پیش‌نمایش پیشنهاد')->assertSee('زمان‌بندی و محدودیت استفاده');
        $this->actingAs($this->customer);
        $this->deposit($this->customer,250000);
        $wallet=Livewire::test(\App\Livewire\Customer\Wallet::class)->assertSee('تراکنش‌های اخیر');
        $order=$this->checkout('bank');
        $status=Livewire::test(\App\Livewire\Customer\MyOrders::class)->call('showPayment',$order->id)->assertSee('خلاصه سفارش')
            ->assertSee(\App\Support\JalaliDateTime::display($order->bankPayment->expires_at));
        if ($dir=getenv('COMMERCE_PREVIEW_DIR')) {
            if (!is_dir($dir)) mkdir($dir,0777,true);
            foreach (['campaigns'=>$campaigns,'wallet'=>$wallet,'payment'=>$status] as $name=>$test) {
                $html=preg_replace('/\\s+wire:(?:snapshot|effects|id)="[^"]*"/','',$test->html());
                file_put_contents($dir.'/'.$name.'.html',$html);
            }
        }
    }

    public function test_real_wallet_account_is_issued_immediately_without_queue_worker(): void
    {
        config(['queue.default'=>'database']);
        $this->assertFalse(Schema::hasTable('jobs'));
        $this->assertFalse(Schema::hasColumn('accounts','speed_limit'));
        $this->deposit($this->customer,10000);
        // Disable mass-assignment filtering in this fixture so an accidental speed_limit INSERT really fails.
        $order=Accounts::unguarded(fn () => $this->checkout('wallet')); // Real provisioning; no mock.
        $this->assertSame('approved',$order->status,$order->fulfillment_error ?? '');
        $this->assertSame('completed',$order->fulfillment_state);
        $account=Accounts::findOrFail($order->account_id);
        $this->assertSame($this->customer->id,(int)$account->creator);
        $this->assertSame(1,(int)$account->is_enabled);
        $this->assertSame(1,(int)$account->expire_set);
        $this->assertTrue(DB::table('user_accounts')->where('user_id',$this->customer->id)->where('account_id',$account->id)->exists());
        $this->assertSame(0,$this->customer->fresh()->balance);
        (new \App\Jobs\FulfillStoreOrder($order->id))->handle(app(OrderFulfillmentService::class));
        $this->assertSame(1,Accounts::count());
        $this->assertSame(1,Financial::where('entry_kind','order_payment')->count());
    }

    public function test_real_bank_confirmation_issues_account_before_processing_returns(): void
    {
        config(['queue.default'=>'database']);
        $order=$this->checkout('bank'); $request=$order->bankPayment;
        $this->assertSame(0,Accounts::count());
        $message=BankMessage::create(['account_number'=>'12345678','deposit_amount'=>$request->payable_amount,'transaction_datetime'=>now(),'processed'=>false]);
        $this->assertTrue(app(BankPaymentService::class)->processMessage($message->id));
        $this->assertSame('approved',$order->fresh()->status,$order->fresh()->fulfillment_error ?? '');
        $this->assertNotNull($order->fresh()->account_id);
        $this->assertSame(1,Accounts::count());
        $this->assertFalse(app(BankPaymentService::class)->processMessage($message->id));
        $this->assertSame(1,Financial::where('entry_kind','order_payment')->count());
    }

    public function test_safe_failed_delivery_can_be_retried_without_second_customer_debit(): void
    {
        $order=$this->checkout('bank');
        $this->group->update(['is_enabled'=>false]);
        app(BankPaymentService::class)->approve($order->bankPayment->id);
        $this->assertSame('failed',$order->fresh()->fulfillment_state);
        $this->assertTrue($order->fresh()->can_retry_fulfillment);
        $this->group->update(['is_enabled'=>true]);
        $this->actingAs($this->admin);
        Livewire::test(\App\Livewire\Admin\StoreOrdersManager::class)->call('viewReceipt',$order->id)
            ->call('retryFulfillment',$order->id)->assertHasNoErrors()->assertSet('selectedOrder.status','approved');
        $this->assertSame('approved',$order->fresh()->status);
        $this->assertSame(1,Accounts::count());
        $this->assertSame(1,Financial::where('entry_kind','order_payment')->count());
        try { app(OrderFulfillmentService::class)->retry($order->id,$this->admin); $this->fail('Delivered order retried'); } catch (ValidationException) {}
        $this->assertSame(1,Accounts::count());
    }

    public function test_uncertain_external_failure_cannot_be_blindly_retried(): void
    {
        $this->deposit($this->customer,10000); $this->fakeProvisioning(true);
        $order=$this->checkout('wallet');
        $this->assertSame('requires_review',$order->fulfillment_state);
        $this->assertFalse($order->can_retry_fulfillment);
        try { app(OrderFulfillmentService::class)->retry($order->id,$this->admin); $this->fail('Uncertain operation retried'); } catch (ValidationException) {}
        $this->assertSame(1,Financial::where('entry_kind','order_payment')->count());
    }

    public function test_paid_order_badge_never_uses_rejected_fallback(): void
    {
        $order=$this->checkout('bank');
        $order->forceFill(['status'=>'paid','paid_at'=>now(),'fulfillment_state'=>'waiting'])->save();
        $html=view('components.ui.order-status',['order'=>$order])->render();
        $this->assertStringContainsString('پرداخت تأیید شده',$html);
        $this->assertStringNotContainsString('رد شده',$html);
        $order->fulfillment_state='failed';
        $html=view('components.ui.order-status',['order'=>$order])->render();
        $this->assertStringContainsString('خطای صدور',$html);
        $this->assertStringNotContainsString('رد شده',$html);
    }

    public function test_customer_unique_order_payment_is_displayed_in_rial_without_conversion(): void
    {
        $order=$this->checkout('bank'); $request=$order->bankPayment;
        Livewire::test(\App\Livewire\Customer\MyOrders::class)->call('showPayment',$order->id)
            ->assertSee('مبلغ دقیق واریز به ریال')
            ->assertSee(number_format($request->payable_amount))
            ->assertDontSee(number_format($request->payable_amount / 10));
        $this->assertSame((int)$order->price*10 + $request->unique_amount, $request->payable_amount);
    }

    public function test_direct_recovery_command_can_issue_one_paid_waiting_order_without_worker(): void
    {
        config(['queue.default'=>'database']);
        $order=$this->checkout('bank');
        // Simulate an existing captured payment from the older queued code, including its ledger debit.
        $this->deposit($this->customer,10000);
        Financial::create(['creator'=>$this->customer->id,'for'=>$this->customer->id,'price'=>(int)$order->price,'type'=>'minus','approved'=>1,
            'store_order_id'=>$order->id,'entry_kind'=>'order_payment','description'=>'رزرو هزینه سفارش #'.$order->id]);
        $order->update(['paid_at'=>now(),'status'=>'paid','fulfillment_state'=>'waiting']);
        $this->artisan('orders:fulfill-paid',['--order'=>$order->id])->assertSuccessful();
        $this->assertSame('approved',$order->fresh()->status);
        $this->assertSame(1,Accounts::count());
        $this->artisan('orders:fulfill-paid',['--order'=>$order->id])->assertFailed();
        $this->assertSame(1,Accounts::count());
    }

    public function test_admin_receipt_feedback_and_open_details_track_real_issuance_result(): void
    {
        $order=$this->checkout('receipt');
        $this->group->update(['is_enabled'=>false]);
        $this->actingAs($this->admin);
        $panel=Livewire::test(\App\Livewire\Admin\StoreOrdersManager::class)->call('viewReceipt',$order->id)
            ->call('approveOrder',$order->id)->assertHasErrors('receipt')
            ->assertSet('selectedOrder.status','paid')->assertSet('selectedOrder.fulfillment_state','failed');
        $this->assertSame(0,Accounts::count());
        $this->group->update(['is_enabled'=>true]);
        $panel->call('retryFulfillment',$order->id)->assertHasNoErrors()->assertSet('selectedOrder.status','approved');
        $this->assertSame(1,Accounts::count());
        $this->assertSame(1,Financial::where('entry_kind','order_payment')->count());
    }

    public function test_zero_order_id_does_not_turn_targeted_recovery_into_a_bulk_operation(): void
    {
        $order=$this->checkout('bank');
        $order->update(['status'=>'paid','paid_at'=>now(),'fulfillment_state'=>'waiting']);
        $this->artisan('orders:fulfill-paid',['--order'=>'0'])->assertFailed();
        $this->assertSame(0,Accounts::count());
        $this->assertSame('waiting',$order->fresh()->fulfillment_state);
    }

    public function test_storefront_bank_checkout_ui_is_wired_and_uses_server_quote(): void
    {
        $this->promotion();
        Livewire::test(\App\Livewire\Store\Storefront::class)->call('selectPlan',$this->group->id)
            ->set('couponCode','SAVE10')->call('applyCoupon')->assertSet('selectedPlanPrice',9000)
            ->call('goToPayment')->set('paymentMethod','bank')->call('submitOrder')
            ->assertHasNoErrors()->assertSet('step',4)->assertSee('شناسه یکتای واریز');
        $this->assertSame(9000,(int)StoreOrder::first()->price);
    }
}
