<?php

namespace App\Livewire\Admin;

use App\Enums\Reconciliation\CleanupReason;
use App\Enums\Reconciliation\CleanupStatus;
use App\Enums\Reconciliation\RunType;
use App\Models\CleanupCandidate;
use App\Models\ReconciliationAction;
use App\Models\ReconciliationRun;
use App\Services\Reconciliation\Cleanup\CleanupProcessor;
use App\Services\Reconciliation\Cleanup\CleanupQuery;
use App\Services\Reconciliation\ReconciliationDispatcher;
use App\Services\Reconciliation\ReconciliationRunService;
use App\Services\Reconciliation\ServerAccessPolicy;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Title("پاکسازی سرویس‌های قدیمی | Expired Services Cleanup")]
#[Layout("layouts.admin")]
class CleanupCenter extends Component
{
    use WithPagination;

    public string $tab = "candidates";
    public string $search = "";
    public ?int $serverId = null;
    public string $reason = "";
    public string $status = "active";
    public string $serviceType = "";
    public string $daysMin = "";
    public string $daysMax = "";
    public string $from = "";
    public string $to = "";

    public array $selected = [];
    public string $bulkAction = "";
    public bool $bulkDryRun = false;
    public bool $bulkConfirm = false;
    public bool $forceReview = false;
    public ?array $bulkResults = null;

    public ?int $selectedCandidateId = null;
    public ?int $confirmCandidateId = null;
    public ?string $confirmActionValue = null;
    public bool $confirmChecked = false;
    public ?string $confirmError = null;
    public string $note = "";

    public ?string $message = null;
    public string $messageType = "success";

    public function updated($property): void
    {
        if (in_array($property, ["search", "serverId", "reason", "status", "serviceType", "daysMin", "daysMax", "from", "to"], true)) {
            $this->resetPage();
            $this->selected = [];
        }

        if (in_array($property, ["bulkAction", "bulkDryRun", "selected"], true)) {
            $this->bulkConfirm = false;
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ["candidates", "runs"], true) ? $tab : "candidates";
    }

    public function resetFilters(): void
    {
        $this->reset(["search", "serverId", "reason", "serviceType", "daysMin", "daysMax", "from", "to", "selected"]);
        $this->status = "active";
        $this->resetPage();
    }

    public function openCandidate(int $id): void
    {
        $candidate = CleanupCandidate::find($id);
        if (! $candidate) {
            return;
        }
        if ($candidate->server_id) {
            app(ServerAccessPolicy::class)->authorize(auth()->user(), (int) $candidate->server_id);
        }
        $this->selectedCandidateId = $id;
        $this->note = (string) $candidate->admin_note;
        $this->confirmCandidateId = null;
        $this->confirmActionValue = null;
        $this->confirmChecked = false;
        $this->confirmError = null;
    }

    public function clearMessage(): void
    {
        $this->message = null;
    }

    public function cancelConfirm(): void
    {
        $this->confirmCandidateId = null;
        $this->confirmActionValue = null;
        $this->confirmChecked = false;
        $this->confirmError = null;
    }

    public function closeDrawer(): void
    {
        $this->selectedCandidateId = null;
        $this->confirmCandidateId = null;
        $this->confirmActionValue = null;
        $this->confirmChecked = false;
        $this->confirmError = null;
    }

    public function runScan(): void
    {
        try {
            $run = app(ReconciliationDispatcher::class)->dispatchCleanupScan(auth()->user(), "panel");
            $this->flash("success", "اسکن کاندیدهای پاکسازی در صف قرار گرفت (Run #{$run->id}).");
            $this->tab = "runs";
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }
    }

    public function requestAction(int $id, string $action): void
    {
        $candidate = CleanupCandidate::find($id);
        if (! $candidate) {
            return;
        }

        try {
            if ($candidate->server_id) {
                app(ServerAccessPolicy::class)->authorize(auth()->user(), (int) $candidate->server_id);
            }

            if ($action === "approve") {
                if ($candidate->requires_review && ! $this->forceReview) {
                    $this->flash("error", "این مورد نیازمند بررسی مدیریتی است؛ ابتدا گزینه تأیید بررسی را فعال کنید.");

                    return;
                }
                $result = app(CleanupProcessor::class)->approve([$id], auth()->user(), $this->forceReview);
                $this->flash(($result["results"][0]["ok"] ?? false) ? "success" : "error", (string) ($result["results"][0]["message"] ?? ""));

                return;
            }

            if ($action === "ignore") {
                $result = app(CleanupProcessor::class)->ignore($id, auth()->user());
                $this->flash($result["ok"] ? "success" : "error", $result["message"]);

                return;
            }

            if ($action === "restore") {
                $result = app(CleanupProcessor::class)->restore($id, auth()->user());
                $this->flash($result["ok"] ? "success" : "error", $result["message"]);

                return;
            }

            if ($action === "revalidate") {
                $result = app(CleanupProcessor::class)->revalidate($id, auth()->user());
                $this->flash($result["ok"] ? "success" : "warning", $result["message"]);

                return;
            }

            if ($action === "process") {
                if ($candidate->status !== CleanupStatus::Approved) {
                    $this->flash("error", "برای پاکسازی، ابتدا کاندید را تأیید کنید.");

                    return;
                }
                $this->confirmCandidateId = $id;
                $this->confirmActionValue = "process";
                $this->confirmChecked = true;
                $this->confirmError = null;
            }
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }
    }

    public function executeConfirmedAction(): void
    {
        \Illuminate\Support\Facades\Log::info("Cleanup confirm requested", [
            "candidate_id" => $this->confirmCandidateId,
            "action" => $this->confirmActionValue,
            "checked" => $this->confirmChecked,
        ]);

        if (! $this->confirmChecked) {
            $this->confirmError = "برای اجرا، ابتدا تیک تأیید را بزنید.";

            return;
        }
        $this->confirmError = null;

        if (! $this->confirmCandidateId || $this->confirmActionValue !== "process") {
            $this->flash("error", "درخواست معتبر نیست.");

            return;
        }

        try {
            $run = app(ReconciliationDispatcher::class)->dispatchCleanupProcessing(
                [$this->confirmCandidateId],
                auth()->user(),
                false,
                Str::uuid()->toString(),
            );
            $this->flash("success", "پاکسازی در صف قرار گرفت (Run #{$run->id}).");
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }

        $this->confirmCandidateId = null;
        $this->confirmActionValue = null;
        $this->confirmChecked = false;
        $this->confirmError = null;
    }

    /** Kept for cached pages opened before the method rename. */
    public function confirmAction(): void
    {
        $this->executeConfirmedAction();
    }

    public function saveNote(): void
    {
        if (! $this->selectedCandidateId) {
            return;
        }

        try {
            $result = app(CleanupProcessor::class)->addNote($this->selectedCandidateId, $this->note, auth()->user());
            $this->flash($result["ok"] ? "success" : "error", $result["message"]);
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }
    }

    public function selectAllVisible(): void
    {
        $candidates = app(CleanupQuery::class)->candidates($this->filters(), 15);
        $this->selected = collect($candidates->items())->pluck("id")->map(fn ($id) => (int) $id)->all();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->bulkResults = null;
        $this->bulkConfirm = false;
    }

    public function runBulk(): void
    {
        $ids = array_values(array_map("intval", $this->selected));
        if ($ids === [] || $this->bulkAction === "") {
            $this->flash("error", "عملیات یا موارد انتخاب‌شده معتبر نیست.");

            return;
        }

        if ($this->bulkAction === "process" && ! $this->bulkDryRun && ! $this->bulkConfirm) {
            $this->bulkConfirm = true;
            $this->flash("warning", "پاکسازی گروهی حساس است. خلاصه را بررسی و اجرای نهایی را تأیید کنید.");

            return;
        }

        $items = CleanupCandidate::whereIn("id", $ids)->get();
        $results = [];

        try {
            if ($this->bulkAction === "approve") {
                $result = app(CleanupProcessor::class)->approve($ids, auth()->user(), $this->forceReview);
                $results = $result["results"];
            } elseif ($this->bulkAction === "ignore") {
                foreach ($items as $item) {
                    $result = app(CleanupProcessor::class)->ignore((int) $item->id, auth()->user());
                    $results[] = ["id" => $item->id, "ok" => (bool) ($result["ok"] ?? false), "message" => (string) ($result["message"] ?? "")];
                }
            } elseif ($this->bulkAction === "restore") {
                foreach ($items as $item) {
                    $result = app(CleanupProcessor::class)->restore((int) $item->id, auth()->user());
                    $results[] = ["id" => $item->id, "ok" => $result["ok"], "message" => $result["message"]];
                }
            } elseif ($this->bulkAction === "revalidate") {
                foreach ($items as $item) {
                    $result = app(CleanupProcessor::class)->revalidate((int) $item->id, auth()->user());
                    $results[] = ["id" => $item->id, "ok" => $result["ok"], "message" => $result["message"]];
                }
            } elseif ($this->bulkAction === "process") {
                if (! $this->bulkDryRun && $items->contains(fn ($item) => $item->status !== CleanupStatus::Approved)) {
                    $this->flash("error", "همه موارد انتخاب‌شده باید ابتدا تأیید شده باشند.");
                    $this->bulkConfirm = false;

                    return;
                }

                if ($this->bulkDryRun) {
                    $runs = app(ReconciliationRunService::class);
                    $run = $runs->create(RunType::CleanupProcess, [], auth()->id(), "panel-dry-run", count($ids));
                    $runs->markRunning($run);
                    $result = app(CleanupProcessor::class)->processBatch($run->id, $ids, (int) auth()->id(), true);
                    $results = array_map(fn ($row) => [
                        "id" => $row["id"] ?? null,
                        "ok" => (bool) ($row["ok"] ?? false),
                        "message" => (string) ($row["message"] ?? ""),
                    ], $result["results"]);
                } else {
                    $run = app(ReconciliationDispatcher::class)->dispatchCleanupProcessing(
                        $ids,
                        auth()->user(),
                        false,
                        Str::uuid()->toString(),
                    );
                    $this->flash("success", "پاکسازی گروهی در صف قرار گرفت (Run #{$run->id}). نتیجه هر مورد در همین جدول به‌روزرسانی می‌شود.");
                }
            }
        } catch (Throwable $e) {
            $this->flash("error", $e->getMessage());
        }

        if ($results !== []) {
            $ok = collect($results)->filter(fn ($row) => (bool) ($row["ok"] ?? false))->count();
            $this->bulkResults = ["items" => $results, "ok" => $ok, "failed" => count($results) - $ok];
            $this->flash($ok === count($results) ? "success" : "warning", "{$ok} مورد موفق و " . (count($results) - $ok) . " مورد ناموفق/ردشده.");
        }

        $this->bulkConfirm = false;
    }

    public function filters(): array
    {
        $policy = app(ServerAccessPolicy::class);
        $restrictedIds = $policy->isRestricted(auth()->user()) ? $policy->allowedServerIds(auth()->user()) : null;

        return [
            "user" => $this->search,
            "server_id" => $this->serverId,
            "reason" => $this->reason,
            "status" => $this->status,
            "service_type" => $this->serviceType,
            "days_min" => $this->daysMin,
            "days_max" => $this->daysMax,
            "from" => $this->from,
            "to" => $this->to,
            "allowed_server_ids" => $restrictedIds,
        ];
    }

    public function exportUrl(): string
    {
        $filters = array_filter($this->filters(), fn ($value) => $value !== null && $value !== "" && $value !== false);

        return route("admin.cleanup.export", $filters);
    }

    public function render()
    {
        $query = app(CleanupQuery::class);
        $policy = app(ServerAccessPolicy::class);
        $restrictedIds = $policy->isRestricted(auth()->user()) ? $policy->allowedServerIds(auth()->user()) : null;
        $stats = $query->stats($restrictedIds);
        $candidates = $query->candidates($this->filters(), 15);
        $servers = $policy->allowedServers(auth()->user())
            ->filter(fn ($server) => in_array("wireguard", $server->server_type, true))
            ->values();

        $selectedCandidate = $this->selectedCandidateId
            ? CleanupCandidate::with(["account", "user", "server", "wireguardUser"])->find($this->selectedCandidateId)
            : null;

        if ($selectedCandidate?->server_id) {
            app(ServerAccessPolicy::class)->authorize(auth()->user(), (int) $selectedCandidate->server_id);
        }

        $candidateHistory = $selectedCandidate
            ? ReconciliationAction::where("cleanup_candidate_id", $selectedCandidate->id)->with("actor")->latest("id")->limit(30)->get()
            : collect();

        $runs = ReconciliationRun::query()->latest("id")->limit(12)->get();
        $activeRun = $runs->first(fn ($run) => ! $run->status->isFinal());
        $confirmCandidate = $this->confirmCandidateId ? CleanupCandidate::with("account")->find($this->confirmCandidateId) : null;

        return view("livewire.admin.cleanup-center", [
            "stats" => $stats,
            "candidates" => $candidates,
            "servers" => $servers,
            "selectedCandidate" => $selectedCandidate,
            "confirmCandidate" => $confirmCandidate,
            "activeRun" => $activeRun,
            "candidateHistory" => $candidateHistory,
            "runs" => $runs,
            "reasons" => CleanupReason::options(),
            "statuses" => collect(CleanupStatus::cases())->mapWithKeys(fn (CleanupStatus $status) => [$status->value => $status->label()])->all(),
            "exportUrl" => $this->exportUrl(),
        ]);
    }

    private function flash(string $type, string $message): void
    {
        $this->messageType = $type;
        $this->message = $message;
    }
}

