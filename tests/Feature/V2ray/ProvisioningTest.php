<?php

namespace Tests\Feature\V2ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiGroupInbound;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiSubscription;
use App\Modules\V2ray\Services\InboundSync;
use App\Modules\V2ray\Services\PlanCatalog;
use App\Modules\V2ray\Services\Provisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private function group(): Group
    {
        return Group::create([
            'name' => 'V2Ray 5GB / 30d',
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 5,
            'expire_type' => 'days',
            'expire_value' => 30,
            'multi_login' => 2,
            'price' => 100000,
            'price_reseler' => 70000,
            'is_enabled' => 1,
            'first_login' => 1,
        ]);
    }

    private function server(array $overrides = []): XuiServer
    {
        return XuiServer::create(array_merge([
            'name' => 'DE-1',
            'base_url' => 'https://panel.test:2053',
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
            'tag' => 'in-443',
            'protocol' => 'vless',
            'port' => 443,
            'network' => 'tcp',
            'security' => 'reality',
            'settings' => ['clients' => []],
            'stream_settings' => ['network' => 'tcp', 'security' => 'reality'],
            'enable' => true,
            'is_saleable' => true,
        ], $overrides));
    }

    private function account(Group $group, array $overrides = []): Accounts
    {
        return Accounts::create(array_merge([
            'username' => 'usr_test1',
            'password' => 'pw',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 5 * 1073741824,
            'expire_date' => now()->addDays(30),
            'expire_set' => 1,
            'is_enabled' => 1,
            'creator' => 1,
        ], $overrides));
    }

    public function test_plan_requires_an_explicit_saleable_inbound(): void
    {
        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);

        $this->assertNull(PlanCatalog::choose($group));
        $this->assertTrue(PlanCatalog::allowedInbounds($group)->isEmpty());

        XuiGroupInbound::create(['group_id' => $group->id, 'xui_inbound_id' => $inbound->id, 'priority' => 1]);

        $chosen = PlanCatalog::choose($group);
        $this->assertNotNull($chosen);
        $this->assertSame($inbound->id, $chosen->id);
    }

    public function test_provision_creates_the_remote_client_and_the_mapping(): void
    {
        Http::fake([
            'https://panel.test:2053/panel/api/clients/add' => Http::response(['success' => true, 'msg' => 'created', 'obj' => null]),
        ]);

        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        XuiGroupInbound::create(['group_id' => $group->id, 'xui_inbound_id' => $inbound->id, 'priority' => 1]);
        $account = $this->account($group);

        $result = (new Provisioner())->provision($account);

        $this->assertTrue($result->ok, $result->message);

        $mapping = XuiClient::where('account_id', $account->id)->firstOrFail();
        $this->assertSame('active', $mapping->sync_state);
        $this->assertSame('arta-' . $account->id . '-usr_test1', $mapping->email);
        $this->assertSame($server->id, $mapping->xui_server_id);
        $this->assertSame($inbound->id, $mapping->xui_inbound_id);
        $this->assertSame(0, $mapping->limit_ip); // no per-plan IP limit configured
        $this->assertNotNull(XuiSubscription::where('account_id', $account->id)->first());
        $this->assertSame((string) $mapping->client_uuid, (string) $account->fresh()->uuid_v2ray);

        Http::assertSent(function (Request $request) use ($account) {
            return str_ends_with($request->url(), '/panel/api/clients/add')
                && $request['inboundIds'] === [3]
                && $request['client']['email'] === 'arta-' . $account->id . '-usr_test1'
                && $request['client']['totalGB'] === 5 * 1073741824
                && $request['client']['expiryTime'] === $account->expire_date->getTimestamp() * 1000
                && $request['client']['enable'] === true;
        });
    }

    public function test_provision_is_idempotent_for_an_active_service(): void
    {
        Http::fake([
            'https://panel.test:2053/panel/api/clients/add' => Http::response(['success' => true, 'obj' => null]),
        ]);

        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        XuiGroupInbound::create(['group_id' => $group->id, 'xui_inbound_id' => $inbound->id, 'priority' => 1]);
        $account = $this->account($group);

        $provisioner = new Provisioner();
        $first = $provisioner->provision($account);
        $second = $provisioner->provision($account->fresh());

        $this->assertTrue($first->ok);
        $this->assertTrue($second->ok);
        $this->assertTrue((bool) ($second->data['already'] ?? false));
        $this->assertSame(1, XuiClient::where('account_id', $account->id)->count());

        Http::assertSentCount(1);
    }

    public function test_full_account_creation_provisions_v2ray_and_subscription(): void
    {
        Http::fake([
            'https://panel.test:2053/panel/api/clients/add' => Http::response(['success' => true, 'obj' => null]),
        ]);

        $group = $this->group();
        $server = $this->server();
        $inbound = $this->inbound($server);
        XuiGroupInbound::create(['group_id' => $group->id, 'xui_inbound_id' => $inbound->id, 'priority' => 1]);

        $result = app(\App\Services\AccountProvisioningService::class)->createFullAccount(
            [
                'name' => 'E2E Customer',
                'email' => 'e2e@test.local',
                'phone' => '09120000000',
                'password' => 'secret123',
                'custom_creator' => 1,
            ],
            [
                'username' => 'e2e_usr',
                'password' => 'pw',
                'group_id' => $group->id,
                'service_group' => 'v2ray',
                'multi_login' => 1,
                'expire_type' => 'days',
                'expire_value' => 30,
                'expire_date' => now()->addDays(30),
                'expire_set' => 1,
                'is_enabled' => 1,
                'exp_val_minute' => 43200,
                'max_usage' => 5 * 1073741824,
            ],
            null,
            false,
            false
        );

        $this->assertInstanceOf(\App\Models\Accounts::class, $result);
        $this->assertSame('v2ray', $result->service_group);

        $mapping = XuiClient::where('account_id', $result->id)->first();
        $this->assertNotNull($mapping);
        $this->assertSame('active', $mapping->sync_state);
        $this->assertNotNull(XuiSubscription::where('account_id', $result->id)->first());
        $this->assertNotNull($result->fresh()->v2ray_id);
    }

    public function test_provision_fails_cleanly_without_a_saleable_inbound(): void
    {
        $group = $this->group();
        $account = $this->account($group);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Inbound');

        (new Provisioner())->provision($account);
    }

    public function test_inbound_sync_imports_and_marks_removed_inbounds_unsellable(): void
    {
        $server = $this->server();
        $existing = $this->inbound($server, ['remote_id' => 9, 'is_saleable' => true]);

        Http::fake([
            'https://panel.test:2053/panel/api/inbounds/list' => Http::response(['success' => true, 'obj' => [[
                'id' => 3,
                'remark' => 'DE-VLESS',
                'tag' => 'in-443',
                'protocol' => 'vless',
                'port' => 443,
                'enable' => true,
                'total' => 0,
                'up' => 100,
                'down' => 200,
                'settings' => ['clients' => [['email' => 'a'], ['email' => 'b']]],
                'streamSettings' => ['network' => 'ws', 'security' => 'tls'],
            ]]]),
        ]);

        $result = (new InboundSync($server))->run();

        $this->assertTrue($result->ok);
        $this->assertSame(1, $result->data['synced']);

        $synced = XuiInbound::where('xui_server_id', $server->id)->where('remote_id', 3)->firstOrFail();
        $this->assertSame('ws', $synced->network);
        $this->assertSame('tls', $synced->security);
        $this->assertSame(2, $synced->clients_count);
        $this->assertFalse($synced->is_saleable, 'sync must not publish an inbound for sale');

        $existing->refresh();
        $this->assertFalse($existing->enable);
        $this->assertFalse($existing->is_saleable);
        $this->assertNotNull($server->fresh()->last_synced_at);
    }
}
