<?php

namespace App\Services\Reconciliation\Cleanup;

use App\Enums\Reconciliation\CleanupReason;
use App\Enums\Reconciliation\CleanupStatus;
use App\Enums\Reconciliation\RunType;
use App\Models\CleanupCandidate;
use App\Models\ReconciliationRun;
use Carbon\Carbon;

class CleanupQuery
{
    public function stats(?array $serverIds = null): array
    {
        $now = now();
        $expiredCutoff = $now->copy()->subDays((int) config("reconciliation.cleanup.thresholds.expired_days", 30));
        $quotaCutoff = $now->copy()->subDays((int) config("reconciliation.cleanup.thresholds.quota_days", 30));

        $active = CleanupCandidate::query()->whereIn("status", [
            CleanupStatus::Pending->value,
            CleanupStatus::Approved->value,
            CleanupStatus::RequiresReview->value,
            CleanupStatus::Processing->value,
        ]);
        if ($serverIds !== null) {
            $active->whereIn("server_id", $serverIds);
        }

        return [
            "total_candidates" => (clone $active)->count(),
            "expired_over_30" => (clone $active)->where("reason", CleanupReason::ExpiredNotRenewed->value)->where("anchor_at", "<=", $expiredCutoff)->count(),
            "quota_over_30" => (clone $active)->where("reason", CleanupReason::QuotaExhaustedNotRenewed->value)->where("anchor_at", "<=", $quotaCutoff)->count(),
            "requires_review" => (clone $active)->where("status", CleanupStatus::RequiresReview->value)->count(),
            "completed" => $this->scopedCount(CleanupStatus::Completed, $serverIds),
            "failed" => $this->scopedCount(CleanupStatus::Failed, $serverIds),
            "ignored" => $this->scopedCount(CleanupStatus::Ignored, $serverIds),
            "last_scan" => ReconciliationRun::query()->where("type", RunType::ExpiredScan->value)->latest("id")->first(),
        ];
    }

    private function scopedCount(CleanupStatus $status, ?array $serverIds): int
    {
        $query = CleanupCandidate::query()->where("status", $status->value);
        if ($serverIds !== null) {
            $query->whereIn("server_id", $serverIds);
        }

        return $query->count();
    }

    public function candidates(array $filters = [], int $perPage = 20)
    {
        return $this->candidateQuery($filters)
            ->with(["account", "user", "server"])
            ->orderByDesc("requires_review")
            ->orderByDesc("days_past")
            ->orderByDesc("id")
            ->paginate($perPage)
            ->withQueryString();
    }

    public function candidateQuery(array $filters = [])
    {
        $query = CleanupCandidate::query();

        if (! empty($filters["server_id"])) {
            $query->where("server_id", (int) $filters["server_id"]);
        }
        if (! empty($filters["allowed_server_ids"])) {
            $query->whereIn("server_id", $filters["allowed_server_ids"]);
        }
        if (! empty($filters["reason"])) {
            $query->where("reason", $filters["reason"]);
        }
        if (! empty($filters["status"]) && $filters["status"] !== "all") {
            if ($filters["status"] === "active") {
                $query->whereIn("status", [
                    CleanupStatus::Pending->value,
                    CleanupStatus::Approved->value,
                    CleanupStatus::RequiresReview->value,
                    CleanupStatus::Processing->value,
                ]);
            } else {
                $query->where("status", $filters["status"]);
            }
        }
        if (! empty($filters["service_type"])) {
            $query->where("service_type", $filters["service_type"]);
        }
        if (isset($filters["days_min"]) && $filters["days_min"] !== "") {
            $query->where("days_past", ">=", (int) $filters["days_min"]);
        }
        if (isset($filters["days_max"]) && $filters["days_max"] !== "") {
            $query->where("days_past", "<=", (int) $filters["days_max"]);
        }
        if (! empty($filters["user"])) {
            $term = trim((string) $filters["user"]);
            $query->where(function ($inner) use ($term) {
                $inner->whereHas("user", function ($user) use ($term) {
                    $user->where("name", "like", "%{$term}%")
                        ->orWhere("phone", "like", "%{$term}%")
                        ->orWhere("email", "like", "%{$term}%");
                })->orWhereHas("account", function ($account) use ($term) {
                    $account->where("username", "like", "%{$term}%");
                });
            });
        }
        if (! empty($filters["from"])) {
            $query->where("detected_at", ">=", Carbon::parse($filters["from"])->startOfDay());
        }
        if (! empty($filters["to"])) {
            $query->where("detected_at", "<=", Carbon::parse($filters["to"])->endOfDay());
        }

        return $query;
    }
}

