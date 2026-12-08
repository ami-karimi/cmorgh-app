<?php

namespace Tests\Feature;

use App\Models\Accounts;
use App\Models\Nas;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\WireGuardServerMigrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WireGuardServerMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_creates_target_first_and_updates_every_database_field(): void
    {
        $admin = User::factory()->create(["role" => "admin", "is_active" => 1]);

        $source = Nas::create([
            "name" => "Source WG",
            "ipaddress" => "10.0.0.1",
            "l2tp_address" => "10.0.0.1",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "10.0.0.1",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $target = Nas::create([
            "name" => "Target WG",
            "ipaddress" => "10.0.0.2",
            "l2tp_address" => "10.0.0.2",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "10.0.0.2",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $account = Accounts::create([
            "username" => "migrate_user",
            "password" => bcrypt("secret"),
            "service_group" => "wireguard",
            "creator" => $admin->id,
            "wg_server_id" => $source->id,
            "is_enabled" => 1,
            "max_usage" => 0,
            "usage" => 0,
            "expire_date" => now()->addDays(30),
        ]);

        $wg = WireGuardUsers::create([
            "profile_name" => "old_profile",
            "user_id" => $account->id,
            "server_id" => $source->id,
            "public_key" => "old-public-key",
            "client_private_key" => "old-private-key",
            "user_ip" => "12.11.10.2",
            "config_limit" => "50M/50M",
            "is_enabled" => 1,
        ]);

        $sourcePeers = [[
            ".id" => "*S1",
            "interface" => "ROS_WG_USERS",
            "public-key" => "old-public-key",
            "allowed-address" => "12.11.10.2/32",
            "disabled" => false,
        ]];
        $targetPeers = [];

        Http::fake(function ($request) use (&$sourcePeers, &$targetPeers) {
            $url = $request->url();
            $method = strtoupper($request->method());
            $isTarget = str_contains($url, "10.0.0.2");

            if (str_contains($url, "/system/package")) {
                return Http::response([["version" => "7.15"]], 200);
            }

            if (str_contains($url, "/interface/wireguard/peers") && $method === "GET") {
                return Http::response($isTarget ? $targetPeers : $sourcePeers, 200);
            }

            if (str_contains($url, "/interface/wireguard/peers/") && $method === "DELETE") {
                if ($isTarget) {
                    $targetPeers = array_values(array_filter($targetPeers, fn ($p) => ! str_contains($url, (string) $p[".id"])));
                } else {
                    $sourcePeers = array_values(array_filter($sourcePeers, fn ($p) => ! str_contains($url, (string) $p[".id"])));
                }

                return Http::response("", 204);
            }

            if (str_contains($url, "/interface/wireguard/peers") && in_array($method, ["PUT", "POST"], true)) {
                $data = $request->data();
                $targetPeers[] = [
                    ".id" => "*T1",
                    "interface" => "ROS_WG_USERS",
                    "public-key" => $data["public-key"] ?? "",
                    "allowed-address" => $data["allowed-address"] ?? "",
                    "disabled" => false,
                ];

                return Http::response([".id" => "*T1"], 201);
            }

            if (str_contains($url, "/interface/wireguard") && $method === "GET") {
                return Http::response([["public-key" => "server-public-key", "listen-port" => "51820"]], 200);
            }

            if (str_contains($url, "/queue/simple") && $method === "GET") {
                return Http::response([], 200);
            }

            if (str_contains($url, "/queue/simple") && $method === "PUT") {
                return Http::response([".id" => "*Q1"], 201);
            }

            return Http::response([], 200);
        });

        $result = app(WireGuardServerMigrationService::class)->migrate(
            $account,
            (int) $wg->id,
            (int) $target->id,
            $admin,
        );

        $this->assertTrue($result["status"], $result["message"] ?? "");
        $this->assertCount(0, $sourcePeers);
        $this->assertCount(1, $targetPeers);

        $fresh = $wg->fresh();
        $this->assertSame((int) $target->id, (int) $fresh->server_id);
        $this->assertNotSame("old-public-key", $fresh->public_key);
        $this->assertNotEmpty($fresh->user_ip);
        $this->assertSame($fresh->user_ip, trim(explode("/", (string) $targetPeers[0]["allowed-address"])[0]));
        $this->assertSame("50M/50M", $fresh->config_limit);
        $this->assertSame(1, (int) $fresh->is_enabled);
        $this->assertSame((int) $target->id, (int) $account->fresh()->wg_server_id);
        $this->assertDatabaseHas("service_lifecycle_events", [
            "account_id" => $account->id,
            "event" => "SERVER_CHANGED",
        ]);
        $this->assertDatabaseHas("wireguard_key_history", [
            "account_id" => $account->id,
            "wireguard_user_id" => $wg->id,
            "public_key" => "old-public-key",
            "replaced_by_public_key" => $fresh->public_key,
        ]);

        File::delete(public_path("configs/" . basename((string) $fresh->profile_name) . ".conf"));
        File::delete(public_path("configs/" . basename((string) $fresh->profile_name) . ".png"));
    }
}

