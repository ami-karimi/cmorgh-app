<?php

namespace Tests\Feature\V2ray;

use App\Models\Accounts;
use App\Models\MobileToken;
use App\Models\Group;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileV2raySubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function account(array $attributes = []): Accounts
    {
        $group = Group::create([
            'name' => 'V2Ray mobile',
            'service_group' => 'v2ray',
            'group_type' => 'volume',
            'group_volume' => 10,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 1000,
            'price_reseler' => 500,
            'is_enabled' => 1,
        ]);

        return Accounts::create(array_merge([
            'username' => 'v2_' . Str::random(6),
            'password' => 'secret',
            'group_id' => $group->id,
            'service_group' => 'v2ray',
            'max_usage' => 10 * 1073741824,
            'usage' => 1024,
            'expire_date' => now()->addDays(20),
            'is_enabled' => 1,
        ], $attributes));
    }

    private function mapping(Accounts $account): XuiClient
    {
        $server = XuiServer::create([
            'name' => 'DE-1',
            'base_url' => 'https://panel.test:2053',
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
        ]);

        return XuiClient::create([
            'account_id' => $account->id,
            'xui_server_id' => $server->id,
            'email' => 'arta-' . $account->id . '-x',
            'client_uuid' => 'uuid',
            'sub_id' => 'sub',
            'protocol' => 'vless',
            'sync_state' => 'active',
        ]);
    }

    private function token(Accounts $account): string
    {
        $token = bin2hex(random_bytes(24));
        MobileToken::create([
            'user_id' => $account->id,
            'token' => $token,
            'expire_time' => time() + 3600,
        ]);

        return $token;
    }

    public function test_owner_receives_a_subscription_url(): void
    {
        $account = $this->account();
        $this->mapping($account);

        $response = $this->postJson('/api/mobile/v2ray-subscription', ['token' => $this->token($account)]);

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('/v2ray/sub/', (string) $response->json('result.subscription_url'));
        $this->assertStringContainsString('/v2ray/status/', (string) $response->json('result.status_url'));
        $this->assertSame('VLESS', $response->json('result.protocol'));
        $this->assertSame('DE-1', $response->json('result.server'));
    }

    public function test_expired_account_is_rejected(): void
    {
        $account = $this->account(['expire_date' => now()->subDay()]);
        $this->mapping($account);

        $this->postJson('/api/mobile/v2ray-subscription', ['token' => $this->token($account)])->assertForbidden();
    }

    public function test_non_v2ray_account_is_rejected(): void
    {
        $account = $this->account(['service_group' => 'wireguard']);

        $this->postJson('/api/mobile/v2ray-subscription', ['token' => $this->token($account)])->assertForbidden();
    }

    public function test_missing_mapping_is_reported_without_panel_details(): void
    {
        $account = $this->account();

        $response = $this->postJson('/api/mobile/v2ray-subscription', ['token' => $this->token($account)]);

        $response->assertStatus(409);
        $this->assertStringNotContainsString('panel.test', (string) $response->getContent());
    }

    public function test_invalid_token_is_unauthorized(): void
    {
        $this->postJson('/api/mobile/v2ray-subscription', ['token' => 'nope'])->assertUnauthorized();
    }

    public function test_revoked_subscription_is_not_reissued_by_the_mobile_api(): void
    {
        $account = $this->account();
        $this->mapping($account);

        $subscription = \App\Modules\V2ray\Models\XuiSubscription::issue($account, null);
        $subscription->revoke();

        $this->postJson('/api/mobile/v2ray-subscription', ['token' => $this->token($account)])
            ->assertForbidden();

        $this->assertFalse($subscription->fresh()->enabled);
        $this->assertNotNull($subscription->fresh()->revoked_at);
    }

    public function test_remotely_disabled_client_is_rejected(): void
    {
        $account = $this->account();
        $mapping = $this->mapping($account);
        $mapping->forceFill(['remote_enable' => false])->save();

        $this->postJson('/api/mobile/v2ray-subscription', ['token' => $this->token($account)])
            ->assertForbidden();
    }
}
