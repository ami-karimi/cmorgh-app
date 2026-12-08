<?php

namespace Tests\Feature;

use App\Models\Nas;
use App\Models\WireGuardUsers;
use App\Services\MikrotikApiService;
use App\Services\WireguardService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WireguardServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('ipaddress')->nullable();
            $t->string('l2tp_address')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->text('server_type')->default('wireguard');
            $t->string('mikrotik_domain')->nullable();
            $t->integer('mikrotik_port')->default(443);
            $t->string('mikrotik_username')->nullable();
            $t->string('mikrotik_password')->nullable();
            $t->timestamps();
        });

        Schema::create('wireguard_users', function (Blueprint $t) {
            $t->id();
            $t->string('profile_name')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->integer('server_id');
            $t->string('public_key')->nullable();
            $t->text('client_private_key')->nullable();
            $t->string('user_ip')->nullable();
            $t->string('config_limit')->default('10M/10M');
            $t->bigInteger('rx')->default(0);
            $t->bigInteger('tx')->default(0);
            $t->boolean('is_enabled')->default(true);
            $t->timestamps();
        });
    }

    private function server(): Nas
    {
        return Nas::create([
            'name' => 'WG Test',
            'ipaddress' => '10.0.0.1',
            'l2tp_address' => '1.2.3.4',
            'is_enabled' => 1,
            'server_type' => 'wireguard',
            'mikrotik_domain' => 'router.test',
            'mikrotik_port' => 443,
            'mikrotik_username' => 'admin',
            'mikrotik_password' => 'secret',
        ]);
    }

    private function fakeRouter(): void
    {
        Http::fake(function ($request) {
            $url = $request->url();
            $method = strtoupper($request->method());

            if (str_contains($url, '/system/package')) {
                return Http::response([['version' => '7.15']], 200);
            }

            if (str_contains($url, '/interface/wireguard/peers/') && $method === 'PATCH') {
                return Http::response(['.id' => '*1'], 200);
            }

            if (str_contains($url, '/interface/wireguard/peers/') && $method === 'DELETE') {
                return Http::response('', 204);
            }

            if (str_contains($url, '/interface/wireguard/peers') && $method === 'GET') {
                return Http::response([[
                    '.id' => '*1',
                    'public-key' => 'client-public-key',
                    'allowed-address' => '12.11.10.2/32',
                ]], 200);
            }

            if (str_contains($url, '/interface/wireguard/peers') && in_array($method, ['POST', 'PUT'], true)) {
                return Http::response(['.id' => '*1'], 201);
            }

            if (str_contains($url, '/interface/wireguard') && $method === 'GET') {
                return Http::response([[
                    'public-key' => 'server-public-key',
                    'listen-port' => '51820',
                ]], 200);
            }

            if (str_contains($url, '/queue/simple/') && $method === 'DELETE') {
                return Http::response('', 204);
            }

            if (str_contains($url, '/queue/simple') && $method === 'GET') {
                return Http::response([['.id' => '*2']], 200);
            }

            if (str_contains($url, '/queue/simple') && in_array($method, ['POST', 'PUT'], true)) {
                return Http::response(['.id' => '*2'], 201);
            }

            if (str_contains($url, '/ppp/secret') && $method === 'GET') {
                return Http::response([['.id' => '*3', 'name' => 'ppp-user']], 200);
            }

            if (str_contains($url, '/ppp/secret/') && $method === 'DELETE') {
                return Http::response('', 204);
            }

            return Http::response(['ok' => true], 200);
        });
    }

    public function test_create_client_generates_config_without_a_real_router(): void
    {
        if (! function_exists('sodium_crypto_kx_keypair')) {
            $this->markTestSkipped('sodium extension is required.');
        }

        $this->fakeRouter();
        $server = $this->server();

        $result = (new WireguardService($server))->createClient('wgtest');

        $this->assertTrue($result['status'], $result['message'] ?? '');
        $configFile = $result['data']['config_file'];
        $path = public_path('configs/' . $configFile . '.conf');
        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertStringContainsString('PrivateKey =', $content);
        $this->assertStringContainsString('Endpoint = 1.2.3.4:51820', $content);
        $this->assertStringContainsString('Address = 12.11.10.2/32', $content);

        @unlink($path);
    }

    public function test_toggle_and_remove_client_use_router_api(): void
    {
        $this->fakeRouter();
        $server = $this->server();
        $service = new WireguardService($server);

        $toggle = $service->toggleClientStatus('client-public-key', false);
        $this->assertTrue($toggle['status']);

        $removed = $service->removeClient('client-public-key');
        $this->assertTrue($removed['status']);
    }

    public function test_mikrotik_delete_user_contract(): void
    {
        $this->fakeRouter();
        $server = $this->server();
        $api = new MikrotikApiService($server);

        $this->assertTrue(($api->connect()['ok'] ?? 0) === 1);
        $result = $api->deleteUser('ppp-user');
        $this->assertTrue($result['status']);
    }
}
