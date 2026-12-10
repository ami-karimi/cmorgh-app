<?php

namespace Tests\Feature\V2ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscriptionEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const GB = 1073741824;

    private function fixture(array $accountOverrides = [], array $caps = []): array
    {
        $server = XuiServer::create([
            'name' => 'DE-1',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
            'capabilities' => array_merge([
                'clients_api' => true,
                'sub_enabled' => true,
                'sub_uri' => 'https://sub.test:2096/sub/',
            ], $caps),
        ]);

        $inbound = XuiInbound::create([
            'xui_server_id' => $server->id,
            'remote_id' => 3,
            'remark' => 'VLESS',
            'protocol' => 'vless',
            'port' => 443,
            'enable' => true,
            'is_saleable' => true,
        ]);

        $group = Group::create([
            'name' => 'V2Ray 100GB',
            'service_group' => 'v2ray',
            'group_type' => 'both',
            'group_volume' => 100,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 1000,
            'price_reseler' => 500,
            'is_enabled' => 1,
        ]);

        $account = Accounts::create(array_merge([
            'username' => 'usr_sub',
            'password' => 'pw',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 100 * self::GB,
            'upload_usage' => 0,
            'download_usage' => 0,
            'usage' => 0,
            'expire_date' => now()->addDays(20),
            'expire_set' => 1,
            'is_enabled' => 1,
            'creator' => 1,
        ], $accountOverrides));

        $mapping = XuiClient::create([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'xui_inbound_id' => $inbound->id,
            'email' => 'arta-' . $account->id . '-usr_sub',
            'client_uuid' => '11111111-1111-1111-1111-111111111111',
            'sub_id' => 'SUBID-1',
            'protocol' => 'vless',
            'sync_state' => 'active',
            'remote_enable' => true,
        ]);

        $subscription = XuiSubscription::issue($account);

        return [$account, $mapping, $subscription, $server];
    }

    private function fakeTraffic(int $up, int $down, int $expiryMs = 0, int $total = 0): void
    {
        Http::fake(function ($request) use ($up, $down, $expiryMs, $total) {
            if (str_contains($request->url(), '/panel/api/clients/traffic/')) {
                return Http::response(['success' => true, 'obj' => [
                    'up' => $up, 'down' => $down, 'total' => $total,
                    'expiryTime' => $expiryMs, 'enable' => true,
                ]]);
            }
            if (str_contains($request->url(), 'sub.test:2096')) {
                return Http::response('dmxlc3M6Ly90ZXN0', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
            }
            if (str_contains($request->url(), '/panel/api/clients/links/')) {
                return Http::response(['success' => true, 'obj' => ['vless://one', 'vless://two']]);
            }

            return Http::response(['success' => false, 'msg' => 'unexpected'], 200);
        });
    }

    public function test_header_reports_real_usage_total_and_expiry(): void
    {
        [$account, $mapping, $subscription] = $this->fixture([
            'upload_usage' => 30 * self::GB,
            'download_usage' => 5 * self::GB,
            'usage' => 35 * self::GB,
        ]);

        $this->fakeTraffic(30 * self::GB, 5 * self::GB, (int) ($account->expire_date->getTimestamp() * 1000), 100 * self::GB);

        $response = $this->get('/v2ray/sub/' . $subscription->token);

        $response->assertOk();
        $this->assertStringContainsString(
            'upload=' . (30 * self::GB) . '; download=' . (5 * self::GB) . '; total=' . (100 * self::GB) . '; expire=' . $account->expire_date->getTimestamp(),
            (string) $response->headers->get('Subscription-Userinfo')
        );
        $this->assertSame('text/plain; charset=utf-8', $response->headers->get('Content-Type'));
        $this->assertSame('12', $response->headers->get('Profile-Update-Interval'));
        $this->assertSame('dmxlc3M6Ly90ZXN0', $response->getContent());
    }

    public function test_unlimited_and_no_expiry_use_zero(): void
    {
        [$account, , $subscription] = $this->fixture([
            'max_usage' => 0,
            'expire_date' => null,
            'expire_set' => 1,
        ]);

        $this->fakeTraffic(1024, 2048);

        $response = $this->get('/v2ray/sub/' . $subscription->token);

        $response->assertOk();
        $this->assertStringContainsString(
            'upload=1024; download=2048; total=0; expire=0',
            (string) $response->headers->get('Subscription-Userinfo')
        );
    }

    public function test_expired_subscription_keeps_accurate_headers_but_no_configs(): void
    {
        [$account, , $subscription] = $this->fixture([
            'expire_date' => now()->subDay(),
            'upload_usage' => 1 * self::GB,
            'download_usage' => 2 * self::GB,
        ]);

        Http::fake([
            'https://panel.test:2053/panel/api/clients/traffic/*' => Http::response(['success' => true, 'obj' => [
                'up' => self::GB, 'down' => 2 * self::GB, 'enable' => true,
            ]]),
        ]);

        $response = $this->get('/v2ray/sub/' . $subscription->token);

        $response->assertOk();
        $this->assertSame('', $response->getContent());
        $this->assertStringContainsString('expire=' . $account->expire_date->getTimestamp(), (string) $response->headers->get('Subscription-Userinfo'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'sub.test:2096'));
    }

    public function test_exhausted_subscription_delivers_no_configs(): void
    {
        [, , $subscription] = $this->fixture([
            'max_usage' => 2 * self::GB,
            'upload_usage' => 1 * self::GB,
            'download_usage' => 1 * self::GB,
        ]);

        Http::fake([
            'https://panel.test:2053/panel/api/clients/traffic/*' => Http::response(['success' => true, 'obj' => [
                'up' => self::GB, 'down' => self::GB, 'enable' => true,
            ]]),
        ]);

        $response = $this->get('/v2ray/sub/' . $subscription->token);

        $response->assertOk();
        $this->assertSame('', $response->getContent());
        $this->assertStringContainsString('upload=' . self::GB . '; download=' . self::GB . '; total=' . (2 * self::GB), (string) $response->headers->get('Subscription-Userinfo'));
    }

    public function test_disabled_subscription_delivers_no_configs(): void
    {
        [, , $subscription] = $this->fixture(['is_enabled' => 0]);

        Http::fake();

        $response = $this->get('/v2ray/sub/' . $subscription->token);

        $response->assertOk();
        $this->assertSame('', $response->getContent());
    }

    public function test_revoked_and_unknown_tokens_are_not_served(): void
    {
        [, , $subscription] = $this->fixture();
        $subscription->revoke();

        $this->get('/v2ray/sub/' . $subscription->token)->assertNotFound();
        $this->get('/v2ray/sub/' . str_repeat('x', 48))->assertNotFound();
    }

    public function test_only_the_owning_server_is_contacted(): void
    {
        [$account, $mapping, $subscription] = $this->fixture();

        $otherServer = XuiServer::create([
            'name' => 'OTHER',
            'base_url' => 'https://other.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok2',
            'is_enabled' => true,
            'is_saleable' => true,
            'capabilities' => ['clients_api' => true, 'sub_enabled' => true, 'sub_uri' => 'https://other-sub.test/sub/'],
        ]);

        $this->fakeTraffic(100, 200);

        $this->get('/v2ray/sub/' . $subscription->token)->assertOk();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'other.test'));
    }

    public function test_usage_refresh_is_throttled_by_a_short_cache(): void
    {
        [, , $subscription] = $this->fixture();
        $this->fakeTraffic(500, 700);

        $this->get('/v2ray/sub/' . $subscription->token)->assertOk();
        $this->get('/v2ray/sub/' . $subscription->token)->assertOk();

        $trafficCalls = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/panel/api/clients/traffic/'))
            ->count();

        $this->assertSame(1, $trafficCalls, 'the panel should be polled at most once per TTL');
    }

    public function test_falls_back_to_share_links_when_panel_subscription_is_disabled(): void
    {
        [, , $subscription] = $this->fixture([], ['sub_enabled' => false, 'sub_uri' => null]);

        Http::fake([
            'https://panel.test:2053/panel/api/clients/traffic/*' => Http::response(['success' => true, 'obj' => ['up' => 10, 'down' => 20, 'enable' => true]]),
            'https://panel.test:2053/panel/api/clients/links/*' => Http::response(['success' => true, 'obj' => ['vless://one', 'vless://two']]),
        ]);

        $response = $this->get('/v2ray/sub/' . $subscription->token);

        $response->assertOk();
        $this->assertSame("vless://one\nvless://two", base64_decode($response->getContent()));
    }

    public function test_access_is_counted(): void
    {
        [, , $subscription] = $this->fixture();
        $this->fakeTraffic(1, 2);

        $this->get('/v2ray/sub/' . $subscription->token)->assertOk();

        $subscription->refresh();
        $this->assertSame(1, (int) $subscription->access_count);
        $this->assertNotNull($subscription->last_access_at);
    }

    public function test_carried_usage_from_a_previous_panel_is_added_once(): void
    {
        [, $mapping, $subscription] = $this->fixture();

        $mapping->forceFill([
            'carried_up' => 100,
            'carried_down' => 200,
            'last_up' => 0,
            'last_down' => 0,
        ])->save();

        $this->fakeTraffic(10, 20);

        $response = $this->get('/v2ray/sub/' . $subscription->token);

        $response->assertOk();
        $this->assertStringContainsString(
            'upload=110; download=220;',
            (string) $response->headers->get('Subscription-Userinfo')
        );

        // The account mirrors the aggregated (not the raw) counters.
        $account = Accounts::find($mapping->account_id);
        $this->assertSame(110, (int) $account->upload_usage);
        $this->assertSame(220, (int) $account->download_usage);
    }

    public function test_status_page_shows_usage_without_exposing_secrets(): void
    {
        [$account, $mapping, $subscription] = $this->fixture([
            'upload_usage' => 30 * self::GB,
            'download_usage' => 0,
        ]);

        $this->fakeTraffic(30 * self::GB, 0);

        $response = $this->get('/v2ray/status/' . $subscription->token);

        $response->assertOk();
        $response->assertSee('V2Ray 100GB');
        $response->assertSee('حجم اشتراک');
        $response->assertSee('30 GB');
        $response->assertDontSee('11111111-1111-1111-1111-111111111111');
        $response->assertDontSee('vless://');
    }
}
