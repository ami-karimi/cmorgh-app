<?php

namespace Tests\Feature;

use App\Models\Nas;
use App\Models\ReconciliationServerAccess;
use App\Models\User;
use App\Services\Reconciliation\ServerAccessPolicy;

class ReconciliationAccessTest extends ReconciliationTestCase
{
    public function test_admin_sees_all_servers(): void
    {
        $other = Nas::create([
            "name" => "Other",
            "ipaddress" => "10.0.0.2",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
        ]);

        $ids = app(ServerAccessPolicy::class)->allowedServerIds($this->admin);

        $this->assertContains((int) $this->server->id, $ids);
        $this->assertContains((int) $other->id, $ids);
    }

    public function test_manager_without_mapping_keeps_legacy_all_access(): void
    {
        $manager = User::factory()->create(["role" => "manager", "is_active" => 1]);

        $this->assertFalse(app(ServerAccessPolicy::class)->isRestricted($manager));
        $this->assertContains((int) $this->server->id, app(ServerAccessPolicy::class)->allowedServerIds($manager));
    }

    public function test_manager_with_server_mapping_is_restricted(): void
    {
        $manager = User::factory()->create(["role" => "manager", "is_active" => 1]);
        $other = Nas::create([
            "name" => "Other",
            "ipaddress" => "10.0.0.3",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
        ]);

        ReconciliationServerAccess::create(["user_id" => $manager->id, "server_id" => $this->server->id]);

        $policy = app(ServerAccessPolicy::class);

        $this->assertTrue($policy->isRestricted($manager));
        $this->assertTrue($policy->canManage($manager, (int) $this->server->id));
        $this->assertFalse($policy->canManage($manager, (int) $other->id));
    }
}

