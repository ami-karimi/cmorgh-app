<?php

namespace Tests\Feature\V2ray;

use App\Livewire\Admin\V2ray\InboundManager;
use App\Livewire\Admin\V2ray\PlanManager;
use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Models\XuiGroupInbound;
use App\Modules\V2ray\Models\XuiGroupSetting;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AdminV2rayUiTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'creator' => 0,
            'is_active' => 1,
        ]);
    }

    private function server(): XuiServer
    {
        return XuiServer::create([
            'name' => 'NL-1',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
        ]);
    }

    private function inbound(XuiServer $server): XuiInbound
    {
        return XuiInbound::create([
            'xui_server_id' => $server->id,
            'remote_id' => 5,
            'remark' => 'NL-VLESS-443',
            'protocol' => 'vless',
            'port' => 443,
            'network' => 'tcp',
            'security' => 'reality',
            'settings' => ['clients' => []],
            'enable' => true,
            'is_saleable' => true,
        ]);
    }

    public function test_inbound_page_lists_and_toggles_saleability(): void
    {
        $server = $this->server();
        $inbound = $this->inbound($server);

        Livewire::actingAs($this->admin())
            ->test(InboundManager::class, ['server' => $server])
            ->assertOk()
            ->assertSee('NL-VLESS-443')
            ->call('toggleSaleable', $inbound->id)
            ->assertHasNoErrors();

        $this->assertFalse($inbound->fresh()->is_saleable);
    }

    public function test_inbound_sync_button_imports_panel_inbounds(): void
    {
        $server = $this->server();

        Http::fake([
            'https://panel.test:2053/panel/api/inbounds/list' => Http::response(['success' => true, 'obj' => [[
                'id' => 8,
                'remark' => 'SYNCED',
                'protocol' => 'vmess',
                'port' => 8443,
                'enable' => true,
                'settings' => ['clients' => []],
                'streamSettings' => ['network' => 'ws', 'security' => 'tls'],
            ]]]),
        ]);

        Livewire::actingAs($this->admin())
            ->test(InboundManager::class, ['server' => $server])
            ->call('sync')
            ->assertOk();

        $this->assertDatabaseHas('xui_inbounds', ['xui_server_id' => $server->id, 'remote_id' => 8, 'protocol' => 'vmess']);
    }

    public function test_admin_layout_loads_the_qr_library_and_initializer(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin/v2ray/servers')
            ->assertOk()
            ->assertSee('qrcode.min.js')
            ->assertSee('__xuiQrBooted');
    }

    public function test_reseller_sees_only_their_own_v2ray_services(): void
    {
        $agent = \App\Models\User::create([
            'name' => 'Agent', 'email' => 'agent@test.local', 'password' => bcrypt('secret'),
            'role' => 'agent', 'creator' => 0, 'is_active' => 1,
        ]);
        $customer = \App\Models\User::create([
            'name' => 'Customer', 'email' => 'customer@test.local', 'password' => bcrypt('secret'),
            'role' => 'customer', 'creator' => $agent->id, 'is_active' => 1,
        ]);
        $other = \App\Models\User::create([
            'name' => 'Other', 'email' => 'other@test.local', 'password' => bcrypt('secret'),
            'role' => 'customer', 'creator' => 0, 'is_active' => 1,
        ]);

        \App\Models\Accounts::create(['username' => 'mine_v2', 'password' => 'pw', 'service_group' => 'v2ray', 'creator' => $customer->id, 'is_enabled' => 1, 'max_usage' => 1073741824]);
        \App\Models\Accounts::create(['username' => 'other_v2', 'password' => 'pw', 'service_group' => 'v2ray', 'creator' => $other->id, 'is_enabled' => 1, 'max_usage' => 1073741824]);

        Livewire::actingAs($agent)
            ->test(\App\Livewire\Agent\V2ray\ServiceList::class)
            ->assertOk()
            ->assertSee('mine_v2')
            ->assertDontSee('other_v2');
    }

    public function test_reports_page_renders_every_tab(): void
    {
        $component = Livewire::actingAs($this->admin())->test(\App\Livewire\Admin\V2ray\ReportCenter::class);
        $component->assertOk()->assertSee('فروش');

        foreach (['usage', 'errors', 'sync'] as $tab) {
            $component->call('setTab', $tab)->assertOk();
        }
    }

    public function test_v2ray_accounts_page_lists_services_with_sync_state(): void
    {
        $server = $this->server();
        $account = \App\Models\Accounts::create([
            'username' => 'svc_user_1',
            'password' => 'pw',
            'service_group' => 'v2ray',
            'max_usage' => 5 * 1073741824,
            'usage' => 1073741824,
            'expire_date' => now()->addDays(10),
            'is_enabled' => 1,
            'creator' => 1,
        ]);
        \App\Modules\V2ray\Models\XuiClient::create([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'email' => 'arta-' . $account->id . '-svc',
            'sub_id' => 'sub-x',
            'protocol' => 'vless',
            'sync_state' => 'active',
        ]);

        Livewire::actingAs($this->admin())
            ->test(\App\Livewire\Admin\V2ray\AccountManager::class)
            ->assertOk()
            ->assertSee('svc_user_1')
            ->assertSee('NL-1');
    }

    public function test_subscription_manager_rotates_and_revokes_links(): void
    {
        $account = \App\Models\Accounts::create([
            'username' => 'sub_' . \Illuminate\Support\Str::random(5),
            'password' => 'pw',
            'service_group' => 'v2ray',
            'max_usage' => 1073741824,
            'is_enabled' => 1,
            'creator' => 1,
        ]);
        $subscription = \App\Modules\V2ray\Models\XuiSubscription::issue($account);
        $oldToken = $subscription->token;

        Livewire::actingAs($this->admin())
            ->test(\App\Livewire\Admin\V2ray\SubscriptionManager::class)
            ->assertOk()
            ->assertSee($account->username)
            ->call('rotate', $subscription->id)
            ->call('revoke', $subscription->id);

        $subscription->refresh();
        $this->assertNotSame($oldToken, $subscription->token);
        $this->assertFalse((bool) $subscription->enabled);
    }

    public function test_admin_maps_plan_to_inbounds_and_technical_settings(): void
    {
        $server = $this->server();
        $inbound = $this->inbound($server);

        $group = Group::create([
            'name' => 'V2Ray 20GB',
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 20,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 200000,
            'price_reseler' => 150000,
            'is_enabled' => 1,
        ]);

        Livewire::actingAs($this->admin())
            ->test(PlanManager::class)
            ->assertOk()
            ->call('edit', $group->id)
            ->set('protocol', 'trojan')
            ->set('limit_ip', 2)
            ->set('strategy', 'least_loaded')
            ->set('selectedInbounds', [$inbound->id])
            ->call('save')
            ->assertHasNoErrors();

        $settings = XuiGroupSetting::where('group_id', $group->id)->firstOrFail();
        $this->assertSame('trojan', $settings->protocol);
        $this->assertSame(2, $settings->limit_ip);
        $this->assertSame('least_loaded', $settings->strategy);
        $this->assertTrue(XuiGroupInbound::where('group_id', $group->id)->where('xui_inbound_id', $inbound->id)->exists());
    }
}
