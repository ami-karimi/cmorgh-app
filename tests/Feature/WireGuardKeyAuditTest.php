<?php

namespace Tests\Feature;

use App\Models\Accounts;
use App\Models\Nas;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\WireGuardKeyAuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WireGuardKeyAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_private_proven_public_key_is_repaired(): void
    {
        $admin = User::factory()->create(["role" => "admin", "is_active" => 1]);
        $server = Nas::create([
            "name" => "Key Audit Server",
            "ipaddress" => "10.0.0.30",
            "l2tp_address" => "10.0.0.30",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "10.0.0.30",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $account = Accounts::create([
            "username" => "key_audit_user",
            "password" => bcrypt("secret"),
            "service_group" => "wireguard",
            "creator" => $admin->id,
            "wg_server_id" => $server->id,
            "is_enabled" => 1,
            "max_usage" => 0,
            "usage" => 0,
        ]);

        $pair = sodium_crypto_kx_keypair();
        $private = base64_encode(sodium_crypto_kx_secretkey($pair));
        $public = base64_encode(sodium_crypto_kx_publickey($pair));

        $wrong = WireGuardUsers::create([
            "profile_name" => "wrong_public",
            "user_id" => $account->id,
            "server_id" => $server->id,
            "public_key" => "wrong-public-key",
            "client_private_key" => $private,
            "user_ip" => "12.11.10.40",
            "config_limit" => "80M/10M",
            "is_enabled" => 1,
        ]);

        $correct = WireGuardUsers::create([
            "profile_name" => "correct_public",
            "user_id" => $account->id,
            "server_id" => $server->id,
            "public_key" => $public,
            "client_private_key" => $private,
            "user_ip" => "12.11.10.41",
            "config_limit" => "80M/10M",
            "is_enabled" => 1,
        ]);

        Http::fake(function ($request) use ($public) {
            $url = $request->url();
            $method = strtoupper($request->method());

            if (str_contains($url, "/system/package")) {
                return Http::response([["version" => "7.15"]], 200);
            }
            if (str_contains($url, "/interface/wireguard/peers") && $method === "GET") {
                return Http::response([
                    [".id" => "*W", "interface" => "ROS_WG_USERS", "public-key" => $public, "allowed-address" => "12.11.10.40/32", "disabled" => false],
                    [".id" => "*C", "interface" => "ROS_WG_USERS", "public-key" => $public, "allowed-address" => "12.11.10.41/32", "disabled" => false],
                ], 200);
            }
            if (str_contains($url, "/queue/simple") && $method === "GET") {
                return Http::response([], 200);
            }

            return Http::response([], 200);
        });

        $audit = app(WireGuardKeyAuditService::class)->audit((int) $server->id);

        $this->assertSame(1, $audit["stats"][WireGuardKeyAuditService::SAFE_PUBLIC] ?? 0);
        $this->assertSame(1, $audit["stats"][WireGuardKeyAuditService::OK] ?? 0);

        $result = app(WireGuardKeyAuditService::class)->repairSafe($audit, $admin->id);

        $this->assertSame(1, $result["updated"]);
        $this->assertSame($public, $wrong->fresh()->public_key);
        $this->assertSame($public, $correct->fresh()->public_key);
    }
}

