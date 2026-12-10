<?php

namespace Tests\Feature\V2ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_mirrors_panel_usage_into_accounts(): void
    {
        $server = XuiServer::create([
            'name' => 'DE-1',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
        ]);

        $group = Group::create([
            'name' => 'V2Ray 10GB',
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 10,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 1000,
            'price_reseler' => 500,
            'is_enabled' => 1,
        ]);

        $account = Accounts::create([
            'username' => 'usr_sync',
            'password' => 'pw',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 10 * 1073741824,
            'expire_date' => now()->addDays(10),
            'is_enabled' => 1,
            'creator' => 1,
        ]);

        $inbound = XuiInbound::create([
            'xui_server_id' => $server->id,
            'remote_id' => 4,
            'remark' => 'IN',
            'protocol' => 'vless',
            'port' => 443,
            'enable' => true,
            'is_saleable' => true,
        ]);

        XuiClient::create([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'xui_inbound_id' => $inbound->id,
            'email' => 'arta-' . $account->id . '-usr_sync',
            'client_uuid' => 'uuid-1',
            'sub_id' => 'sub-1',
            'protocol' => 'vless',
            'sync_state' => 'active',
        ]);

        Http::fake([
            'https://panel.test:2053/panel/api/inbounds/list' => Http::response(['success' => true, 'obj' => [[
                'id' => 4,
                'remark' => 'IN',
                'protocol' => 'vless',
                'port' => 443,
                'enable' => true,
                'up' => 500,
                'down' => 1500,
                'clientStats' => [[
                    'email' => 'arta-' . $account->id . '-usr_sync',
                    'up' => 500,
                    'down' => 1500,
                    'enable' => true,
                    'lastOnline' => 1790000000000,
                ]],
            ]]]),
        ]);

        $this->artisan('vpn:xui-sync')->assertSuccessful();

        $account->refresh();
        $this->assertSame(2000, (int) $account->usage);
        $this->assertSame(500, (int) $account->upload_usage);
        $this->assertSame(1500, (int) $account->download_usage);
        $this->assertSame(2000, (int) XuiClient::first()->last_up + XuiClient::first()->last_down);
        $this->assertDatabaseHas('xui_usage_snapshots', ['account_id' => $account->id, 'up' => 500, 'down' => 1500]);
        $this->assertNotNull($server->fresh()->last_synced_at);
    }

    public function test_first_login_plan_starts_its_clock_on_the_first_real_connection(): void
    {
        $server = XuiServer::create([
            'name' => 'DE-3',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
        ]);

        $group = Group::create([
            'name' => 'First login V2Ray',
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 5,
            'expire_type' => 'days',
            'expire_value' => 30,
            'first_login' => 1,
            'price' => 1000,
            'price_reseler' => 500,
            'is_enabled' => 1,
        ]);

        $account = Accounts::create([
            'username' => 'usr_first',
            'password' => 'pw',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 5 * 1073741824,
            'expire_date' => null,
            'expire_set' => 0,
            'is_enabled' => 1,
            'creator' => 1,
        ]);

        $inbound = XuiInbound::create([
            'xui_server_id' => $server->id,
            'remote_id' => 6,
            'remark' => 'IN6',
            'protocol' => 'vless',
            'port' => 443,
            'enable' => true,
            'is_saleable' => true,
        ]);

        XuiClient::create([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'xui_inbound_id' => $inbound->id,
            'email' => 'arta-first',
            'client_uuid' => 'uuid-first',
            'sub_id' => 'sub-first',
            'protocol' => 'vless',
            'sync_state' => 'active',
        ]);

        Http::fake([
            'https://panel.test:2053/panel/api/inbounds/list' => Http::response(['success' => true, 'obj' => [[
                'id' => 6, 'remark' => 'IN6', 'protocol' => 'vless', 'port' => 443, 'enable' => true,
                'clientStats' => [[
                    'email' => 'arta-first', 'up' => 10, 'down' => 20, 'enable' => true,
                    'lastOnline' => 1790000000000,
                ]],
            ]]]),
            'https://panel.test:2053/panel/api/clients/update/*' => Http::response(['success' => true, 'obj' => null]),
        ]);

        $this->artisan('vpn:xui-sync')->assertSuccessful();

        $account->refresh();
        $this->assertSame(1, (int) $account->expire_set);
        $this->assertNotNull($account->expire_date);
        $this->assertTrue($account->expire_date->isFuture());
        $this->assertNotNull($account->first_login);

        Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), '/panel/api/clients/update/')
            && ($request['expiryTime'] ?? 0) > 0);
    }

    public function test_sync_flags_a_client_that_disappeared_from_the_panel(): void
    {
        $server = XuiServer::create([
            'name' => 'DE-2',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
        ]);

        $group = Group::create([
            'name' => 'V2Ray 1GB',
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 1,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 1000,
            'price_reseler' => 500,
            'is_enabled' => 1,
        ]);

        $account = Accounts::create([
            'username' => 'usr_gone',
            'password' => 'pw',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 1073741824,
            'expire_date' => now()->addDays(10),
            'is_enabled' => 1,
            'creator' => 1,
        ]);

        $mapping = XuiClient::create([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'email' => 'arta-gone',
            'sub_id' => 'sub-gone',
            'protocol' => 'vless',
            'sync_state' => 'active',
        ]);

        Http::fake([
            'https://panel.test:2053/panel/api/inbounds/list' => Http::response(['success' => true, 'obj' => []]),
        ]);

        $this->artisan('vpn:xui-sync')->assertSuccessful();

        $this->assertSame('error', $mapping->fresh()->sync_state);
    }
}
