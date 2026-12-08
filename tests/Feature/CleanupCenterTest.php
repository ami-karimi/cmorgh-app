<?php

namespace Tests\Feature;

use App\Enums\Reconciliation\CleanupReason;
use App\Enums\Reconciliation\CleanupStatus;
use App\Enums\Reconciliation\RunType;
use App\Models\Accounts;
use App\Models\CleanupCandidate;
use App\Models\StoreOrder;
use App\Services\Reconciliation\Cleanup\CleanupProcessor;
use App\Services\Reconciliation\Cleanup\CleanupScanner;
use App\Services\Reconciliation\ReconciliationRunService;
use Illuminate\Support\Facades\DB;

class CleanupCenterTest extends ReconciliationTestCase
{
    private function scan(): array
    {
        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::ExpiredScan, [], $this->admin->id, "test", 1);

        return app(CleanupScanner::class)->scan($run->id, $this->admin->id);
    }

    public function test_expired_service_becomes_a_cleanup_candidate(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(40)]);
        $this->wireguard($account);

        $this->scan();

        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();
        $this->assertSame(CleanupReason::ExpiredNotRenewed, $candidate->reason);
        $this->assertSame(CleanupStatus::Pending, $candidate->status);
        $this->assertGreaterThanOrEqual(39, $candidate->days_past);
    }

    public function test_successful_renewal_after_expiry_removes_candidate(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(40)]);
        $this->wireguard($account);

        StoreOrder::create([
            "account_id" => $account->id,
            "user_id" => DB::table("user_accounts")->where("account_id", $account->id)->value("user_id"),
            "agent_id" => $this->admin->id,
            "group_id" => 0,
            "price" => 0,
            "status" => "paid",
            "paid_at" => now(),
        ]);

        $this->scan();

        $this->assertDatabaseMissing("cleanup_candidates", ["account_id" => $account->id]);
    }

    public function test_active_replacement_service_blocks_cleanup_of_old_service(): void
    {
        $owner = \App\Models\User::factory()->create(["role" => "customer", "is_active" => 1]);
        $old = $this->account(["expire_date" => now()->subDays(40)], $owner);
        $this->wireguard($old);

        $this->account(["expire_date" => now()->addDays(30), "max_usage" => 0], $owner);

        $this->scan();

        $this->assertDatabaseMissing("cleanup_candidates", ["account_id" => $old->id]);
    }

    public function test_inactive_old_service_is_detected(): void
    {
        $account = $this->account(["is_enabled" => 0, "disabled_at" => now()->subDays(45)]);
        $this->wireguard($account);

        $this->scan();

        $this->assertDatabaseHas("cleanup_candidates", [
            "account_id" => $account->id,
            "reason" => CleanupReason::InactiveOldService->value,
        ]);
    }

    public function test_quota_exhaustion_without_timestamp_requires_review(): void
    {
        $account = $this->account(["max_usage" => 100, "usage" => 100, "quota_exhausted_at" => null]);
        $this->wireguard($account);

        $this->scan();

        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();
        $this->assertSame(CleanupReason::QuotaExhaustedNotRenewed, $candidate->reason);
        $this->assertSame(CleanupStatus::RequiresReview, $candidate->status);
        $this->assertTrue($candidate->requires_review);
    }

    public function test_service_without_owner_is_separated_for_review(): void
    {
        $account = Accounts::create([
            "username" => "orphan_user",
            "password" => bcrypt("secret"),
            "service_group" => "wireguard",
            "creator" => $this->admin->id,
            "wg_server_id" => $this->server->id,
            "is_enabled" => 0,
            "max_usage" => 0,
            "usage" => 0,
            "expire_date" => now()->subDays(60),
        ]);
        $this->wireguard($account);

        $this->scan();

        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();
        $this->assertSame(CleanupReason::OrphanedNoOwner, $candidate->reason);
        $this->assertSame(CleanupStatus::RequiresReview, $candidate->status);
    }

    public function test_processing_archives_account_and_deletes_verified_peer(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(40)]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);

        $this->scan();
        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();

        $processor = app(CleanupProcessor::class);
        $approve = $processor->approve([$candidate->id], $this->admin);
        $this->assertTrue($approve["results"][0]["ok"]);


        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::CleanupProcess, [], $this->admin->id, "test", 1);
        $result = $processor->processBatch($run->id, [$candidate->id], $this->admin->id);

        $this->assertSame(1, $result["summary"]["completed"]);
        $this->assertSame(CleanupStatus::Completed, $candidate->fresh()->status);
        $this->assertNotNull($account->fresh()->archived_at);
        $this->assertNotNull(Accounts::find($account->id));
        $this->assertSame(["*1"], $this->operator->deleted);
        $this->assertDatabaseHas("service_lifecycle_events", [
            "account_id" => $account->id,
            "event" => "CLEANED_UP",
        ]);
    }

    public function test_renewal_between_detection_and_processing_cancels_cleanup(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(40)]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);

        $this->scan();
        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();

        $processor = app(CleanupProcessor::class);
        $processor->approve([$candidate->id], $this->admin);

        StoreOrder::create([
            "account_id" => $account->id,
            "user_id" => DB::table("user_accounts")->where("account_id", $account->id)->value("user_id"),
            "agent_id" => $this->admin->id,
            "group_id" => 0,
            "price" => 0,
            "status" => "paid",
            "paid_at" => now(),
        ]);

        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::CleanupProcess, [], $this->admin->id, "test", 1);
        $processor->processBatch($run->id, [$candidate->id], $this->admin->id);

        $candidate->refresh();
        $this->assertSame(CleanupStatus::Ignored, $candidate->status);
        $this->assertNull($account->fresh()->archived_at);
        $this->assertSame([], $this->operator->deleted);
    }
}