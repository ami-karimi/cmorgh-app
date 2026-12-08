<?php

namespace Tests\Feature;

use App\Models\Accounts;
use App\Models\Nas;
use App\Models\User;
use App\Models\WireGuardUsers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconciliationCenterSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_reconciliation_and_cleanup_pages_render_for_admin(): void
    {
        $admin = User::factory()->create(["role" => "admin", "is_active" => 1]);

        $server = Nas::create([
            "name" => "WG Smoke",
            "ipaddress" => "10.0.0.10",
            "l2tp_address" => "10.0.0.10",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "router.test",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $account = Accounts::create([
            "username" => "smoke_user",
            "password" => bcrypt("secret"),
            "service_group" => "wireguard",
            "is_enabled" => 1,
            "creator" => $admin->id,
            "wg_server_id" => $server->id,
            "max_usage" => 1000,
            "usage" => 10,
        ]);

        WireGuardUsers::create([
            "profile_name" => "smoke_user99",
            "user_id" => $account->id,
            "server_id" => $server->id,
            "public_key" => "client-key",
            "user_ip" => "12.11.10.2",
            "is_enabled" => 1,
        ]);

        $this->actingAs($admin)->get("/admin/reconciliation")->assertOk();
        $this->actingAs($admin)->get("/admin/cleanup")->assertOk();
    }
}

