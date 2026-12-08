<?php

namespace Tests\Feature;

use App\Services\Radius\RadiusAdminClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RadiusAdminClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.radius.admin_url' => 'http://radius.test:8081',
            'services.radius.admin_token' => 'test-token',
            'services.radius.timeout' => 3,
        ]);
    }

    public function test_status_uses_bearer_token(): void
    {
        Http::fake([
            'http://radius.test:8081/admin/status' => Http::response(['ok' => true, 'version' => '0.2.11']),
        ]);

        $result = (new RadiusAdminClient)->status();

        $this->assertTrue($result['ok']);
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->url() === 'http://radius.test:8081/admin/status'
            && $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_clear_sessions_posts_the_username(): void
    {
        Http::fake([
            'http://radius.test:8081/admin/sessions/clear' => Http::response([
                'ok' => true, 'db_closed' => 1, 'redis_removed' => 1,
            ]),
        ]);

        $result = (new RadiusAdminClient)->clearSessions('user1');

        $this->assertTrue($result['ok']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'http://radius.test:8081/admin/sessions/clear'
            && $request['username'] === 'user1');
    }

    public function test_missing_token_is_rejected_before_any_request(): void
    {
        config(['services.radius.admin_token' => '']);

        $this->expectException(\RuntimeException::class);
        (new RadiusAdminClient)->status();
    }

    public function test_kill_session_posts_the_nas_and_session(): void
    {
        Http::fake([
            'http://radius.test:8081/admin/sessions/kill' => Http::response([
                'ok' => true,
                'killed' => 1,
                'failed' => 0,
                'results' => [[
                    'username' => 'user1',
                    'nasip' => '192.0.2.1',
                    'sessionid' => 'sess-1',
                    'status' => 'acked',
                ]],
            ]),
        ]);

        $result = (new RadiusAdminClient)->killSession('user1', '192.0.2.1', 'sess-1');

        $this->assertSame(1, $result['killed']);
        $this->assertSame('acked', $result['results'][0]['status']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'http://radius.test:8081/admin/sessions/kill'
            && $request['username'] === 'user1'
            && $request['nasip'] === '192.0.2.1'
            && $request['sessionid'] === 'sess-1');
    }

    public function test_kill_user_sessions_posts_only_the_username(): void
    {
        Http::fake([
            'http://radius.test:8081/admin/sessions/kill' => Http::response([
                'ok' => true,
                'killed' => 2,
                'failed' => 0,
                'results' => [],
            ]),
        ]);

        $result = (new RadiusAdminClient)->killUserSessions('user1');

        $this->assertSame(2, $result['killed']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'http://radius.test:8081/admin/sessions/kill'
            && $request['username'] === 'user1'
            && ($request['nasip'] ?? null) === null);
    }
}
