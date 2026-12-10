<?php

namespace Tests\Feature\V2ray;

use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class XuiPanelClientTest extends TestCase
{
    use RefreshDatabase;

    private function server(array $overrides = []): XuiServer
    {
        return XuiServer::create(array_merge([
            'name' => 'test-panel',
            'base_url' => 'https://panel.test:2053',
            'panel_path' => '',
            'auth_mode' => 'session',
            'username' => 'admin',
            'password' => 'secret',
            'verify_tls' => true,
            'timeout' => 8,
            'is_enabled' => true,
            'is_saleable' => true,
        ], $overrides));
    }

    public function test_session_mode_logs_in_and_refreshes_the_csrf_token(): void
    {
        Http::fake([
            'https://panel.test:2053/csrf-token' => Http::sequence()
                ->push(['success' => true, 'obj' => 'token-1'], 200, ['Set-Cookie' => '3x-ui=sess-1; Path=/; HttpOnly'])
                ->push(['success' => true, 'obj' => 'token-2'], 200, ['Set-Cookie' => '3x-ui=sess-2; Path=/; HttpOnly']),
            'https://panel.test:2053/login' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null], 200, ['Set-Cookie' => '3x-ui=sess-2b; Path=/; HttpOnly']),
            'https://panel.test:2053/panel/api/clients/add' => Http::response(['success' => true, 'msg' => 'created', 'obj' => null]),
        ]);

        $result = (new XuiPanelClient($this->server()))->createClient([3], [
            'email' => 'arta-1-user@x',
            'subId' => 'sub-1',
            'totalGB' => 1073741824,
            'expiryTime' => 0,
            'enable' => true,
        ]);

        $this->assertTrue($result->ok, $result->message);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/login')
            && $request->hasHeader('X-CSRF-Token', 'token-1')
            && $request->hasHeader('Cookie', '3x-ui=sess-1'));

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/panel/api/clients/add')
            && $request['client']['email'] === 'arta-1-user@x'
            && $request['inboundIds'] === [3]
            && $request->hasHeader('X-CSRF-Token', 'token-2')
            && $request->hasHeader('Cookie', '3x-ui=sess-2'));

        $this->assertDatabaseHas('xui_operations', ['type' => 'client.create', 'status' => 'ok']);
    }

    public function test_token_mode_uses_bearer_without_csrf(): void
    {
        Http::fake([
            'https://panel.test:2053/panel/api/inbounds/list' => Http::response([
                'success' => true,
                'obj' => [[
                    'id' => 7,
                    'remark' => 'DE-1',
                    'protocol' => 'vless',
                    'port' => 443,
                    'settings' => '{"clients":[]}',
                    'streamSettings' => '{"network":"ws"}',
                ]],
            ]),
        ]);

        $result = (new XuiPanelClient($this->server(['auth_mode' => 'token', 'api_token' => 'tok-123'])))->inbounds();

        $this->assertTrue($result->ok);
        $this->assertSame([], $result->data[0]['settings']['clients']);
        $this->assertSame('ws', $result->data[0]['streamSettings']['network']);

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer tok-123')
            && ! $request->hasHeader('X-CSRF-Token'));
    }

    public function test_panel_business_error_is_translated_and_logged(): void
    {
        Http::fake([
            'https://panel.test:2053/panel/api/clients/del/*' => Http::response(['success' => false, 'msg' => 'email already in use', 'obj' => null]),
        ]);

        $result = (new XuiPanelClient($this->server(['auth_mode' => 'token', 'api_token' => 'tok'])))->deleteClient('arta-9-x@y');

        $this->assertFalse($result->ok);
        $this->assertSame(200, $result->http);
        $this->assertStringContainsString('قبلاً', $result->message);
        $this->assertSame(1, DB::table('xui_operations')->where('status', 'failed')->count());
    }

    public function test_connection_failure_returns_a_friendly_message(): void
    {
        Http::fake([
            'https://panel.test:2053/panel/api/server/status' => Http::response('', 500),
        ]);

        $result = (new XuiPanelClient($this->server(['auth_mode' => 'token', 'api_token' => 'tok'])))->status();

        $this->assertFalse($result->ok);
        $this->assertSame(500, $result->http);
    }
}
