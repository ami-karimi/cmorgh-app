<?php

namespace Tests\Feature;

use App\Enums\Reconciliation\RunType;
use App\Models\CleanupCandidate;
use App\Services\Reconciliation\Cleanup\CleanupScanner;
use App\Services\Reconciliation\ReconciliationRunService;

class ReconciliationExportTest extends ReconciliationTestCase
{
    public function test_issue_csv_export_contains_detected_issue(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-export", "12.11.10.88")]);
        $this->runDetection();

        $response = $this->actingAs($this->admin)->get("/admin/reconciliation/export");

        $response->assertOk();
        $this->assertStringContainsString("text/csv", (string) $response->headers->get("content-type"));
        $this->assertStringContainsString("SERVER_ONLY_PEER", $response->streamedContent());
    }

    public function test_cleanup_csv_export_contains_candidate(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(45)]);
        $this->wireguard($account);

        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::ExpiredScan, [], $this->admin->id, "test", 1);
        app(CleanupScanner::class)->scan($run->id, $this->admin->id);

        $response = $this->actingAs($this->admin)->get("/admin/cleanup/export");

        $response->assertOk();
        $this->assertStringContainsString("EXPIRED_NOT_RENEWED", $response->streamedContent());
    }
}

