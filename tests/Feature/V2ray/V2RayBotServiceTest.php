<?php

namespace Tests\Feature\V2Ray;

use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\Financial;
use App\Models\Group;
use App\Models\Setting;
use App\Models\User;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiSubscription;
use App\Services\V2Ray\V2RayAccountService;
use App\Services\V2Ray\V2RayAddonService;
use App\Services\V2Ray\V2RayCreationService;
use App\Services\V2Ray\V2RayManagementService;
use App\Services\V2Ray\V2RayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\V2RayBotFixtures;
use Tests\TestCase;

class V2RayBotServiceTest extends TestCase
{
    use RefreshDatabase;
    use V2RayBotFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeXuiPanel();
        Setting::set('CREATE_V2_ACCOUNT', '1');
        Setting::set('V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB', '10000');
    }

    private function actors(): array
    {
        $admin = $this->makeUser('admin', 0, ['telegram_id' => '1000']);
        $agent = $this->makeUser('agent', 0, ['telegram_id' => '1001']);
        $sub = $this->makeUser('sub_agent', $agent->id, ['telegram_id' => '1002']);
        $customer = $this->makeUser('customer', $agent->id, ['telegram_id' => '1003']);
        $otherAgent = $this->makeUser('agent', 0, ['telegram_id' => '1004']);
        $otherCustomer = $this->makeUser('customer', $otherAgent->id, ['telegram_id' => '1005']);

        return [$admin, $agent, $sub, $customer, $otherAgent, $otherCustomer];
    }

    public function test_creation_provisions_on_3xui_and_returns_subscription_link(): void
    {
        [$admin, , , $customer] = $this->actors();
        [$group, $server, $inbound] = $this->makeSaleablePlan();

        $result = app(V2RayCreationService::class)->create($admin, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => $customer->id,
            'title' => 'سرویس تست مدیر',
        ], 'tok-admin-1');

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $account = $result['account'];
        $this->assertSame('v2ray', $account->service_group);
        $this->assertSame('سرویس تست مدیر', $account->remark_v2ray);
        $this->assertSame((int) $customer->id, (int) $account->creator);

        $mapping = XuiClient::where('account_id', $account->id)->first();
        $this->assertNotNull($mapping);
        $this->assertSame('active', $mapping->sync_state);
        $this->assertSame($server->id, $mapping->xui_server_id);
        $this->assertSame($inbound->id, $mapping->xui_inbound_id);
        $this->assertNotNull(XuiSubscription::where('account_id', $account->id)->first());
        $this->assertStringContainsString('/v2ray/sub/', $result['connection']['connection']['subscription_url']);
        $this->assertSame(0, Financial::where('type', 'minus')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'v2ray.created', 'entity_id' => $account->id]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/panel/api/clients/add'));
    }

    public function test_reseller_creation_charges_reseller_and_rejects_foreign_customer(): void
    {
        [$admin, $agent, , $customer, $otherAgent, $otherCustomer] = $this->actors();
        $this->credit($agent, 500000);
        [$group, $server] = $this->makeSaleablePlan();

        $creation = app(V2RayCreationService::class);

        $foreign = $creation->create($agent, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => $otherCustomer->id,
        ], 'tok-foreign');
        $this->assertFalse($foreign['status']);
        $this->assertSame(0, Accounts::count());

        $result = $creation->create($agent, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => 'new',
            'new_customer' => ['name' => 'مشتری جدید', 'phone' => '09120000000'],
        ], 'tok-reseller');

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $this->assertSame(1, Accounts::count());
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);
        $newCustomer = $result['customer'];
        $this->assertSame('customer', $newCustomer->role);
        $this->assertSame((int) $agent->id, (int) $newCustomer->creator);
        $this->assertSame(0, Financial::where('for', $newCustomer->id)->where('type', 'minus')->count());

        $replay = $creation->create($agent, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => 'new',
            'new_customer' => ['name' => 'مشتری جدید', 'phone' => '09120000000'],
        ], 'tok-reseller');
        $this->assertTrue($replay['status']);
        $this->assertTrue($replay['idempotent'] ?? false);
        $this->assertSame(1, Accounts::count());
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);
    }

    public function test_customer_self_purchase_charges_customer_and_agent_chain(): void
    {
        [$admin, $agent, , $customer] = $this->actors();
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        [$group, $server] = $this->makeSaleablePlan();

        $result = app(V2RayCreationService::class)->create($customer, [
            'group_id' => $group->id,
            'server_id' => $server->id,
        ], 'tok-customer');

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $this->assertSame(500000 - 100000, $customer->fresh()->balance);
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);
        $this->assertSame((int) $customer->id, (int) $result['account']->creator);
        $this->assertNotNull(XuiClient::where('account_id', $result['account']->id)->first());
    }

    public function test_sub_reseller_can_only_create_for_own_network_and_pays_marked_up_price(): void
    {
        [$admin, $agent, $sub, $customer, $otherAgent, $otherCustomer] = $this->actors();
        $agent->update(['sub_agent_markup' => 10]);
        $this->credit($sub, 500000);
        $this->credit($agent, 500000);
        [$group, $server] = $this->makeSaleablePlan();

        $creation = app(V2RayCreationService::class);

        $parentCustomer = $creation->create($sub, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => $customer->id,
        ], 'tok-parent-customer');
        $this->assertFalse($parentCustomer['status']);

        $foreign = $creation->create($sub, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => $otherCustomer->id,
        ], 'tok-other');
        $this->assertFalse($foreign['status']);

        $own = $creation->create($sub, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => 'new',
            'new_customer' => ['name' => 'مشتری زیرنماینده'],
        ], 'tok-sub-own');
        $this->assertTrue($own['status'], $own['message'] ?? '');
        $this->assertSame((int) $sub->id, (int) $own['customer']->creator);
        // Sub pays 60000 + 10% parent markup = 66000; the parent agent pays 60000 wholesale.
        $this->assertSame(500000 - 66000, $sub->fresh()->balance);
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);
    }

    public function test_creation_is_blocked_by_global_flag_and_per_reseller_flag(): void
    {
        [$admin, $agent, $sub, $customer] = $this->actors();
        [$group, $server] = $this->makeSaleablePlan();

        $creation = app(V2RayCreationService::class);

        Setting::set('CREATE_V2_ACCOUNT', '0');
        $this->assertFalse($creation->canCreate($agent));
        $this->assertFalse($creation->create($admin, [
            'group_id' => $group->id,
            'protocol' => 'vless',
            'customer_id' => 'new',
            'new_customer' => ['name' => 'x'],
        ], 'tok-off')['status']);
        $this->assertSame(0, Accounts::count());

        Setting::set('CREATE_V2_ACCOUNT', '1');
        $this->assertTrue($creation->canCreate($agent));
        $agent->update(['v2ray_enabled' => 0]);
        $this->assertFalse($creation->canCreate($agent->fresh()));
        $this->assertFalse($creation->canCreate($sub->fresh()));
        $this->assertFalse($creation->canCreate($customer->fresh()));
        $this->assertTrue($creation->canCreate($admin->fresh()));
    }

    public function test_failed_panel_provisioning_rolls_back_account_and_money(): void
    {
        [, $agent] = $this->actors();
        $this->credit($agent, 500000);
        [$group, $server] = $this->makeSaleablePlan();

        /** @var \Illuminate\Http\Client\Factory $httpFactory */
        $httpFactory = Http::getFacadeRoot();
        $stubs = new \ReflectionProperty($httpFactory, 'stubCallbacks');
        $stubs->setAccessible(true);
        $stubs->setValue($httpFactory, new \Illuminate\Support\Collection());
        Http::fake([
            self::PANEL . '/panel/api/clients/add' => Http::response(['success' => false, 'msg' => 'panel down'], 500),
            self::PANEL . '/panel/api/clients/get/*' => Http::response(['success' => false, 'msg' => 'not found'], 404),
            self::PANEL . '/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);

        $result = app(V2RayCreationService::class)->create($agent, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => 'new',
            'new_customer' => ['name' => 'بدون سرور'],
        ], 'tok-fail');

        $this->assertFalse($result['status']);
        $this->assertSame(0, Accounts::count());
        $this->assertSame(0, Financial::where('type', 'minus')->count());
        $this->assertSame(500000, $agent->fresh()->balance);
        $this->assertFalse(User::where('name', 'بدون سرور')->exists());
    }

    public function test_addon_purchase_charges_hierarchy_and_syncs_panel_volume(): void
    {
        [$admin, $agent, , $customer] = $this->actors();
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $group = $this->makeV2RayPlan();
        $account = $this->makeV2RayAccount($customer, $group);
        $oldMax = (int) $account->max_usage;
        $agent->update(['discount_percent' => 40]);

        $addon = app(V2RayAddonService::class);
        $quote = $addon->quote($account, 10, $customer);
        $this->assertTrue($quote['status'], $quote['message'] ?? '');
        $this->assertSame(100000, $quote['payable']);

        $result = $addon->purchase($account, 10, $customer, 'addon-1');
        $this->assertTrue($result['status'], $result['message'] ?? '');
        $this->assertSame($oldMax + 10 * 1024 * 1024 * 1024, (int) $account->fresh()->max_usage);
        $this->assertSame(500000 - 100000, $customer->fresh()->balance);
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/panel/api/clients/update/'));

        $replay = $addon->purchase($account, 10, $customer, 'addon-1');
        $this->assertTrue($replay['status']);
        $this->assertTrue($replay['idempotent'] ?? false);
        $this->assertSame($oldMax + 10 * 1024 * 1024 * 1024, (int) $account->fresh()->max_usage);
        $this->assertSame(500000 - 100000, $customer->fresh()->balance);
    }

    public function test_addon_fails_without_balance_or_for_unlimited_service(): void
    {
        [$admin, $agent, , $customer] = $this->actors();
        $group = $this->makeV2RayPlan();
        $account = $this->makeV2RayAccount($customer, $group);
        $oldMax = (int) $account->max_usage;

        $addon = app(V2RayAddonService::class);
        $broke = $addon->purchase($account, 10, $customer, 'addon-broke');
        $this->assertFalse($broke['status']);
        $this->assertSame($oldMax, (int) $account->fresh()->max_usage);
        $this->assertSame(0, Financial::where('type', 'minus')->count());

        $this->credit($customer, 500000);
        $unlimited = $this->makeV2RayAccount($customer, $group, ['max_usage' => 0]);
        $this->assertFalse($addon->quote($unlimited, 5, $customer)['status']);

        Setting::set('V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB', '0');
        $this->assertFalse($addon->quote($account, 5, $customer)['status']);
    }

    public function test_admin_management_adjustments_sync_panel_and_audit(): void
    {
        [$admin, $agent, , $customer] = $this->actors();
        [$group, $server, $inbound] = $this->makeSaleablePlan();
        $account = $this->makeV2RayAccount($customer, $group, [], $inbound);
        $management = app(V2RayManagementService::class);

        $this->assertFalse($management->adjustVolume($account, 5, 'add', $agent)['status']);

        $oldMax = (int) $account->max_usage;
        $added = $management->adjustVolume($account, 5, 'add', $admin);
        $this->assertTrue($added['status'], $added['message'] ?? '');
        $this->assertSame($oldMax + 5 * 1024 * 1024 * 1024, (int) $account->fresh()->max_usage);

        $reduced = $management->adjustVolume($account, 5, 'reduce', $admin);
        $this->assertTrue($reduced['status']);
        $this->assertSame($oldMax, (int) $account->fresh()->max_usage);

        $this->assertFalse($management->adjustVolume($account, 100, 'reduce', $admin)['status']);

        $expiry = $management->setExpiry($account, now()->addDays(12), $admin);
        $this->assertTrue($expiry['status'], $expiry['message'] ?? '');
        $this->assertSame(now()->addDays(12)->toDateString(), $account->fresh()->expire_date->toDateString());

        // Second allowed server for the same plan.
        $server2 = $this->makeXuiServer(['name' => 'NL-1', 'region' => 'Netherlands']);
        $inbound2 = $this->makeXuiInbound($server2, ['remote_id' => 4, 'protocol' => 'vmess', 'port' => 8080]);
        $this->attachPlanInbound($group, $inbound2, 2);

        $changed = $management->changeNode($account->fresh(), $server2->id, $admin);
        $this->assertTrue($changed['status'], $changed['message'] ?? '');
        $mapping = XuiClient::where('account_id', $account->id)->first();
        $this->assertSame($server2->id, $mapping->xui_server_id);
        $this->assertSame($inbound2->id, $mapping->xui_inbound_id);
        $this->assertSame($server2->id, (int) $account->fresh()->v2ray_location);

        $disabled = $management->setStatus($account->fresh(), false, $agent);
        $this->assertTrue($disabled['status'], $disabled['message'] ?? '');
        $this->assertFalse((bool) $account->fresh()->is_enabled);

        $foreign = $management->setStatus($account->fresh(), true, $this->makeUser('agent'));
        $this->assertFalse($foreign['status']);

        $this->assertTrue(AuditLog::where('action', 'v2ray.node_changed')->exists());
        $this->assertTrue(AuditLog::where('action', 'v2ray.status_changed')->exists());
    }

    public function test_admin_delete_removes_remote_client_and_keeps_customer(): void
    {
        [$admin, $agent, , $customer] = $this->actors();
        $this->credit($customer, 500000);
        $account = $this->makeV2RayAccount($customer);

        $result = app(V2RayManagementService::class)->deleteAccount($account, $admin);
        $this->assertTrue($result['status'], $result['message'] ?? '');
        $this->assertNull(Accounts::find($account->id));
        $this->assertNotNull(User::find($customer->id));
        $this->assertSame(1, Financial::where('for', $customer->id)->count());
        Http::assertSent(fn ($request) => str_contains($request->url(), '/panel/api/clients/del/'));
    }

    public function test_management_renewal_is_idempotent_and_charges_correctly(): void
    {
        [, $agent, , $customer] = $this->actors();
        $this->credit($agent, 500000);
        $this->credit($customer, 500000);
        $oldGroup = $this->makeV2RayPlan(['name' => 'V2Ray Old']);
        $newGroup = $this->makeV2RayPlan(['name' => 'V2Ray New', 'group_volume' => 60, 'price' => 200000, 'price_reseler' => 120000]);
        $account = $this->makeV2RayAccount($customer, $oldGroup);
        $oldExpiry = $account->expire_date->copy();

        $management = app(V2RayManagementService::class);
        $result = $management->renew($account, $newGroup, $customer, 'tg-customer-renew-1');
        $this->assertTrue($result['status'], $result['message'] ?? '');

        $fresh = $account->fresh();
        $this->assertSame((int) $newGroup->id, (int) $fresh->group_id);
        $this->assertGreaterThan($oldExpiry, $fresh->expire_date);
        $this->assertSame(60 * 1024 * 1024 * 1024, (int) $fresh->max_usage);
        $this->assertSame(500000 - 200000, $customer->fresh()->balance);
        $this->assertSame(500000 - 120000, $agent->fresh()->balance);
        $this->assertDatabaseHas('renewal_operations', ['account_id' => $account->id, 'status' => 'completed']);

        $replay = $management->renew($account->fresh(), $newGroup, $customer, 'tg-customer-renew-1');
        $this->assertTrue($replay['status']);
        $this->assertTrue($replay['idempotent'] ?? false);
        $this->assertSame(500000 - 200000, $customer->fresh()->balance);
        $this->assertSame(1, Financial::where('for', $customer->id)->where('type', 'minus')->count());
    }

    public function test_reseller_renewal_charges_agent_only_and_respects_visibility(): void
    {
        [, $agent, , $customer, $otherAgent] = $this->actors();
        $this->credit($agent, 500000);
        $group = $this->makeV2RayPlan();
        $account = $this->makeV2RayAccount($customer, $group);

        $management = app(V2RayManagementService::class);
        $this->assertFalse($management->renew($account, $group, $otherAgent, 'tg-foreign')['status']);

        $result = $management->renew($account, $group, $agent, 'tg-agent-renew');
        $this->assertTrue($result['status'], $result['message'] ?? '');
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);
        $this->assertSame(0, Financial::where('for', $customer->id)->where('type', 'minus')->count());
    }

    public function test_list_search_filter_pagination_and_visibility_are_scoped(): void
    {
        [$admin, $agent, $sub, $customer, $otherAgent, $otherCustomer] = $this->actors();
        [$group, $server] = $this->makeSaleablePlan();

        for ($i = 0; $i < 7; $i++) {
            $this->makeV2RayAccount($customer, $group, [
                'username' => 'near_customer_' . $i,
                'expire_date' => $i < 2 ? now()->addDay() : now()->addDays(20),
            ]);
        }
        $foreign = $this->makeV2RayAccount($otherCustomer, $group, ['username' => 'foreign_one']);
        $this->makeV2RayAccount($customer, $group, ['username' => 'expired_one', 'expire_date' => now()->subDay(), 'expired' => 1]);
        $quota = $this->makeV2RayAccount($customer, $group, ['username' => 'quota_one', 'usage' => 30 * 1024 * 1024 * 1024]);

        $accounts = app(V2RayAccountService::class);

        $page1 = $accounts->paginate($customer, [], 1);
        $this->assertSame(9, $page1->total());
        $this->assertCount(6, $page1->items());
        $page2 = $accounts->paginate($customer, [], 2);
        $this->assertCount(3, $page2->items());

        $this->assertNull($accounts->findVisible($customer, $foreign->id));
        $this->assertNull($accounts->findVisible($agent, $foreign->id));
        $this->assertNotNull($accounts->findVisible($otherCustomer, $foreign->id));
        $this->assertNotNull($accounts->findVisible($admin, $foreign->id));

        $this->assertSame(9, $accounts->count($agent));
        $this->assertSame(7, $accounts->count($customer, ['status' => 'active']));
        $this->assertSame(2, $accounts->count($customer, ['status' => 'near_expiry']));
        $this->assertSame(1, $accounts->count($customer, ['status' => 'expired']));
        $this->assertSame(1, $accounts->count($customer, ['status' => 'quota_exhausted']));

        $this->assertSame(9, $accounts->count($customer, ['node_id' => $server->id]));
        $this->assertSame(0, $accounts->count($customer, ['node_id' => $server->id + 50]));

        $this->assertSame(1, $accounts->count($customer, ['search' => 'expired_one']));
        $byId = $accounts->paginate($customer, ['search' => (string) $quota->id], 1);
        $this->assertTrue($byId->getCollection()->contains('id', $quota->id));
        $this->assertSame(9, $accounts->count($customer, ['search' => $customer->phone]));
        $this->assertSame(0, $accounts->count($agent, ['agent_id' => $otherAgent->id]));

        $margins = $accounts->priceMargins($agent);
        $this->assertNotEmpty($margins);
    }

    public function test_admin_can_create_new_customer_under_a_reseller_without_charge(): void
    {
        [$admin, $agent] = $this->actors();
        [$group, $server] = $this->makeSaleablePlan();

        $result = app(V2RayCreationService::class)->create($admin, [
            'group_id' => $group->id,
            'server_id' => $server->id,
            'customer_id' => 'new',
            'new_customer' => ['name' => 'مشتری زیر نماینده', 'phone' => '09121112233'],
            'owner_id' => $agent->id,
        ], 'tok-admin-new-under-agent');

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $this->assertSame((int) $agent->id, (int) $result['customer']->creator);
        $this->assertSame(0, Financial::where('type', 'minus')->count());
        $this->assertSame(0, (int) $agent->fresh()->balance);
    }

    public function test_alert_command_notifies_expiry_quota_and_low_volume_once_per_day(): void
    {
        [$admin, $agent, , $customer] = $this->actors();
        $group = $this->makeV2RayPlan();

        $this->makeV2RayAccount($customer, $group, ['expire_date' => now()->addDay()]);
        $this->makeV2RayAccount($customer, $group, ['usage' => 30 * 1024 * 1024 * 1024, 'expire_date' => now()->addDays(20)]);
        $this->makeV2RayAccount($customer, $group, ['usage' => 29 * 1024 * 1024 * 1024, 'expire_date' => now()->addDays(20)]);
        $this->makeV2RayAccount($customer, $group, ['usage' => 5 * 1024 * 1024 * 1024, 'expire_date' => now()->addDays(20)]);

        $this->artisan('v2ray:notify-alerts')->assertSuccessful();

        $this->assertDatabaseHas('user_notifications', ['user_id' => $customer->id, 'type' => 'v2ray', 'title' => 'نزدیک شدن به انقضای سرویس V2Ray']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $customer->id, 'type' => 'v2ray', 'title' => 'اتمام حجم سرویس V2Ray']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $customer->id, 'type' => 'v2ray', 'title' => 'کمبود حجم سرویس V2Ray']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $agent->id, 'type' => 'v2ray']);
        $this->assertDatabaseHas('user_notifications', ['audience' => 'admin', 'type' => 'v2ray']);

        $before = \App\Models\UserNotification::count();
        $this->artisan('v2ray:notify-alerts')->assertSuccessful();
        $this->assertSame($before, \App\Models\UserNotification::count());
    }
}
