<?php

namespace Tests\Feature\V2ray;

use App\Models\Accounts;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CleanupOrphanClientsTest extends TestCase
{
    use RefreshDatabase;

    private function server(): XuiServer
    {
        return XuiServer::create([
            'name' => 'DE-1',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
            'capabilities' => ['clients_api' => true],
        ]);
    }

    public function test_it_deletes_only_unmapped_arta_clients(): void
    {
        $server = $this->server();

        $mapped = Accounts::create(['username' => 'mapped', 'password' => 'pw', 'service_group' => 'v2ray', 'is_enabled' => 1]);
        XuiClient::create([
            'account_id' => $mapped->id,
            'xui_server_id' => $server->id,
            'email' => 'arta-' . $mapped->id . '-mapped',
            'sub_id' => 'sub-m',
            'protocol' => 'vless',
            'sync_state' => 'active',
        ]);

        // An old orphan and a completely foreign client.
        $orphanAccount = Accounts::create(['username' => 'orphan', 'password' => 'pw', 'service_group' => 'v2ray', 'is_enabled' => 1]);
        $orphanAccount->forceFill(['updated_at' => now()->subDay()])->saveQuietly();

        Http::fake([
            'https://panel.test:2053/panel/api/clients/list' => Http::response(['success' => true, 'obj' => [
                ['email' => 'arta-' . $mapped->id . '-mapped'],
                ['email' => 'arta-' . $orphanAccount->id . '-orphan'],
                ['email' => 'someone-else'],
            ]]),
            'https://panel.test:2053/panel/api/clients/del/*' => Http::response(['success' => true, 'obj' => null]),
        ]);

        $this->artisan('vpn:xui-cleanup')->assertSuccessful();

        Http::assertSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), '/panel/api/clients/del/')
            && str_contains($request->url(), 'arta-' . $orphanAccount->id . '-orphan'));

        Http::assertNotSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), '/panel/api/clients/del/')
            && str_contains($request->url(), 'arta-' . $mapped->id . '-mapped'));
    }

    public function test_dry_run_does_not_delete(): void
    {
        $server = $this->server();
        $account = Accounts::create(['username' => 'o2', 'password' => 'pw', 'service_group' => 'v2ray', 'is_enabled' => 1]);
        $account->forceFill(['updated_at' => now()->subDay()])->saveQuietly();

        Http::fake([
            'https://panel.test:2053/panel/api/clients/list' => Http::response(['success' => true, 'obj' => [
                ['email' => 'arta-' . $account->id . '-o2'],
            ]]),
        ]);

        $this->artisan('vpn:xui-cleanup', ['--dry-run' => true])->assertSuccessful();

        Http::assertNotSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), '/panel/api/clients/del/'));
    }

    public function test_recently_touched_identity_is_skipped_without_force(): void
    {
        $server = $this->server();
        $account = Accounts::create(['username' => 'fresh', 'password' => 'pw', 'service_group' => 'v2ray', 'is_enabled' => 1]);

        Http::fake([
            'https://panel.test:2053/panel/api/clients/list' => Http::response(['success' => true, 'obj' => [
                ['email' => 'arta-' . $account->id . '-fresh'],
            ]]),
        ]);

        $this->artisan('vpn:xui-cleanup')->assertSuccessful();

        Http::assertNotSent(fn (\Illuminate\Http\Client\Request $request) => str_contains($request->url(), '/panel/api/clients/del/'));
    }
}
