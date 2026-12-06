<?php

namespace App\Services\Reconciliation;

use App\Enums\Reconciliation\IssueSeverity;
use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\IssueType;
use App\Enums\Reconciliation\RunStatus;
use App\Enums\Reconciliation\RunType;
use App\Enums\Reconciliation\ServerScanStatus;
use App\Models\ReconciliationIssue;
use App\Models\ReconciliationRun;
use App\Models\WireGuardUsers;
use Carbon\Carbon;

class ReconciliationQuery
{
    public function stats(?array $serverIds = null): array
    {
        $unresolved = ReconciliationIssue::query()->unresolved();
        if ($serverIds !== null) {
            $unresolved->whereIn("server_id", $serverIds);
        }
        $fixableTypes = collect(IssueType::cases())->filter(fn (IssueType $type) => $type->isFixable())->map(fn (IssueType $type) => $type->value)->all();

        $latestRun = ReconciliationRun::query()
            ->where("type", RunType::ServerReconciliation->value)
            ->whereIn("status", [RunStatus::Completed->value, RunStatus::Partial->value, RunStatus::Failed->value])
            ->latest("id")
            ->first();

        $scans = $latestRun ? $latestRun->scans()->get() : collect();
        if ($serverIds !== null) {
            $scans = $scans->whereIn("server_id", $serverIds)->values();
        }

        // Keep the last known peer count even when the newest probe failed.
        $latestOkScanIds = \App\Models\ReconciliationServerScan::query()
            ->where("status", "ok")
            ->whereIn("id", function ($query) use ($serverIds) {
                $query->selectRaw("MAX(id)")
                    ->from("reconciliation_server_scans")
                    ->where("status", "ok")
                    ->when($serverIds !== null, fn ($inner) => $inner->whereIn("server_id", $serverIds))
                    ->groupBy("server_id");
            })
            ->pluck("peers_count");

        $dbPeerQuery = WireGuardUsers::query();
        if ($serverIds !== null) {
            $dbPeerQuery->whereIn("server_id", $serverIds);
        }

        return [
            "servers_checked" => $scans->count(),
            "servers_failed" => $scans->where("status", ServerScanStatus::Failed)->count(),
            "db_peers" => $dbPeerQuery->count(),
            "server_peers" => (int) $latestOkScanIds->sum(),
            "total_issues" => (clone $unresolved)->count(),
            "critical_issues" => (clone $unresolved)->where("severity", IssueSeverity::Critical->value)->count(),
            "needs_review" => (clone $unresolved)->where(function ($query) {
                $query->where("review_flag", true)->orWhere("status", IssueStatus::Acknowledged->value);
            })->count(),
            "auto_fixable" => (clone $unresolved)->whereIn("issue_type", $fixableTypes)->count(),
            "last_checked_at" => $latestRun?->finished_at,
            "latest_run" => $latestRun,
            "ignored_issues" => ReconciliationIssue::where("status", IssueStatus::Ignored->value)->count(),
            "resolved_issues" => ReconciliationIssue::where("status", IssueStatus::Resolved->value)->count(),
        ];
    }

    public function issues(array $filters = [], int $perPage = 20)
    {
        return $this->issueQuery($filters)
            ->with(["server", "account", "owner"])
            ->orderByRaw("CASE severity WHEN ? THEN 0 WHEN ? THEN 1 ELSE 2 END", [
                IssueSeverity::Critical->value,
                IssueSeverity::Warning->value,
            ])
            ->orderByDesc("last_detected_at")
            ->paginate($perPage)
            ->withQueryString();
    }

    public function issueQuery(array $filters = [])
    {
        $query = ReconciliationIssue::query();

        if (! empty($filters["server_id"])) {
            $query->where("server_id", (int) $filters["server_id"]);
        }
        if (! empty($filters["allowed_server_ids"])) {
            $query->whereIn("server_id", $filters["allowed_server_ids"]);
        }
        if (! empty($filters["issue_type"])) {
            $query->where("issue_type", $filters["issue_type"]);
        }
        if (! empty($filters["severity"])) {
            $query->where("severity", $filters["severity"]);
        }
        if (! empty($filters["protocol"])) {
            $query->where("protocol", $filters["protocol"]);
        }

        $status = $filters["status"] ?? "unresolved";
        if ($status === "unresolved" || $status === "") {
            $query->unresolved();
        } elseif ($status !== "all") {
            $query->where("status", $status);
        }

        if (! empty($filters["user"])) {
            $term = trim((string) $filters["user"]);
            $query->where(function ($inner) use ($term) {
                $inner->whereHas("owner", function ($owner) use ($term) {
                    $owner->where("name", "like", "%{$term}%")
                        ->orWhere("phone", "like", "%{$term}%")
                        ->orWhere("email", "like", "%{$term}%");
                })->orWhereHas("account", function ($account) use ($term) {
                    $account->where("username", "like", "%{$term}%");
                })->orWhere("peer_public_key", "like", "%{$term}%")
                    ->orWhere("peer_ip", "like", "%{$term}%")
                    ->orWhere("title", "like", "%{$term}%");
            });
        }

        if (! empty($filters["unresolved_only"])) {
            $query->unresolved();
        }

        if (! empty($filters["fixable_only"])) {
            $fixable = collect(IssueType::cases())->filter(fn (IssueType $type) => $type->isFixable())->map(fn (IssueType $type) => $type->value)->all();
            $query->whereIn("issue_type", $fixable);
        }

        if (! empty($filters["from"])) {
            $query->where("last_detected_at", ">=", Carbon::parse($filters["from"])->startOfDay());
        }
        if (! empty($filters["to"])) {
            $query->where("last_detected_at", "<=", Carbon::parse($filters["to"])->endOfDay());
        }

        return $query;
    }

    public function fixableTypes(): array
    {
        return array_values(array_filter(IssueType::cases(), fn (IssueType $type) => $type->isFixable()));
    }

    public function recentRuns(int $limit = 12)
    {
        return ReconciliationRun::query()->latest("id")->limit($limit)->get();
    }
}

