<?php

namespace Tests\Feature;

use App\Contracts\WireGuardInfoProvider;
use App\Models\Accounts;
use App\Models\MobileToken;
use App\Models\Nas;
use App\Models\WireGuardUsers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileWireGuardConfigTest extends TestCase
{
    use RefreshDatabase;

    private function account(array $attributes = []): Accounts
    {
        return Accounts::create(array_merge([
            'username' => 'wg_' . Str::random(8),
            'password' => 'secret',
            'is_enabled' => 1,
            'service_group' => 'wireguard',
        ], $attributes));
    }

    private function server(): Nas
    {
        return Nas::create([
            'name' => 'wg-node-' . Str::random(4),
            'ipaddress' => '203.0.113.10',
            'l2tp_address' => '203.0.113.10',
            'server_type' => ['wireguard'],
            'in_app' => 1,
            'is_enabled' => 1,
        ]);
    }

    private function peer(Accounts $account, Nas $server, array $attributes = []): WireGuardUsers
    {
        return WireGuardUsers::create(array_merge([
            'user_id' => $account->id,
            'server_id' => $server->id,
            'profile_name' => 'peer' . Str::random(6),
            'public_key' => base64_encode(random_bytes(32)),
            'client_private_key' => base64_encode(random_bytes(32)),
            'user_ip' => '12.11.10.5',
            'is_enabled' => 1,
        ], $attributes));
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

    private function fakeInterface(string $publicKey = null, int $port = 51820): void
    {
        $this->app->instance(WireGuardInfoProvider::class, new class($publicKey, $port) implements WireGuardInfoProvider {
            public function __construct(private ?string $key, private int $port) {}

            public function interfaceInfoFor(int $serverId): array
            {
                return [
                    'public_key' => $this->key ?? base64_encode(str_repeat('srv', 12)),
                    'listen_port' => $this->port,
                ];
            }
        });
    }

    public function test_owner_receives_their_own_configuration(): void
    {
        $account = $this->account();
        $peer = $this->peer($account, $this->server());
        $this->fakeInterface();

        $response = $this->postJson(route('wireguard_config'), ['token' => $this->token($account)]);

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('result.account_type', 'WIREGUARD')
            ->assertHeader('Cache-Control');

        $config = $response->json('result.config');

        $this->assertStringContainsString('[Interface]', $config);
        $this->assertStringContainsString('PrivateKey = ' . $peer->client_private_key, $config);
        $this->assertStringContainsString('Address = 12.11.10.5/32', $config);
        $this->assertStringContainsString('Endpoint = 203.0.113.10:51820', $config);
        $this->assertStringContainsString('[Peer]', $config);
    }

    public function test_private_key_is_not_shared_between_accounts(): void
    {
        $owner = $this->account();
        $ownerPeer = $this->peer($owner, $this->server());
        $other = $this->account();
        $otherPeer = $this->peer($other, $this->server());

        $this->fakeInterface();

        $config = $this->postJson(route('wireguard_config'), ['token' => $this->token($owner)])
            ->assertOk()
            ->json('result.config');

        $this->assertStringContainsString($ownerPeer->client_private_key, $config);
        $this->assertStringNotContainsString($otherPeer->client_private_key, $config);
    }

    public function test_l2tp_account_cannot_fetch_wireguard_config(): void
    {
        $account = $this->account(['service_group' => 'l2tp_cisco']);
        $this->peer($account, $this->server());
        $this->fakeInterface();

        $this->postJson(route('wireguard_config'), ['token' => $this->token($account)])
            ->assertForbidden()
            ->assertJsonPath('status', false);
    }

    public function test_disabled_account_is_rejected(): void
    {
        $account = $this->account(['is_enabled' => 0]);
        $this->peer($account, $this->server());
        $this->fakeInterface();

        $this->postJson(route('wireguard_config'), ['token' => $this->token($account)])
            ->assertForbidden();
    }

    public function test_expired_account_is_rejected(): void
    {
        $account = $this->account(['expire_date' => now()->subDay()]);
        $this->peer($account, $this->server());
        $this->fakeInterface();

        $this->postJson(route('wireguard_config'), ['token' => $this->token($account)])
            ->assertForbidden();
    }

    public function test_account_without_peer_gets_a_clear_conflict(): void
    {
        $account = $this->account();
        $this->fakeInterface();

        $this->postJson(route('wireguard_config'), ['token' => $this->token($account)])
            ->assertStatus(409)
            ->assertJsonPath('status', false);
    }

    public function test_invalid_token_is_rejected(): void
    {
        $this->postJson(route('wireguard_config'), ['token' => str_repeat('a', 48)])
            ->assertStatus(401);
    }

    public function test_unreachable_server_returns_service_unavailable(): void
    {
        $account = $this->account();
        $this->peer($account, $this->server());

        $this->app->instance(WireGuardInfoProvider::class, new class implements WireGuardInfoProvider {
            public function interfaceInfoFor(int $serverId): array
            {
                throw new \RuntimeException('router unreachable');
            }
        });

        $this->postJson(route('wireguard_config'), ['token' => $this->token($account)])
            ->assertStatus(503);
    }

    public function test_sign_in_reports_account_type_and_protocols(): void
    {
        $account = $this->account();
        $this->peer($account, $this->server());
        $this->fakeInterface();

        $response = $this->postJson(route('sign_in'), [
            'username' => $account->username,
            'password' => $account->password,
            'version' => '1.0',
        ]);

        $response->assertOk()
            ->assertJsonPath('result.account_type', 'WIREGUARD')
            ->assertJsonPath('result.supported_protocols', ['WIREGUARD']);
    }
}
