<?php

namespace App\Services\Reconciliation;

use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\RunStatus;
use App\Enums\Reconciliation\RunType;
use App\Models\ReconciliationIssue;
use App\Models\ReconciliationRun;
use App\Models\User;

class ReconciliationVerifier
{
    public function __construct(
        private readonly ReconciliationEngine $engine,
        private readonly ReconciliationRunService $runs,
    ) {}

    /** Reconcile one server immediately and return the finished run. */
    public function verifyServer(int $serverId, ?int $actorId = null): ReconciliationRun
    {
        $run = $this->runs->create(RunType::VerifyResults, [$serverId], $actorId, "verification", 1);
        $this->engine->reconcileServer($run->id, $serverId);

        return $run->fresh();
    }

    /** Re-run detection for the issue server and report whether the issue cleared. */
    public function verifyIssue(ReconciliationIssue $issue, ?User $actor = null): array
    {
        $run = $this->verifyServer((int) $issue->server_id, $actor?->id);
        $issue->refresh();

        return [
            "resolved" => $issue->status === IssueStatus::Resolved,
            "status" => $issue->status->value,
            "run_id" => $run->id,
            "run_status" => $run->status instanceof RunStatus ? $run->status->value : (string) $run->status,
        ];
    }
}

