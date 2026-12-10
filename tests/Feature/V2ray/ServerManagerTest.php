<?php

namespace Tests\Feature\V2ray;

use App\Livewire\Admin\V2ray\ServerManager;
use App\Models\User;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ServerManagerTest extends TestCase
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

    public function test_admin_can_create_a_server_with_encrypted_credentials(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ServerManager::class)
            ->call('openForm')
            ->set('name', 'DE-1')
            ->set('base_url', 'panel.test:2053')
            ->set('username', 'root')
            ->set('password', 's3cret')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('isFormOpen', false);

        $this->assertDatabaseHas('xui_servers', ['name' => 'DE-1', 'base_url' => 'https://panel.test:2053']);

        $raw = DB::table('xui_servers')->first();
        $this->assertNotSame('root', $raw->username, 'username must be encrypted at rest');
        $this->assertNotSame('s3cret', $raw->password, 'password must be encrypted at rest');

        $server = XuiServer::first();
        $this->assertSame('root', $server->username);
        $this->assertSame('s3cret', $server->password);
    }

    public function test_manager_can_manage_servers(): void
    {
        $manager = User::create([
            'name' => 'Manager',
            'email' => 'manager@test.local',
            'password' => bcrypt('secret'),
            'role' => 'manager',
            'creator' => 0,
            'is_active' => 1,
        ]);

        Livewire::actingAs($manager)
            ->test(ServerManager::class)
            ->assertOk()
            ->assertSee('سرورهای V2Ray');
    }

    public function test_agent_cannot_manage_servers(): void
    {
        $agent = User::create([
            'name' => 'Agent',
            'email' => 'agent@test.local',
            'password' => bcrypt('secret'),
            'role' => 'agent',
            'creator' => 0,
            'is_active' => 1,
        ]);

        Livewire::actingAs($agent)
            ->test(ServerManager::class)
            ->assertForbidden();
    }

    public function test_test_connection_persists_version_and_capabilities(): void
    {
        Http::fake([
            'https://panel.test:2053/panel/api/server/status' => Http::response(['success' => true, 'obj' => ['panelVersion' => '3.12.0', 'cpu' => 1.5]]),
            'https://panel.test:2053/panel/api/clients/list' => Http::response(['success' => true, 'obj' => []]),
            'https://panel.test:2053/panel/api/clients/lastOnline' => Http::response(['success' => true, 'obj' => []]),
            'https://panel.test:2053/panel/api/setting/apiTokens' => Http::response(['success' => true, 'obj' => []]),
            'https://panel.test:2053/panel/api/setting/defaultSettings' => Http::response(['success' => true, 'obj' => ['subEnable' => true, 'subURI' => 'https://sub.test:2096/sub/']]),
        ]);

        $server = XuiServer::create([
            'name' => 'TOKEN-1',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
        ]);

        Livewire::actingAs($this->admin())
            ->test(ServerManager::class)
            ->call('testConnection', $server->id)
            ->assertHasNoErrors();

        $server->refresh();
        $this->assertSame('3.12.0', $server->version);
        $this->assertNotNull($server->last_ok_at);
        $this->assertTrue((bool) $server->capabilities['clients_api']);
        $this->assertSame('https://sub.test:2096/sub/', $server->capabilities['sub_uri']);
    }
}
