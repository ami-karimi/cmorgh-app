<?php

namespace Tests\Feature;

use App\Enums\Reconciliation\CleanupStatus;
use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\IssueType;
use App\Livewire\Admin\CleanupCenter;
use App\Livewire\Admin\ReconciliationCenter;
use App\Models\CleanupCandidate;
use App\Models\ReconciliationIssue;
use App\Services\Reconciliation\Cleanup\CleanupProcessor;
use App\Services\Reconciliation\Cleanup\CleanupScanner;
use App\Services\Reconciliation\ReconciliationRunService;
use App\Enums\Reconciliation\RunType;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

class ReconciliationLivewireTest extends ReconciliationTestCase
{
    public function test_bulk_action_shows_per_item_success_and_failure(): void
    {
        $this->provider->setPeers([
            $this->peerRow("unknown-a", "12.11.10.31", false, "*1"),
            $this->peerRow("unknown-b", "12.11.10.32", false, "*2"),
        ]);
        $this->runDetection();

        $issues = ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->orderBy("id")->get();
        $this->assertCount(2, $issues);

        $this->operator->failPeerId = "*2";
        $this->actingAs($this->admin);

        $component = Livewire::test(ReconciliationCenter::class)
            ->set("selected", $issues->pluck("id")->all())
            ->set("bulkAction", "DELETE_SERVER_PEER")
            ->call("runBulk")
            ->assertSet("bulkConfirm", true)
            ->call("runBulk");

        $results = $component->get("bulkResults");
        $this->assertSame(1, $results["ok"]);
        $this->assertSame(1, $results["failed"]);
        $this->assertSame(1, ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->where("status", "resolved")->count());
    }

    public function test_issue_drawer_and_confirmation_modal_render(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-drawer", "12.11.10.61")]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->firstOrFail();

        $this->actingAs($this->admin);

        Livewire::test(ReconciliationCenter::class)
            ->call("openIssue", $issue->id)
            ->assertSee("جزئیات مغایرت")
            ->call("requestAction", $issue->id, "DELETE_SERVER_PEER")
            ->assertSee("تأیید عملیات حساس");
    }

    public function test_confirmed_delete_action_executes_from_the_ui(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-confirm", "12.11.10.81")]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->firstOrFail();

        $this->actingAs($this->admin);

        Livewire::test(ReconciliationCenter::class)
            ->call("openIssue", $issue->id)
            ->call("requestAction", $issue->id, "DELETE_SERVER_PEER")
            ->assertSet("confirmIssueId", $issue->id)
            ->assertSet("confirmChecked", true)
            ->call("executeConfirmedAction")
            ->assertSet("messageType", "success");

        $this->assertSame(IssueStatus::Resolved, $issue->fresh()->status);
        $this->assertSame(["*1"], $this->operator->deleted);
    }

    public function test_confirm_without_checkbox_shows_an_error_and_does_not_execute(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-no-check", "12.11.10.82")]);
        $this->runDetection();

        $issue = ReconciliationIssue::where("issue_type", IssueType::ServerOnlyPeer->value)->firstOrFail();

        $this->actingAs($this->admin);

        Livewire::test(ReconciliationCenter::class)
            ->call("openIssue", $issue->id)
            ->call("requestAction", $issue->id, "DELETE_SERVER_PEER")
            ->set("confirmChecked", false)
            ->call("executeConfirmedAction")
            ->assertSet("confirmError", "برای اجرا، ابتدا تیک «اجرای این عملیات را تأیید می‌کنم» را بزنید.");

        $this->assertSame([], $this->operator->deleted);
        $this->assertSame(IssueStatus::Open, $issue->fresh()->status);
    }

    public function test_runs_tab_renders_probe_status(): void
    {
        $this->provider->setPeers([$this->peerRow("unknown-run", "12.11.10.71")]);
        $this->runDetection();

        $this->actingAs($this->admin);

        Livewire::test(ReconciliationCenter::class)
            ->call("setTab", "runs")
            ->assertSee("وضعیت Probe سرورها")
            ->assertSee("بررسی شد");
    }

    public function test_cleanup_drawer_renders_candidate_details(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(45)]);
        $this->wireguard($account);

        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::ExpiredScan, [], $this->admin->id, "test", 1);
        app(CleanupScanner::class)->scan($run->id, $this->admin->id);

        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();

        $this->actingAs($this->admin);

        Livewire::test(CleanupCenter::class)
            ->call("openCandidate", $candidate->id)
            ->assertSee("کاندید پاکسازی");
    }

    public function test_cleanup_bulk_dry_run_does_not_archive_or_delete(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(45)]);
        $wg = $this->wireguard($account);
        $this->provider->setPeers([$this->peerRow($wg->public_key, $wg->user_ip)]);

        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::ExpiredScan, [], $this->admin->id, "test", 1);
        app(CleanupScanner::class)->scan($run->id, $this->admin->id);

        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();

        $this->actingAs($this->admin);

        Livewire::test(CleanupCenter::class)
            ->set("selected", [$candidate->id])
            ->set("bulkAction", "process")
            ->set("bulkDryRun", true)
            ->call("runBulk")
            ->assertSet("bulkConfirm", false);

        $this->assertNull($account->fresh()->archived_at);
        $this->assertSame([], $this->operator->deleted);
        $this->assertSame(CleanupStatus::Pending, $candidate->fresh()->status);
    }

    public function test_cleanup_bulk_approve_updates_selected_candidates(): void
    {
        $account = $this->account(["expire_date" => now()->subDays(45)]);
        $this->wireguard($account);

        $runs = app(ReconciliationRunService::class);
        $run = $runs->create(RunType::ExpiredScan, [], $this->admin->id, "test", 1);
        app(CleanupScanner::class)->scan($run->id, $this->admin->id);

        $candidate = CleanupCandidate::where("account_id", $account->id)->firstOrFail();

        $this->actingAs($this->admin);

        Livewire::test(CleanupCenter::class)
            ->set("selected", [$candidate->id])
            ->set("bulkAction", "approve")
            ->call("runBulk");

        $this->assertSame(CleanupStatus::Approved, $candidate->fresh()->status);
    }
}

