<?php

namespace TestsFeature;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\MobileToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A blocked account must still receive its own snapshot (username, plan, usage, expiry) with
 * is_enabled=false. Returning only a message produced an empty dashboard on the mobile client.
 */
class MobileDisabledAccountSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private function account(bool $enabled = false): Accounts
    {
        $group = Group::create([
            'name' => 'Disabled test',
            'service_group' => 'l2tp',
            'group_type' => 'volume',
            'group_volume' => 10,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 1000,
            'price_reseler' => 500,
            'is_enabled' => 1,
        ]);

        return Accounts::create([
            'username' => 'disabled_' . Str::random(6),
            'password' => 'secret',
            'group_id' => $group->id,
            'service_group' => 'l2tp',
            'max_usage' => 10 * 1073741824,
            'usage' => 2 * 1073741824,
            'expire_date' => now()->addDays(10),
            'is_enabled' => $enabled ? 1 : 0,
        ]);
    }

    public function test_disabled_login_returns_the_snapshot_and_a_token(): void
    {
        $account = $this->account(false);

        $response = $this->postJson('/api/mobile/sign-in', [
            'username' => $account->username,
            'password' => 'secret',
            'version' => '1.0',
        ]);

        $response->assertOk();
        $this->assertTrue($response->json('status'));
        $this->assertNotEmpty($response->json('result.token'));
        $this->assertFalse($response->json('result.is_enabled'));
        $this->assertFalse($response->json('result.user_can_connect'));
        $this->assertSame($account->username, $response->json('result.username'));
        $this->assertNotEmpty($response->json('result.message'));
    }

    public function test_config_with_a_valid_token_of_a_disabled_account_keeps_the_data(): void
    {
        $account = $this->account(false);

        $token = bin2hex(random_bytes(24));
        MobileToken::create([
            'user_id' => $account->id,
            'token' => $token,
            'expire_time' => time() + 3600,
        ]);

        $response = $this->postJson('/api/mobile/config', [
            'token' => $token,
            'version' => '1.0',
        ]);

        $response->assertOk();
        $this->assertSame($account->username, $response->json('result.username'));
        $this->assertFalse($response->json('result.is_enabled'));
        $this->assertFalse($response->json('result.user_can_connect'));
        $this->assertSame('L2TP_CISCO', $response->json('result.account_type'));
        $this->assertNotEmpty($response->json('result.expire_date'));
        $this->assertNotEmpty($response->json('result.left_bandwidth'));
    }

    public function test_expired_or_missing_token_still_returns_login_flag_only(): void
    {
        $this->postJson('/api/mobile/config', [
            'token' => 'not-a-token',
            'version' => '1.0',
        ])->assertOk()->assertJsonPath('result.login', true);
    }
}
