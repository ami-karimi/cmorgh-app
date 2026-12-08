<?php

namespace Tests\Feature;

use App\Enums\Reconciliation\ActionStatus;
use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\IssueType;
use App\Enums\Reconciliation\RemediationAction;
use App\Models\AuditLog;
use App\Models\ReconciliationAction;
use App\Models\ReconciliationIssue;
use App\Services\Reconciliation\ReconciliationActionService;
use Illuminate\Support\Facades\Cache;

class ReconciliationActionTest extends ReconciliationTestCase
{
    public function test_delete_server_only_peer_is_verified_and_audited(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-key", "12.11.10.20")]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->firstOrFail();

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::DeleteServerPeer,
            $this->admin,
        );

        $this->assertTrue($result["ok"]);
        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
        $this->assertSame(["*1"], $this->operator->deleted);
        $this->assertDatabaseHas("reconciliation_actions", [
            "issue_id" => $issue->id,
            "action" => RemediationAction::DeleteServerPeer->value,
            "status" => ActionStatus::Success->value,
        ]);
        $this->assertDatabaseHas("audit_logs", [
            "action" => "reconciliation.DELETE_SERVER_PEER",
            "entity_id" => $issue->id,
        ]);
    }

    public function test_delete_refuses_when_a_database_owner_appears(): void
    {
        $this->provider->setPeers([$this->peerRow("late-key", "12.11.10.21")]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->firstOrFail();

        $account = $this->account();
        $this->wireguard($account, ["public_key" => "late-key", "user_ip" => "12.11.10.21"]);

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::DeleteServerPeer,
            $this->admin,
        );

        $this->assertFalse($result["ok"]);
        $this->assertSame([], $this->operator->deleted);
        $this->assertSame(IssueStatus::Open, $issue->fresh()->status);
    }

    public function test_disabling_peer_resolves_database_disabled_server_active(): void
    {
        $account = $this->account(["is_enabled" => 0]);
        $wg = $this->wireguard($account, ["is_enabled" => 1]);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::DatabaseDisabledServerActive->value)->firstOrFail();

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::DisableServerPeer,
            $this->admin,
        );

        $this->assertTrue($result["ok"]);
        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
        $this->assertSame([["peer" => "*1", "enabled" => false]], $this->operator->disabled);
    }

    public function test_enable_is_blocked_for_expired_service(): void
    {
        $account = $this->account(["expire_date" => now()->subDay()]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip, true)]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::DatabaseActiveServerDisabled->value)->firstOrFail();

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::EnableServerPeer,
            $this->admin,
        );

        $this->assertFalse($result["ok"]);
        $this->assertStringContainsString("انقضا", $result["message"]);
        $this->assertSame([], $this->operator->disabled);
    }

    public function test_action_is_skipped_when_issue_lock_is_held(): void
    {
        $account = $this->account(["is_enabled" => 0]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::DatabaseDisabledServerActive->value)->firstOrFail();

        $lock = Cache::lock("reconciliation:issue:{$issue->id}", 30);
        $this->assertTrue($lock->get());

        try {
            $result = app(ReconciliationActionService::class)->perform(
                $issue,
                RemediationAction::DisableServerPeer,
                $this->admin,
            );
        } finally {
            $lock->release();
        }

        $this->assertFalse($result["ok"]);
        $this->assertSame(ActionStatus::Skipped->value, $result["status"]);
    }

    public function test_disable_database_service_resolves_database_only_peer(): void
    {
        $account = $this->account();
        $wg = $this->wireguard($account);
        $this->provider->setPeers([]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::DatabaseOnlyPeer->value)->firstOrFail();

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::DisableDatabaseService,
            $this->admin,
        );

        $this->assertTrue($result["ok"]);
        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
        $this->assertSame(0, (int) $account->fresh()->is_enabled);
    }

    public function test_change_server_dry_run_validates_target_without_mutation(): void
    {
        $account = $this->account();
        $wg = $this->wireguard($account);
        $this->provider->setPeers([]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::DatabaseOnlyPeer->value)->firstOrFail();

        $target = \App\Models\Nas::create([
            "name" => "WG Target",
            "ipaddress" => "10.10.0.2",
            "l2tp_address" => "10.10.0.2",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "target.test",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $result = app(ReconciliationActionService::class)->changeServer(
            $issue,
            $this->admin,
            (int) $target->id,
            true,
        );

        $this->assertTrue($result["ok"]);
        $this->assertSame(ActionStatus::DryRun->value, $result["status"]);
        $this->assertSame($this->server->id, (int) $wg->fresh()->server_id);
    }

    public function test_wrong_server_peer_can_be_deleted_without_ip_collision_false_positive(): void
    {
        $other = \App\Models\Nas::create([
            "name" => "WG Actual",
            "ipaddress" => "10.10.0.9",
            "l2tp_address" => "10.10.0.9",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "actual.test",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $account = $this->account();
        $wg = $this->wireguard($account, ["public_key" => "wrong-server-key", "user_ip" => "12.11.10.11"]);
        // Another server has a record with the same private subnet IP; that must not block deletion.
        $this->wireguard($this->account(), ["public_key" => "other-key", "user_ip" => "12.11.10.11"]);

        $this->provider->setPeers([$this->peerRow("wrong-server-key", "12.11.10.11")]);
        $this->runDetection($other);

        $issue = ReconciliationIssue::where("issue_type", IssueType::PeerOnWrongServer->value)->firstOrFail();

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::DeleteServerPeer,
            $this->admin,
        );

        $this->assertTrue($result["ok"]);
        $this->assertSame(["*1"], $this->operator->deleted);
    }

    public function test_wrong_server_peer_metadata_can_be_synced_to_actual_server(): void
    {
        $other = \App\Models\Nas::create([
            "name" => "WG Actual Sync",
            "ipaddress" => "10.10.0.10",
            "l2tp_address" => "10.10.0.10",
            "server_type" => ["wireguard"],
            "is_enabled" => 1,
            "mikrotik_domain" => "actual-sync.test",
            "mikrotik_port" => 443,
            "mikrotik_username" => "admin",
            "mikrotik_password" => "secret",
        ]);

        $account = $this->account();
        $wg = $this->wireguard($account, ["public_key" => "sync-key", "user_ip" => "12.11.10.12"]);
        $this->provider->setPeers([$this->peerRow("sync-key", "12.11.10.12")]);

        $this->runDetection($other);

        $issue = ReconciliationIssue::where("issue_type", IssueType::PeerOnWrongServer->value)->firstOrFail();

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::SyncDatabaseServer,
            $this->admin,
        );

        $this->assertTrue($result["ok"]);
        $this->assertSame((int) $other->id, (int) $wg->fresh()->server_id);
        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
    }

    public function test_dry_run_does_not_mutate_server_or_database(): void
    {
        $account = $this->account(["is_enabled" => 0]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::DatabaseDisabledServerActive->value)->firstOrFail();

        $result = app(ReconciliationActionService::class)->perform(
            $issue,
            RemediationAction::DisableServerPeer,
            $this->admin,
            true,
        );

        $this->assertTrue($result["ok"]);
        $this->assertSame(ActionStatus::DryRun->value, $result["status"]);
        $this->assertSame([], $this->operator->disabled);
        $this->assertDatabaseHas("reconciliation_actions", [
            "issue_id" => $issue->id,
            "status" => ActionStatus::DryRun->value,
            "dry_run" => 1,
        ]);
    }
}

