<?php

namespace Tests\Feature;

use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\IssueType;
use App\Enums\Reconciliation\RunStatus;
use App\Models\ReconciliationIssue;

class ReconciliationDetectionTest extends ReconciliationTestCase
{
    public function test_server_only_peer_is_detected(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-key", "12.11.10.2")]);

        $run = $this->runDetection();

        $this->assertSame(RunStatus::Completed, $run->status);
        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::ServerOnlyPeer->value,
            "server_id" => $this->server->id,
            "status" => IssueStatus::Open->value,
        ]);
    }

    public function test_database_only_peer_is_detected(): void
    {
        $account = $this->account();
        $wg = $this->wireguard($account);
        $this->provider->setPeers([]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::DatabaseOnlyPeer->value,
            "wireguard_user_id" => $wg->id,
        ]);
    }

    public function test_database_disabled_server_active_is_detected(): void
    {
        $account = $this->account(["is_enabled" => 0]);
        $wg = $this->wireguard($account, ["is_enabled" => 1]);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::DatabaseDisabledServerActive->value,
            "wireguard_user_id" => $wg->id,
        ]);
    }

    public function test_database_active_server_disabled_is_detected(): void
    {
        $account = $this->account(["max_usage" => 1000, "usage" => 10]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip, true)]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::DatabaseActiveServerDisabled->value,
            "wireguard_user_id" => $wg->id,
        ]);
        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::QuotaAvailablePeerDisabled->value,
            "wireguard_user_id" => $wg->id,
        ]);
    }

    public function test_public_key_mismatch_is_detected_with_ip_identity(): void
    {
        $account = $this->account();
        $wg = $this->wireguard($account, ["public_key" => "db-key", "user_ip" => "12.11.10.50"]);
        $this->provider->setPeers([$this->peerRow("server-key", "12.11.10.50")]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::PublicKeyMismatch->value,
            "wireguard_user_id" => $wg->id,
        ]);
    }

    public function test_duplicate_ip_is_detected(): void
    {
        $account = $this->account();
        $this->wireguard($account, ["user_ip" => "12.11.10.77"]);
        $this->wireguard($account, ["user_ip" => "12.11.10.77"]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::IpConflict->value,
        ]);
    }

    public function test_expired_service_with_active_peer_is_detected(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(40)]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::ExpiredServicePeerActive->value,
            "wireguard_user_id" => $wg->id,
        ]);
    }

    public function test_quota_exhausted_with_active_peer_is_detected(): void
    {
        $account = $this->account(["max_usage" => 100, "usage" => 100]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::QuotaExhaustedPeerActive->value,
            "wireguard_user_id" => $wg->id,
        ]);
    }

    public function test_speed_limit_units_are_compared_as_bits_per_second(): void
    {
        $account = $this->account();
        $wg = $this->wireguard($account, ["config_limit" => "100M/100M"]);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);
        $this->provider->queueRows = [[
            ".id" => "*q1",
            "name" => "q1",
            "target" => $wg->user_ip . "/32",
            "max-limit" => "100000000/100000000",
            "bytes" => "0/0",
        ]];

        $this->runDetection();

        $this->assertDatabaseMissing("reconciliation_issues", [
            "issue_type" => IssueType::SpeedLimitMismatch->value,
        ]);

        $this->provider->queueRows[0]["max-limit"] = "50000000/50000000";
        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::SpeedLimitMismatch->value,
            "status" => IssueStatus::Open->value,
        ]);
    }

    public function test_old_peer_with_key_history_is_reported_as_superseded_not_server_only(): void
    {
        $account = $this->account();
        $current = $this->wireguard($account, ["public_key" => "new-key", "user_ip" => "12.11.10.90"]);

        \App\Models\WireGuardKeyHistory::create([
            "account_id" => $account->id,
            "wireguard_user_id" => $current->id,
            "server_id" => $this->server->id,
            "public_key" => "old-key",
            "profile_name" => "old-profile",
            "user_ip" => "12.11.10.91",
            "replaced_by_public_key" => "new-key",
            "replaced_by_server_id" => $this->server->id,
            "replaced_at" => now()->subDay(),
            "source" => "server_migration",
        ]);

        $this->provider->setPeers([$this->peerRow("old-key", "12.11.10.91", true)]);

        $this->runDetection();

        $this->assertDatabaseHas("reconciliation_issues", [
            "issue_type" => IssueType::SupersededServerPeer->value,
            "account_id" => $account->id,
            "status" => IssueStatus::Open->value,
        ]);
        $this->assertDatabaseMissing("reconciliation_issues", [
            "issue_type" => IssueType::ServerOnlyPeer->value,
            "peer_public_key" => "old-key",
        ]);
    }

    public function test_unreachable_server_keeps_previous_issues_and_marks_run_partial(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-key", "12.11.10.9")]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->firstOrFail();

        $this->provider->ok = false;
        $this->provider->error = "timeout";

        $run = $this->runDetection();

        $this->assertSame(RunStatus::Failed, $run->status);
        $this->assertSame(IssueStatus::Open, $issue->fresh()->status);
        $this->assertDatabaseCount("reconciliation_issues", 1);
    }

    public function test_resolved_issue_is_auto_resolved_when_peer_disappears(): void
    {
        $account = $this->account();
        $wg = $this->wireguard($account);
        $this->provider->setPeers([]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::DatabaseOnlyPeer->value)->firstOrFail();

        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);
        $this->runDetection();

        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
    }
}

