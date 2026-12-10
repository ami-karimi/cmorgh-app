<?php

namespace Tests\Feature\V2ray;

use App\Livewire\Admin\V2ray\Dashboard;
use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Models\StoreOrder;
use App\Models\User;
use App\Modules\V2ray\Console\Commands\ScanXuiAlerts;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiServerMetric;
use App\Modules\V2ray\Models\XuiUsageSnapshot;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The lead registers the command in V2rayServiceProvider; registering
        // it here keeps this test independent from that wiring step.
        Http::fake();
        $kernel = $this->app->make(Kernel::class);
        $kernel->registerCommand($this->app->make(ScanXuiAlerts::class));
    }

    public function test_dashboard_renders_for_admin_with_real_metrics_and_missing_metrics(): void
    {
        $admin = $this->admin();
        $group = $this->group();

        $server = $this->server([
            'name' => 'NL-1',
            'last_ok_at' => now(),
            'last_synced_at' => now(),
        ]);

        $this->metric($server, [
            'cpu' => 42.5,
            'mem_used' => 8 * 1024 ** 3,
            'mem_total' => 16 * 1024 ** 3,
            'disk_used' => 100 * 1024 ** 3,
            'disk_total' => 200 * 1024 ** 3,
            'uptime' => (3 * 86400) + (2 * 3600),
            'xray_state' => 'running',
        ]);

        $account = $this->account($group, [
            'username' => 'usr_dashboard',
            'usage' => 5 * 1024 ** 3,
            'max_usage' => 20 * 1024 ** 3,
            'expire_date' => now()->addDays(10),
        ]);

        $this->mapping($server, $account, [
            'email' => 'arta-'.$account->id.'-usr_dashboard',
            'sub_id' => 'sub-dashboard',
        ]);

        // A server without a metric row: every unknown metric must render as
        // «ناموجود» instead of a fake zero.
        $this->server(['name' => 'No-Metrics']);

        $order = StoreOrder::create([
            'user_id' => $admin->id,
            'agent_id' => 0,
            'group_id' => $group->id,
            'account_id' => $account->id,
            'price' => 1234000,
            'status' => 'approved',
            'fulfillment_state' => 'completed',
            'paid_at' => now(),
        ]);

        Financial::create([
            'creator' => $admin->id,
            'for' => $admin->id,
            'type' => 'minus',
            'approved' => 1,
            'price' => 1234000,
            'description' => 'V2Ray order payment',
            'store_order_id' => $order->id,
            'entry_kind' => 'order_payment',
        ]);

        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertOk()
            ->assertSee('داشبورد مانیتورینگ V2Ray')
            ->assertSee('NL-1')
            ->assertSee('No-Metrics')
            ->assertSee('ناموجود')
            ->assertSee('1,234,000');
    }

    public function test_alerts_command_creates_resolves_and_never_duplicates(): void
    {
        $server = $this->server([
            'name' => 'Alert-Server',
            'last_ok_at' => now()->subHour(),
            'last_error' => 'Connection timed out',
            'last_error_at' => now()->subMinute(),
        ]);

        $this->metric($server, [
            'cpu' => 95,
            'mem_used' => 95,
            'mem_total' => 100,
            'disk_used' => 96,
            'disk_total' => 100,
            'xray_state' => 'running',
        ]);

        $group = $this->group();

        $nearLimit = $this->account($group, [
            'username' => 'usr_near_limit',
            'usage' => 95,
            'max_usage' => 100,
            'expire_date' => now()->addDays(2),
        ]);

        $this->mapping($server, $nearLimit, [
            'email' => 'arta-'.$nearLimit->id.'-usr_near_limit',
            'sub_id' => 'sub-near-limit',
            'sync_state' => 'active',
        ]);

        $broken = $this->account($group, [
            'username' => 'usr_broken_sync',
            'usage' => 0,
            'max_usage' => 1000,
            'expire_date' => now()->addDays(30),
        ]);

        $this->mapping($server, $broken, [
            'email' => 'arta-'.$broken->id.'-usr_broken_sync',
            'sub_id' => 'sub-broken-sync',
            'sync_state' => 'error',
            'sync_error' => 'client not found on panel',
        ]);

        // 1 GB/day for the previous week, 8 GB today => abnormal usage.
        for ($day = 1; $day <= 7; $day++) {
            XuiUsageSnapshot::create([
                'account_id' => $nearLimit->id,
                'xui_server_id' => $server->id,
                'date' => now()->subDays($day)->toDateString(),
                'up' => 512 * 1024 ** 2,
                'down' => 512 * 1024 ** 2,
            ]);
        }

        XuiUsageSnapshot::create([
            'account_id' => $nearLimit->id,
            'xui_server_id' => $server->id,
            'date' => now()->toDateString(),
            'up' => 4 * 1024 ** 3,
            'down' => 4 * 1024 ** 3,
        ]);

        $this->artisan('vpn:xui-alerts')->assertSuccessful();

        foreach (ScanXuiAlerts::TYPES as $type) {
            $this->assertDatabaseHas('xui_alerts', ['type' => $type, 'resolved_at' => null]);
        }
        $this->assertSame(count(ScanXuiAlerts::TYPES), DB::table('xui_alerts')->count());

        // Running again while every condition persists must not duplicate rows.
        $this->artisan('vpn:xui-alerts')->assertSuccessful();
        $this->assertSame(count(ScanXuiAlerts::TYPES), DB::table('xui_alerts')->count());
        $this->assertSame(1, DB::table('xui_alerts')->where('type', ScanXuiAlerts::TYPE_CPU_HIGH)->count());
        $this->assertSame(1, DB::table('xui_alerts')->where('type', ScanXuiAlerts::TYPE_QUOTA_NEAR)->count());

        // Clear every condition: the next run must resolve all open alerts.
        $server->forceFill([
            'last_ok_at' => now(),
            'last_error' => null,
            'last_error_at' => null,
        ])->save();

        XuiServerMetric::where('xui_server_id', $server->id)->update([
            'cpu' => 10,
            'mem_used' => 10,
            'mem_total' => 100,
            'disk_used' => 10,
            'disk_total' => 100,
        ]);

        $nearLimit->forceFill([
            'usage' => 10,
            'expire_date' => now()->addDays(30),
        ])->save();

        XuiClient::where('account_id', $nearLimit->id)->update([
            'sync_state' => 'active',
            'sync_error' => null,
        ]);

        XuiClient::where('account_id', $broken->id)->update([
            'sync_state' => 'active',
            'sync_error' => null,
        ]);

        XuiUsageSnapshot::where('account_id', $nearLimit->id)
            ->whereDate('date', now()->toDateString())
            ->update(['up' => 512 * 1024 ** 2, 'down' => 512 * 1024 ** 2]);

        $this->artisan('vpn:xui-alerts')->assertSuccessful();

        $this->assertSame(0, DB::table('xui_alerts')->whereNull('resolved_at')->count());
        $this->assertSame(count(ScanXuiAlerts::TYPES), DB::table('xui_alerts')->whereNotNull('resolved_at')->count());

        // A third run neither reopens resolved alerts nor creates new ones.
        $this->artisan('vpn:xui-alerts')->assertSuccessful();
        $this->assertSame(count(ScanXuiAlerts::TYPES), DB::table('xui_alerts')->count());
        $this->assertSame(0, DB::table('xui_alerts')->whereNull('resolved_at')->count());
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin',
            'email' => 'admin-monitoring@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'creator' => 0,
            'is_active' => 1,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function server(array $overrides = []): XuiServer
    {
        return XuiServer::create(array_merge([
            'name' => 'DE-1',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function metric(XuiServer $server, array $overrides = []): XuiServerMetric
    {
        return XuiServerMetric::create(array_merge([
            'xui_server_id' => $server->id,
            'captured_at' => now(),
            'cpu' => 10,
            'mem_used' => 10,
            'mem_total' => 100,
            'disk_used' => 10,
            'disk_total' => 100,
            'uptime' => 3600,
            'xray_state' => 'running',
        ], $overrides));
    }

    private function group(): Group
    {
        return Group::create([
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
    }

    /** @param array<string, mixed> $overrides */
    private function account(Group $group, array $overrides = []): Accounts
    {
        return Accounts::create(array_merge([
            'username' => 'usr_monitoring',
            'password' => 'pw',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 10 * 1024 ** 3,
            'usage' => 0,
            'expire_date' => now()->addDays(30),
            'is_enabled' => 1,
            'creator' => 1,
        ], $overrides));
    }

    /** @param array<string, mixed> $overrides */
    private function mapping(XuiServer $server, Accounts $account, array $overrides = []): XuiClient
    {
        return XuiClient::create(array_merge([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'email' => 'arta-'.$account->id.'-usr_monitoring',
            'client_uuid' => 'uuid-'.$account->id,
            'sub_id' => 'sub-'.$account->id,
            'protocol' => 'vless',
            'sync_state' => 'active',
        ], $overrides));
    }
}
