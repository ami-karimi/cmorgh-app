<?php

namespace Tests\Feature;

use App\Enums\Reconciliation\RunType;
use App\Models\Accounts;
use App\Models\Nas;
use App\Models\ReconciliationRun;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\Reconciliation\InventoryProviderRegistry;
use App\Services\Reconciliation\PeerOperatorRegistry;
use App\Services\Reconciliation\ReconciliationEngine;
use App\Services\Reconciliation\ReconciliationRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeWireGuardOperator;
use Tests\Support\FakeWireGuardProvider;
use Tests\TestCase;

abstract class ReconciliationTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Nas $server;
    protected FakeWireGuardProvider $provider;
    protected FakeWireGuardOperator $operator;
    protected int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(["role" => "admin", "is_active" => 1]);

        $this->server = Nas::create([
            "name" => "WG Test Server",
            "ipaddress" => "10.10.0.1",
            "l2tp_address" => "10.10.0.1",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "router.test",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $this->provider = new FakeWireGuardProvider();
        $registry = new InventoryProviderRegistry();
        $registry->register($this->provider);
        $this->app->instance(InventoryProviderRegistry::class, $registry);

        $this->operator = new FakeWireGuardOperator($this->provider);
        $operatorRegistry = new PeerOperatorRegistry();
        $operatorRegistry->register($this->operator);
        $this->app->instance(PeerOperatorRegistry::class, $operatorRegistry);
    }

    protected function account(array $overrides = [], ?User $owner = null): Accounts
    {
        $this->counter++;
        $owner = $owner ?: User::factory()->create(["role" => "customer", "is_active" => 1]);

        $account = Accounts::create(array_merge([
            "username" => "wg_user_" . $this->counter,
            "password" => bcrypt("secret"),
            "name" => $owner->name,
            "service_group" => "wireguard",
            "creator" => $this->admin->id,
            "wg_server_id" => $this->server->id,
            "group_id" => 0,
            "is_enabled" => 1,
            "max_usage" => 0,
            "usage" => 0,
            "expire_date" => now()->addDays(30),
        ], $overrides));

        DB::table("user_accounts")->insert([
            "user_id" => $owner->id,
            "account_id" => $account->id,
            "created_at" => now(),
            "updated_at" => now(),
        ]);

        return $account;
    }

    protected function wireguard(Accounts $account, array $overrides = []): WireGuardUsers
    {
        $this->counter++;

        return WireGuardUsers::create(array_merge([
            "profile_name" => "profile_" . $this->counter,
            "user_id" => $account->id,
            "server_id" => $this->server->id,
            "public_key" => "key_" . $this->counter,
            "user_ip" => "12.11.10." . (100 + $this->counter),
            "config_limit" => "80M/10M",
            "is_enabled" => 1,
        ], $overrides));
    }

    protected function peerRow(string $key, string $ip, bool $disabled = false, string $id = "*1"): array
    {
        return [
            ".id" => $id,
            "interface" => "ROS_WG_USERS",
            "public-key" => $key,
            "allowed-address" => $ip . "/32",
            "disabled" => $disabled,
            "comment" => "",
        ];
    }

    protected function runDetection(?Nas $server = null): ReconciliationRun
    {
        $server = $server ?: $this->server;
        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::ServerReconciliation, [$server->id], $this->admin->id, "test", 1);
        app(ReconciliationEngine::class)->reconcileServer($run->id, (int) $server->id);

        return $run->fresh();
    }
}

