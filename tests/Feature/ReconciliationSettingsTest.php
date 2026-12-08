<?php

namespace Tests\Feature;

use App\Livewire\Admin\ReconciliationSettingsPage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Reconciliation\ReconciliationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReconciliationSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_page_renders_for_admin(): void
    {
        $admin = User::factory()->create(["role" => "admin", "is_active" => 1]);

        $this->actingAs($admin)->get("/admin/reconciliation/settings")->assertOk();
    }

    public function test_saving_settings_persists_and_overrides_config_immediately(): void
    {
        $admin = User::factory()->create(["role" => "admin", "is_active" => 1]);
        $originalConcurrency = config("reconciliation.concurrency.servers");

        $this->actingAs($admin);

        Livewire::test(ReconciliationSettingsPage::class)
            ->set("enabled", false)
            ->set("queue", "reconciliation-high")
            ->set("concurrency", 7)
            ->set("probeTimeout", 15)
            ->set("probeRetries", 2)
            ->set("allowPeerDelete", false)
            ->set("cleanupEnabled", false)
            ->set("expiredDays", 45)
            ->set("quotaDays", 60)
            ->set("inactiveDays", 90)
            ->set("peerAction", "disable")
            ->call("save")
            ->assertSet("message", "تنظیمات ذخیره و بلافاصله اعمال شد.");

        $this->assertSame("0", Setting::get("RECONCILIATION_ENABLED"));
        $this->assertSame("7", Setting::get("RECONCILIATION_SERVER_CONCURRENCY"));
        $this->assertSame("45", Setting::get("CLEANUP_EXPIRED_DAYS"));

        $this->assertFalse(config("reconciliation.enabled"));
        $this->assertSame("reconciliation-high", config("reconciliation.queue"));
        $this->assertSame(7, config("reconciliation.concurrency.servers"));
        $this->assertFalse(config("reconciliation.action.allow_server_peer_delete"));
        $this->assertSame(60, config("reconciliation.cleanup.thresholds.quota_days"));
        $this->assertSame("disable", config("reconciliation.cleanup.peer_action"));
        $this->assertNotSame($originalConcurrency, config("reconciliation.concurrency.servers"));

        $this->assertDatabaseHas("audit_logs", [
            "action" => "reconciliation.settings.update",
            "entity" => "reconciliation_settings",
        ]);
    }

    public function test_reset_removes_panel_values_and_restores_env_defaults(): void
    {
        $admin = User::factory()->create(["role" => "admin", "is_active" => 1]);
        $originalConcurrency = config("reconciliation.concurrency.servers");
        $originalPeerAction = config("reconciliation.cleanup.peer_action");

        $this->actingAs($admin);

        Livewire::test(ReconciliationSettingsPage::class)
            ->set("concurrency", 9)
            ->set("peerAction", "disable")
            ->call("save")
            ->call("resetToEnv");

        $this->assertDatabaseMissing("settings", ["key" => "RECONCILIATION_SERVER_CONCURRENCY"]);
        $this->assertSame($originalConcurrency, config("reconciliation.concurrency.servers"));
        $this->assertSame($originalPeerAction, config("reconciliation.cleanup.peer_action"));
    }

    public function test_settings_validation_rejects_invalid_values(): void
    {
        $admin = User::factory()->create(["role" => "admin", "is_active" => 1]);

        $this->actingAs($admin);

        Livewire::test(ReconciliationSettingsPage::class)
            ->set("queue", "bad queue name")
            ->set("concurrency", 0)
            ->set("expiredDays", 0)
            ->call("save")
            ->assertHasErrors(["queue", "concurrency", "expiredDays"]);
    }
}

