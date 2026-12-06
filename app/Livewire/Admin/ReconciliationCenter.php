<?php

namespace App\Livewire\Admin;

use App\Enums\Reconciliation\IssueSeverity;
use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\IssueType;
use App\Enums\Reconciliation\RemediationAction;
use App\Jobs\VerifyReconciliationResultJob;
use App\Models\ReconciliationIssue;
use App\Services\Reconciliation\ReconciliationActionService;
use App\Services\Reconciliation\ReconciliationDispatcher;
use App\Services\Reconciliation\ReconciliationQuery;
use App\Services\Reconciliation\ServerAccessPolicy;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Title("بررسی مغایرت‌ها | Reconciliation Center")]
#[Layout("layouts.admin")]
class ReconciliationCenter extends Component
{
    use WithPagination;

    public string $tab = "issues";
    public string $search = "";
    public ?int $serverId = null;
    public string $issueType = "";
    public string $severity = "";
    public string $status = "unresolved";
    public string $from = "";
    public string $to = "";
    public bool $fixableOnly = false;

    public array $selected = [];
    public string $bulkAction = "";
    public bool $bulkDryRun = false;
    public bool $bulkConfirm = false;
    public ?array $bulkResults = null;

    public ?int $selectedIssueId = null;
    public ?int $changeServerId = null;
    public ?int $confirmIssueId = null;
    public ?string $confirmAction = null;
    public bool $confirmChecked = false;
    public ?string $confirmError = null;
    public string $note = "";

    public ?string $message = null;
    public string $messageType = "success";

    public function updated($property): void
    {
        if (in_array($property, ["search", "serverId", "issueType", "severity", "status", "from", "to", "fixableOnly"], true)) {
            $this->resetPage();
            $this->selected = [];
        }

        if (in_array($property, ["bulkAction", "bulkDryRun", "selected"], true)) {
            $this->bulkConfirm = false;
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ["issues", "runs"], true) ? $tab : "issues";
    }

    public function resetFilters(): void
    {
        $this->reset(["search", "serverId", "issueType", "severity", "from", "to", "fixableOnly", "selected"]);
        $this->status = "unresolved";
        $this->resetPage();
    }

    public function openIssue(int $id): void
    {
        $issue = ReconciliationIssue::find($id);
        if (! $issue) {
            return;
        }
        app(ServerAccessPolicy::class)->authorize(auth()->user(), (int) $issue->server_id);
        $this->selectedIssueId = $id;
        $this->note = (string) $issue->admin_note;
        $this->changeServerId = null;
        $this->confirmIssueId = null;
        $this->confirmAction = null;
        $this->confirmChecked = false;
    }

    public function clearMessage(): void
    {
        $this->message = null;
    }

    public function cancelConfirm(): void
    {
        $this->confirmIssueId = null;
        $this->confirmAction = null;
        $this->confirmChecked = false;
        $this->confirmError = null;
    }

    public function closeDrawer(): void
    {
        $this->selectedIssueId = null;
        $this->changeServerId = null;
        $this->confirmIssueId = null;
        $this->confirmAction = null;
        $this->confirmChecked = false;
        $this->confirmError = null;
    }

    public function requestAction(int $issueId, string $actionValue): void
    {
        $issue = ReconciliationIssue::find($issueId);
        $action = RemediationAction::tryFrom($actionValue);
        if (! $issue || ! $action) {
            return;
        }

        try {
            app(ServerAccessPolicy::class)->authorize(auth()->user(), (int) $issue->server_id);
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());

            return;
        }

        if ($action->requiresConfirmation()) {
            $this->confirmIssueId = $issueId;
            $this->confirmAction = $action->value;
            $this->confirmChecked = true;
            $this->confirmError = null;

            return;
        }

        $this->runAction($issue, $action);
    }

    public function requestChangeServer(int $issueId): void
    {
        if (! $this->changeServerId) {
            $this->flash("error", "ابتدا سرور مقصد را انتخاب کنید.");

            return;
        }

        $issue = ReconciliationIssue::find($issueId);
        if (! $issue) {
            return;
        }

        $this->confirmIssueId = $issueId;
        $this->confirmAction = "CHANGE_SERVER";
        $this->confirmChecked = true;
        $this->confirmError = null;
    }

    public function executeConfirmedAction(): void
    {
        \Illuminate\Support\Facades\Log::info("Reconciliation confirm requested", [
            "issue_id" => $this->confirmIssueId,
            "action" => $this->confirmAction,
            "checked" => $this->confirmChecked,
        ]);

        if (! $this->confirmChecked) {
            $this->confirmError = "برای اجرا، ابتدا تیک «اجرای این عملیات را تأیید می‌کنم» را بزنید.";

            return;
        }
        $this->confirmError = null;

        $issue = $this->confirmIssueId ? ReconciliationIssue::find($this->confirmIssueId) : null;
        $action = $this->confirmAction ? RemediationAction::tryFrom($this->confirmAction) : null;
        if (! $issue || ! $action) {
            $this->flash("error", "درخواست معتبر نیست.");

            return;
        }

        if ($this->confirmAction === "CHANGE_SERVER") {
            if (! $this->changeServerId) {
                $this->flash("error", "سرور مقصد انتخاب نشده است.");

                return;
            }
            try {
                $result = app(ReconciliationActionService::class)->changeServer(
                    $issue,
                    auth()->user(),
                    $this->changeServerId,
                    false,
                    Str::uuid()->toString(),
                );
                $this->flash(($result["ok"] ?? false) ? "success" : "error", (string) ($result["message"] ?? ""));
                $this->selectedIssueId = $issue->id;
            } catch (Throwable $e) {
                $this->flash("error", $e->getMessage());
            }
        } else {
            $this->runAction($issue, $action);
        }
        $this->changeServerId = null;
        $this->confirmIssueId = null;
        $this->confirmAction = null;
        $this->confirmChecked = false;
        $this->confirmError = null;
    }

    /** Kept for cached pages opened before the method rename. */
    public function confirmAction(): void
    {
        $this->executeConfirmedAction();
    }

    public function markReview(int $issueId): void
    {
        $this->executeAndFlash($issueId, RemediationAction::MarkForReview);
    }

    public function ignoreIssue(int $issueId): void
    {
        $this->executeAndFlash($issueId, RemediationAction::IgnoreIssue);
    }

    public function resolveManually(int $issueId): void
    {
        $this->executeAndFlash($issueId, RemediationAction::ResolveManually);
    }

    public function restoreIssue(int $issueId): void
    {
        $this->executeAndFlash($issueId, RemediationAction::RestoreIssue);
    }

    public function saveNote(): void
    {
        if (! $this->selectedIssueId) {
            return;
        }
        $issue = ReconciliationIssue::find($this->selectedIssueId);
        if (! $issue) {
            return;
        }

        $result = app(ReconciliationActionService::class)->addNote($issue, $this->note, auth()->user());
        $this->flash($result["ok"] ? "success" : "error", $result["message"]);
    }

    public function recheckIssue(int $issueId): void
    {
        $issue = ReconciliationIssue::find($issueId);
        if (! $issue) {
            return;
        }

        try {
            app(ServerAccessPolicy::class)->authorize(auth()->user(), (int) $issue->server_id);
            VerifyReconciliationResultJob::dispatch((int) $issue->server_id, auth()->id())
                ->onQueue((string) config("reconciliation.queue", "default"));
            $this->flash("success", "بررسی مجدد سرور در صف قرار گرفت. پس از پایان، وضعیت به‌روزرسانی می‌شود.");
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }
    }

    public function runScan(): void
    {
        try {
            $run = app(ReconciliationDispatcher::class)->dispatchServers(null, auth()->user(), "panel");
            $this->flash("success", "بررسی سرورها در صف قرار گرفت (Run #{$run->id}).");
            $this->tab = "runs";
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }
    }

    public function runServerScan(int $serverId): void
    {
        try {
            $run = app(ReconciliationDispatcher::class)->dispatchServers($serverId, auth()->user(), "panel");
            $this->flash("success", "بررسی سرور در صف قرار گرفت (Run #{$run->id}).");
            $this->tab = "runs";
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }
    }

    public function selectAllVisible(): void
    {
        $issues = app(ReconciliationQuery::class)->issues($this->filters(), 15);
        $this->selected = collect($issues->items())
            ->pluck("id")
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->bulkResults = null;
        $this->bulkConfirm = false;
    }

    public function runBulk(): void
    {
        $action = RemediationAction::tryFrom($this->bulkAction);
        $issues = ReconciliationIssue::whereIn("id", $this->selected)->get();

        if (! $action || $issues->isEmpty()) {
            $this->flash("error", "عملیات یا موارد انتخاب‌شده معتبر نیست.");

            return;
        }

        $common = $this->bulkAllowedActions();
        if (! array_key_exists($action->value, $common)) {
            $this->flash("error", "این عملیات برای همه موارد انتخاب‌شده مجاز نیست.");

            return;
        }

        if ($action->requiresConfirmation() && ! $this->bulkDryRun && ! $this->bulkConfirm) {
            $this->bulkConfirm = true;
            $this->flash("warning", "این عملیات حساس است. خلاصه را بررسی و اجرای نهایی را تأیید کنید.");

            return;
        }

        $requestKey = Str::uuid()->toString();
        $results = [];
        $ok = 0;
        $failed = 0;

        foreach ($issues as $issue) {
            try {
                $result = app(ReconciliationActionService::class)->perform(
                    $issue,
                    $action,
                    auth()->user(),
                    $this->bulkDryRun,
                    $requestKey . ":" . $issue->id,
                );
                $results[] = [
                    "id" => $issue->id,
                    "issue" => $issue->issue_type->label(),
                    "server" => $issue->server?->name,
                    "ok" => (bool) ($result["ok"] ?? false),
                    "status" => (string) ($result["status"] ?? "unknown"),
                    "message" => (string) ($result["message"] ?? ""),
                ];
                $result["ok"] ? $ok++ : $failed++;
            } catch (Throwable $e) {
                $failed++;
                $results[] = ["id" => $issue->id, "issue" => $issue->issue_type->label(), "ok" => false, "status" => "failed", "message" => $e->getMessage()];
            }
        }

        $this->bulkResults = ["items" => $results, "ok" => $ok, "failed" => $failed, "dry_run" => $this->bulkDryRun];
        $this->bulkConfirm = false;
        $this->flash($failed === 0 ? "success" : "warning", ($this->bulkDryRun ? "Dry Run" : "اجرا") . ": {$ok} موفق، {$failed} ناموفق.");
    }

    public function bulkAllowedActions(): array
    {
        if ($this->selected === []) {
            return [];
        }

        $issues = ReconciliationIssue::whereIn("id", $this->selected)->get();
        if ($issues->isEmpty()) {
            return [];
        }

        $sets = $issues->map(fn (ReconciliationIssue $issue) => array_map(fn (RemediationAction $action) => $action->value, $issue->allowedActions()))->all();
        $common = count($sets) === 1 ? $sets[0] : array_values(array_intersect(...$sets));

        $out = [];
        foreach ($common as $value) {
            $action = RemediationAction::tryFrom($value);
            if ($action && $action !== RemediationAction::ChangeServer) {
                $out[$value] = $action->label();
            }
        }

        return $out;
    }

    public function filters(): array
    {
        $policy = app(ServerAccessPolicy::class);
        $restrictedIds = $policy->isRestricted(auth()->user()) ? $policy->allowedServerIds(auth()->user()) : null;

        return [
            "search" => $this->search,
            "user" => $this->search,
            "server_id" => $this->serverId,
            "issue_type" => $this->issueType,
            "severity" => $this->severity,
            "status" => $this->status,
            "from" => $this->from,
            "to" => $this->to,
            "fixable_only" => $this->fixableOnly,
            "allowed_server_ids" => $restrictedIds,
        ];
    }

    public function exportUrl(): string
    {
        $filters = array_filter($this->filters(), fn ($value) => $value !== null && $value !== "" && $value !== false);

        return route("admin.reconciliation.export", $filters);
    }

    public function render()
    {
        $query = app(ReconciliationQuery::class);
        $policy = app(ServerAccessPolicy::class);
        $restrictedIds = $policy->isRestricted(auth()->user()) ? $policy->allowedServerIds(auth()->user()) : null;
        $stats = $query->stats($restrictedIds);
        $latestRun = $stats["latest_run"] ?? null;
        $issues = $query->issues($this->filters(), 15);
        $servers = $policy->allowedServers(auth()->user())
            ->filter(fn ($server) => in_array("wireguard", $server->server_type, true))
            ->values();

        $selectedIssue = $this->selectedIssueId ? ReconciliationIssue::with(["server", "account", "owner"])->find($this->selectedIssueId) : null;
        if ($selectedIssue) {
            app(ServerAccessPolicy::class)->authorize(auth()->user(), (int) $selectedIssue->server_id);
        }

        $issueHistory = $selectedIssue ? $selectedIssue->actions()->with("actor")->limit(30)->get() : collect();
        $changeTargets = $selectedIssue ? $servers->where("id", "!=", $selectedIssue->server_id)->values() : collect();
        $runs = $query->recentRuns(10);
        $activeRun = $runs->first(fn ($run) => ! $run->status->isFinal());
        $latestScans = $latestRun
            ? $latestRun->scans()
                ->when($restrictedIds !== null, fn ($query) => $query->whereIn("server_id", $restrictedIds))
                ->with("server")
                ->orderBy("server_id")
                ->get()
            : collect();
        $confirmIssue = $this->confirmIssueId ? ReconciliationIssue::with("server")->find($this->confirmIssueId) : null;

        return view("livewire.admin.reconciliation-center", [
            "stats" => $stats,
            "issues" => $issues,
            "servers" => $servers,
            "selectedIssue" => $selectedIssue,
            "confirmIssue" => $confirmIssue,
            "activeRun" => $activeRun,
            "latestScans" => $latestScans,
            "issueHistory" => $issueHistory,
            "changeTargets" => $changeTargets,
            "runs" => $runs,
            "issueTypes" => IssueType::options(),
            "severities" => collect(IssueSeverity::cases())->mapWithKeys(fn (IssueSeverity $severity) => [$severity->value => $severity->label()])->all(),
            "issueStatuses" => collect(IssueStatus::cases())->mapWithKeys(fn (IssueStatus $status) => [$status->value => $status->label()])->all(),
            "bulkActions" => $this->bulkAllowedActions(),
            "exportUrl" => $this->exportUrl(),
        ]);
    }

    private function executeAndFlash(int $issueId, RemediationAction $action): void
    {
        $issue = ReconciliationIssue::find($issueId);
        if (! $issue) {
            return;
        }
        $this->runAction($issue, $action);
    }

    private function runAction(ReconciliationIssue $issue, RemediationAction $action): void
    {
        try {
            $result = app(ReconciliationActionService::class)->perform(
                $issue,
                $action,
                auth()->user(),
                false,
                Str::uuid()->toString(),
            );
            $this->flash(($result["ok"] ?? false) ? "success" : "error", (string) ($result["message"] ?? ""));
            $this->selectedIssueId = $issue->id;
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }
    }

    private function flash(string $type, string $message): void
    {
        $this->messageType = $type;
        $this->message = $message;
    }
}

