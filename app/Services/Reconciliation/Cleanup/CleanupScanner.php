<?php

namespace App\Services\Reconciliation\Cleanup;

use App\Enums\Reconciliation\CleanupStatus;
use App\Enums\Reconciliation\RunStatus;
use App\Models\Accounts;
use App\Models\CleanupCandidate;
use App\Models\ReconciliationRun;
use App\Support\Reconciliation\CleanupEligibility;
use Carbon\Carbon;
use Throwable;

class CleanupScanner
{
    public function __construct(
        private readonly CleanupEligibilityEvaluator $evaluator,
        private readonly \App\Services\Reconciliation\ReconciliationRunService $runs,
    ) {}

    /** @return array<string, int> */
    public function scan(int $runId, ?int $actorId = null): array
    {
        $run = ReconciliationRun::findOrFail($runId);
        $this->runs->markRunning($run);

        $stats = [
            "accounts_scanned" => 0,
            "candidates_found" => 0,
            "candidates_created" => 0,
            "candidates_updated" => 0,
            "candidates_cleared" => 0,
            "requires_review" => 0,
        ];

        try {
            $protocols = (array) config("reconciliation.cleanup.protocols", ["wireguard"]);
            $query = Accounts::query()
                ->whereIn("service_group", $protocols)
                ->whereNull("archived_at")
                ->whereNull("deleted_at");

            $total = (clone $query)->count();
            $this->runs->setTotalItems($runId, max(1, $total));

            $query->orderBy("id")->chunkById(200, function ($accounts) use ($runId, &$stats) {
                foreach ($accounts as $account) {
                    $eligibility = $this->evaluator->evaluate($account);
                    $this->syncCandidates($account, $eligibility, $runId, $stats);
                    $stats["accounts_scanned"]++;
                }

                $this->runs->advanceItems($runId, $accounts->count());
            });

            $this->runs->finishSingleRun($runId, RunStatus::Completed, $stats);

            return $stats;
        } catch (Throwable $e) {
            $this->runs->finishSingleRun($runId, RunStatus::Failed, $stats, $e->getMessage());
            throw $e;
        }
    }

    private function safeDate(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array<string, int> $stats */
    private function syncCandidates(Accounts $account, ?CleanupEligibility $eligibility, int $runId, array &$stats): void
    {
        $activeStatuses = [
            CleanupStatus::Pending->value,
            CleanupStatus::Approved->value,
            CleanupStatus::RequiresReview->value,
        ];

        if (! $eligibility || ! $eligibility->eligible) {
            $cleared = CleanupCandidate::query()
                ->where("account_id", $account->id)
                ->whereIn("status", $activeStatuses)
                ->get();

            foreach ($cleared as $candidate) {
                $candidate->forceFill([
                    "status" => CleanupStatus::Ignored,
                    "ignored_at" => now(),
                    "ignored_by" => null,
                    "ignore_reason" => "NO_LONGER_ELIGIBLE",
                    "last_checked_at" => now(),
                    "last_run_id" => $runId,
                    "admin_note" => $candidate->admin_note ?: "در بازبینی خودکار دیگر واجد شرایط پاکسازی نبود.",
                ])->save();
            }

            $stats["candidates_cleared"] += $cleared->count();

            return;
        }

        $reason = $eligibility->reason;
        $existing = CleanupCandidate::where("account_id", $account->id)->where("reason", $reason->value)->first();
        $ownerId = $account->users()->value("users.id");

        $attributes = [
            "user_id" => $ownerId,
            "server_id" => $eligibility->evidence["server_id"] ?? null,
            "wireguard_user_id" => $eligibility->evidence["wireguard_user_ids"][0] ?? null,
            "service_type" => $account->service_group,
            "confidence" => $eligibility->confidence,
            "requires_review" => $eligibility->requiresReviewFlag(),
            "eligibility" => [
                "reason" => $reason->value,
                "confidence" => $eligibility->confidence,
                "note" => $eligibility->note,
            ],
            "evidence" => $eligibility->evidence + ["note" => $eligibility->note],
            "expire_date" => $this->safeDate($account->expire_date),
            "exhausted_at" => $this->safeDate($account->quota_exhausted_at),
            "disabled_at" => $this->safeDate($account->disabled_at),
            "anchor_at" => $eligibility->anchorAt,
            "days_past" => $eligibility->daysPast,
            "last_checked_at" => now(),
            "last_run_id" => $runId,
            "last_renewal_at" => $eligibility->lastRenewalAt,
            "last_renewal_source" => $eligibility->lastRenewalSource,
            "peer_status" => $eligibility->peerStatus,
            "peer_public_key" => $eligibility->peerPublicKey,
            "peer_ip" => $eligibility->peerIp,
        ];

        if (! $existing) {
            $attributes["status"] = $eligibility->requiresReviewFlag() ? CleanupStatus::RequiresReview : CleanupStatus::Pending;
            $attributes["detected_at"] = now();
            $attributes["detected_run_id"] = $runId;
            CleanupCandidate::create($attributes + ["account_id" => $account->id, "reason" => $reason]);

            $stats["candidates_created"]++;
            $stats["candidates_found"]++;
            if ($eligibility->requiresReviewFlag()) {
                $stats["requires_review"]++;
            }
        } else {
            // Completed / ignored / processing rows keep their state; we only
            // record that they were seen again by the scanner.
            if (in_array($existing->status, [CleanupStatus::Completed, CleanupStatus::Ignored, CleanupStatus::Processing], true)) {
                if ($existing->status === CleanupStatus::Processing && $existing->updated_at?->lt(now()->subMinutes(30))) {
                    // A worker died while processing; return it to the approved queue.
                    $existing->forceFill([
                        "status" => CleanupStatus::Approved,
                        "last_checked_at" => now(),
                        "last_run_id" => $runId,
                    ])->save();
                } else {
                    $existing->forceFill(["last_checked_at" => now(), "last_run_id" => $runId])->save();
                }
            } else {
                if (in_array($existing->status, [CleanupStatus::Pending, CleanupStatus::RequiresReview, CleanupStatus::Failed], true)) {
                    $attributes["status"] = $eligibility->requiresReviewFlag() ? CleanupStatus::RequiresReview : CleanupStatus::Pending;
                }
                $existing->fill($attributes)->save();
            }

            $stats["candidates_updated"]++;
            $stats["candidates_found"]++;
            if ($eligibility->requiresReviewFlag()) {
                $stats["requires_review"]++;
            }
        }

        // One account should not remain queued under a stale reason.
        CleanupCandidate::query()
            ->where("account_id", $account->id)
            ->where("reason", "!=", $reason->value)
            ->whereIn("status", $activeStatuses)
            ->get()
            ->each(function (CleanupCandidate $candidate) {
                $candidate->forceFill([
                    "status" => CleanupStatus::Ignored,
                    "ignored_at" => now(),
                    "ignore_reason" => "REASON_CHANGED",
                    "last_checked_at" => now(),
                ])->save();
            });
    }
}

