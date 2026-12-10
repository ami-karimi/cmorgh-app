<?php

namespace Tests\Feature\V2ray;

use App\Jobs\RunXuiBulkOperation;
use App\Livewire\Admin\V2ray\BulkManager;
use App\Models\Accounts;
use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Models\XuiBulkItem;
use App\Modules\V2ray\Models\XuiBulkOperation;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Services\BulkService;
use App\Modules\V2ray\Support\Units;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class BulkOperationTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = 'https://panel.test:2053';

    private function group(): Group
    {
        return Group::create([
            'name' => 'V2Ray 5GB / 30d',
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 5,
            'expire_type' => 'days',
            'expire_value' => 30,
            'multi_login' => 1,
            'price' => 100000,
            'price_reseler' => 70000,
            'is_enabled' => 1,
        ]);
    }

    private function server(array $overrides = []): XuiServer
    {
        return XuiServer::create(array_merge([
            'name' => 'DE-1',
            'base_url' => self::PANEL,
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
            'priority' => 10,
        ], $overrides));
    }

    private function inbound(XuiServer $server, array $overrides = []): XuiInbound
    {
        return XuiInbound::create(array_merge([
            'xui_server_id' => $server->id,
            'remote_id' => 3,
            'remark' => 'VLESS-443',
            'protocol' => 'vless',
            'port' => 443,
            'network' => 'tcp',
            'security' => 'reality',
            'settings' => ['clients' => []],
            'enable' => true,
            'is_saleable' => true,
        ], $overrides));
    }

    private function account(Group $group, array $overrides = []): Accounts
    {
        return Accounts::create(array_merge([
            'username' => 'usr_' . Str::lower(Str::random(6)),
            'password' => 'pw',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 5 * Units::BYTES_PER_GB,
            'usage' => Units::BYTES_PER_GB,
            'expire_date' => now()->startOfSecond()->addDays(30),
            'expire_set' => 1,
            'is_enabled' => 1,
            'creator' => null,
        ], $overrides));
    }

    private function mapping(Accounts $account, XuiServer $server, XuiInbound $inbound, array $overrides = []): XuiClient
    {
        return XuiClient::create(array_merge([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'xui_inbound_id' => $inbound->id,
            'email' => 'arta-' . $account->id . '-' . $account->username,
            'client_uuid' => (string) Str::uuid(),
            'sub_id' => Str::random(20),
            'protocol' => 'vless',
            'sync_state' => 'active',
            'remote_enable' => true,
        ], $overrides));
    }

    private function user(string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $email,
            'password' => bcrypt('secret'),
            'role' => $role,
            'creator' => 0,
            'is_active' => 1,
        ]);
    }

    public function test_preview_counts_targets_and_computes_before_after(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);

        $agent = $this->user('agent', 'filter-agent@test.local');

        $first = $this->account($group);
        $second = $this->account($group, ['usage' => 2 * Units::BYTES_PER_GB]);
        $expired = $this->account($group, ['expire_date' => now()->startOfSecond()->subDays(5), 'is_enabled' => 0]);
        $first->forceFill(['creator' => $agent->id])->save();
        $this->mapping($first, $server, $inbound);
        $this->mapping($second, $server, $inbound);
        $this->mapping($expired, $server, $inbound);

        // Not a V2Ray account.
        $other = $this->account($group, ['service_group' => 'wireguard']);
        $this->mapping($other, $server, $inbound);

        // V2Ray account without an active panel mapping.
        $withoutMapping = $this->account($group);
        $this->mapping($withoutMapping, $server, $inbound, ['sync_state' => 'error']);

        $service = app(BulkService::class);

        $all = $service->preview(['status' => 'all'], XuiBulkOperation::TYPE_ADD_DAYS, 10);
        $this->assertSame(3, $all['count']);
        $this->assertCount(3, $all['rows']);
        $this->assertSame(0, $all['error_count']);

        $row = collect($all['rows'])->firstWhere('account_id', $first->id);
        $this->assertNotNull($row);
        $this->assertSame($first->username, $row['username']);
        $this->assertSame($server->name, $row['server']);
        $this->assertSame((int) $first->max_usage, $row['before']['max_usage']);
        $this->assertSame(
            $first->expire_date->copy()->addDays(10)->getTimestamp(),
            \Carbon\Carbon::parse($row['after']['expire_date'])->getTimestamp()
        );

        $this->assertSame(2, $service->preview(['status' => 'active'], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
        $this->assertSame(1, $service->preview(['status' => 'expired'], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
        $this->assertSame(1, $service->preview(['status' => 'suspended'], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
        $this->assertSame(1, $service->preview(['status' => 'all', 'usage_min' => 1.5], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
        $this->assertSame(3, $service->preview(['status' => 'all', 'server_id' => $server->id], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
        $this->assertSame(3, $service->preview(['status' => 'all', 'inbound_id' => $inbound->id], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
        $this->assertSame(3, $service->preview(['status' => 'all', 'group_id' => $group->id], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
        $this->assertSame(1, $service->preview(['status' => 'all', 'creator_id' => $agent->id], XuiBulkOperation::TYPE_ADD_DAYS, 10)['count']);
    }

    public function test_amount_limits_are_enforced_on_preview(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $account = $this->account($group, ['usage' => 4 * Units::BYTES_PER_GB]);
        $this->mapping($account, $server, $inbound);

        $service = app(BulkService::class);

        $this->expectException(\InvalidArgumentException::class);
        $service->preview(['status' => 'all'], XuiBulkOperation::TYPE_ADD_DAYS, 0);
    }

    public function test_sub_gb_below_current_usage_is_flagged_and_not_sent(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $account = $this->account($group, ['usage' => 4 * Units::BYTES_PER_GB]);
        $this->mapping($account, $server, $inbound);

        Http::fake([self::PANEL . '/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null])]);

        $service = app(BulkService::class);
        $preview = $service->preview(['status' => 'all'], XuiBulkOperation::TYPE_SUB_GB, 2);

        $this->assertSame(1, $preview['count']);
        $this->assertSame(1, $preview['error_count']);
        $this->assertNotNull($preview['rows'][0]['error']);

        $operation = $service->create(['status' => 'all'], XuiBulkOperation::TYPE_SUB_GB, 2);
        $service->run($operation);

        $this->assertSame(0, $operation->fresh()->succeeded);
        $this->assertSame(1, $operation->fresh()->failed);
        $this->assertSame((int) $account->max_usage, (int) $account->fresh()->max_usage);
        $this->assertSame(XuiBulkItem::STATUS_FAILED, XuiBulkItem::firstOrFail()->status);
        Http::assertNothingSent();
    }

    public function test_add_days_updates_remote_payload_first_and_then_the_account(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $account = $this->account($group);
        $this->mapping($account, $server, $inbound);

        Http::fake([
            self::PANEL . '/panel/api/clients/update/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);

        $originalExpire = $account->expire_date->copy();
        $expectedMs = $originalExpire->copy()->addDays(30)->getTimestamp() * 1000;

        $service = app(BulkService::class);
        $operation = $service->create(['status' => 'all'], XuiBulkOperation::TYPE_ADD_DAYS, 30);

        $this->assertSame(XuiBulkOperation::STATUS_PENDING, $operation->status);
        $this->assertSame(1, $operation->previewed_count);
        $this->assertNotNull($operation->confirmed_at);

        RunXuiBulkOperation::dispatchSync($operation->id);

        $operation->refresh();
        $this->assertSame(XuiBulkOperation::STATUS_COMPLETED, $operation->status);
        $this->assertSame(1, $operation->succeeded);
        $this->assertSame(1, $operation->processed);
        $this->assertNotNull($operation->started_at);
        $this->assertNotNull($operation->finished_at);

        $this->assertSame(
            $originalExpire->copy()->addDays(30)->getTimestamp(),
            $account->fresh()->expire_date->getTimestamp()
        );

        Http::assertSent(function (Request $request) use ($account, $expectedMs) {
            return str_contains($request->url(), '/panel/api/clients/update/')
                && str_contains(urldecode($request->url()), 'arta-' . $account->id)
                && $request['totalGB'] === (int) $account->max_usage
                && $request['expiryTime'] === $expectedMs;
        });

        $item = XuiBulkItem::firstOrFail();
        $this->assertSame(XuiBulkItem::STATUS_SUCCESS, $item->status);
        $this->assertSame(1, $item->attempts);
        $this->assertSame((int) $account->max_usage, $item->before['max_usage']);
        $this->assertSame(
            $originalExpire->copy()->addDays(30)->getTimestamp(),
            \Carbon\Carbon::parse($item->after['expire_date'])->getTimestamp()
        );
    }

    public function test_sub_days_never_moves_expiry_before_now_and_records_the_clamp(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $account = $this->account($group, ['expire_date' => now()->startOfSecond()->subDays(10)]);
        $this->mapping($account, $server, $inbound);

        Http::fake([
            self::PANEL . '/panel/api/clients/update/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);

        $service = app(BulkService::class);
        $preview = $service->preview(['status' => 'all'], XuiBulkOperation::TYPE_SUB_DAYS, 30);
        $this->assertTrue((bool) ($preview['rows'][0]['after']['clamped'] ?? false));

        $operation = $service->create(['status' => 'all'], XuiBulkOperation::TYPE_SUB_DAYS, 30);
        $service->run($operation);

        $this->assertSame(1, $operation->fresh()->succeeded);
        $fresh = $account->fresh();
        $this->assertTrue($fresh->expire_date->gte(now()->subSeconds(2)));

        $item = XuiBulkItem::firstOrFail();
        $this->assertSame(XuiBulkItem::STATUS_SUCCESS, $item->status);
        $this->assertTrue($item->wasClamped());
        $this->assertArrayHasKey('note', $item->after);

        Http::assertSent(fn (Request $request) => abs(($request['expiryTime'] ?? 0) - (now()->getTimestamp() * 1000)) < 5000);
    }

    public function test_reset_usage_calls_the_panel_and_zeroes_the_account_counters(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $account = $this->account($group, [
            'usage' => 3 * Units::BYTES_PER_GB,
            'upload_usage' => Units::BYTES_PER_GB,
            'download_usage' => 2 * Units::BYTES_PER_GB,
        ]);
        $this->mapping($account, $server, $inbound);

        Http::fake([
            self::PANEL . '/panel/api/clients/resetTraffic/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);

        $operation = app(BulkService::class)->create(['status' => 'all'], XuiBulkOperation::TYPE_RESET_USAGE, 0);
        app(BulkService::class)->run($operation);

        $account->refresh();
        $this->assertSame(0, (int) $account->usage);
        $this->assertSame(0, (int) $account->upload_usage);
        $this->assertSame(0, (int) $account->download_usage);
        $this->assertSame(1, $operation->fresh()->succeeded);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/panel/api/clients/resetTraffic/'));
    }

    public function test_disable_updates_the_panel_then_the_account_state(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $account = $this->account($group);
        $mapping = $this->mapping($account, $server, $inbound);

        Http::fake([
            self::PANEL . '/panel/api/clients/update/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);

        $service = app(BulkService::class);
        $operation = $service->create(['status' => 'all'], XuiBulkOperation::TYPE_DISABLE, 0);
        $service->run($operation);

        $this->assertSame(1, $operation->fresh()->succeeded);
        $this->assertFalse((bool) $account->fresh()->is_enabled);
        $this->assertNotNull($account->fresh()->disabled_at);
        $this->assertFalse((bool) $mapping->fresh()->remote_enable);

        $item = XuiBulkItem::firstOrFail();
        $this->assertFalse((bool) $item->after['is_enabled']);
        Http::assertSent(fn (Request $request) => ($request['enable'] ?? null) === false);
    }

    public function test_failed_items_can_be_retried_without_touching_successful_ones(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $first = $this->account($group);
        $second = $this->account($group);
        $this->mapping($first, $server, $inbound);
        $this->mapping($second, $server, $inbound);

        Http::fake([
            self::PANEL . '/panel/api/clients/update/*' => Http::sequence()
                ->push(['success' => true, 'msg' => 'ok', 'obj' => null])
                ->push(['success' => false, 'msg' => 'panel rejected', 'obj' => null])
                ->push(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);

        $service = app(BulkService::class);
        $operation = $service->create(['status' => 'all'], XuiBulkOperation::TYPE_ADD_DAYS, 5);
        $service->run($operation);

        $operation->refresh();
        $this->assertSame(1, $operation->succeeded);
        $this->assertSame(1, $operation->failed);
        $this->assertSame(2, $operation->processed);
        $this->assertSame(1, XuiBulkItem::where('status', XuiBulkItem::STATUS_FAILED)->count());

        $result = $service->retryFailed($operation->fresh());

        $this->assertSame(1, $result['retried']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame(2, $result['succeeded']);
        $this->assertSame(0, XuiBulkItem::where('status', XuiBulkItem::STATUS_FAILED)->count());

        $this->assertSame(2, (int) XuiBulkItem::orderByDesc('attempts')->firstOrFail()->attempts);
    }

    public function test_bulk_page_requires_the_manage_gate(): void
    {
        $admin = $this->user('admin', 'admin@test.local');
        $manager = $this->user('manager', 'manager@test.local');
        $agent = $this->user('agent', 'agent@test.local');

        $this->assertTrue(Gate::forUser($admin)->allows('v2ray.bulk.run'));
        $this->assertTrue(Gate::forUser($manager)->allows('v2ray.bulk.run'));
        $this->assertFalse(Gate::forUser($agent)->allows('v2ray.bulk.run'));

        Livewire::actingAs($admin)
            ->test(BulkManager::class)
            ->assertOk()
            ->assertSee('عملیات گروهی V2Ray');

        Livewire::actingAs($agent)
            ->test(BulkManager::class)
            ->assertForbidden();
    }

    public function test_livewire_preview_then_confirm_then_run_flow(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        $account = $this->account($group);
        $this->mapping($account, $server, $inbound);

        $admin = $this->user('admin', 'admin@test.local');

        Http::fake([
            self::PANEL . '/panel/api/clients/update/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);

        $component = Livewire::actingAs($admin)
            ->test(BulkManager::class)
            ->set('type', XuiBulkOperation::TYPE_ADD_DAYS)
            ->set('amount', 7)
            ->call('preview')
            ->assertOk()
            ->assertSet('previewCount', 1)
            ->assertSee($account->username);

        // Explicit confirmation is mandatory.
        $component->set('confirmed', false)
            ->call('createAndRun')
            ->assertHasErrors('confirmed');

        $this->assertDatabaseCount('xui_bulk_operations', 0);

        $component->set('confirmed', true)
            ->call('createAndRun')
            ->assertOk();

        $operation = XuiBulkOperation::firstOrFail();
        $this->assertSame(XuiBulkOperation::TYPE_ADD_DAYS, $operation->type);
        $this->assertSame(7, $operation->amount);
        $this->assertSame(1, $operation->previewed_count);
        $this->assertSame(XuiBulkOperation::STATUS_COMPLETED, $operation->status);
        $this->assertSame(1, $operation->succeeded);
        $this->assertSame(
            $account->expire_date->copy()->addDays(7)->getTimestamp(),
            $account->fresh()->expire_date->getTimestamp()
        );

        // The per-item results panel must render the processed row.
        $component->call('viewResults', $operation->id)
            ->assertOk()
            ->assertSee($account->username)
            ->assertSee('موفق');
    }
}
