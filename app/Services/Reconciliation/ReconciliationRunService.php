<?php

namespace App\Services\Reconciliation;

use App\Enums\Reconciliation\RunStatus;
use App\Enums\Reconciliation\RunType;
use App\Models\ReconciliationRun;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconciliationRunService
{
    /** @param array<int, int> $serverIds */
    public function create(RunType $type, array $serverIds, ?int $actorId, string $trigger = "manual", int $totalItems = 0): ReconciliationRun
    {
        return ReconciliationRun::create([
            "type" => $type,
            "status" => RunStatus::Pending,
            "trigger" => $trigger,
            "server_ids" => array_values($serverIds),
            "initiated_by" => $actorId,
            "total_servers" => count($serverIds),
            "processed_servers" => 0,
            "total_items" => $totalItems ?: count($serverIds),
            "processed_items" => 0,
            "progress" => 0,
            "stats" => [],
            "errors" => [],
        ]);
    }

    public function markRunning(ReconciliationRun $run): void
    {
        DB::transaction(function () use ($run) {
            $fresh = ReconciliationRun::lockForUpdate()->find($run->id);
            if (! $fresh) {
                return;
            }
            if ($fresh->status === RunStatus::Pending) {
                $fresh->status = RunStatus::Running;
            }
            if (! $fresh->started_at) {
                $fresh->started_at = now();
            }
            $fresh->save();
        });
    }

    public function setTotalItems(int $runId, int $total): void
    {
        ReconciliationRun::whereKey($runId)->update(["total_items" => max(1, $total)]);
    }

    public function advanceItems(int $runId, int $count = 1): void
    {
        if ($count <= 0) {
            return;
        }

        DB::transaction(function () use ($runId, $count) {
            $run = ReconciliationRun::lockForUpdate()->find($runId);
            if (! $run || $run->status->isFinal()) {
                return;
            }
            $run->processed_items = min($run->total_items ?: PHP_INT_MAX, $run->processed_items + $count);
            $run->progress = $this->progress($run);
            $run->save();
        });
    }

    /** @param array<string, int|float> $stats */
    public function completeServer(int $runId, bool $ok, array $stats = [], ?string $error = null): void
    {
        DB::transaction(function () use ($runId, $ok, $stats, $error) {
            $run = ReconciliationRun::lockForUpdate()->find($runId);
            if (! $run || $run->status->isFinal()) {
                return;
            }

            $run->processed_servers = min($run->total_servers ?: PHP_INT_MAX, $run->processed_servers + 1);
            $run->processed_items = min($run->total_items ?: PHP_INT_MAX, $run->processed_items + 1);

            $runStats = $run->stats ?? [];
            $runStats["servers_ok"] = (int) ($runStats["servers_ok"] ?? 0) + ($ok ? 1 : 0);
            $runStats["servers_failed"] = (int) ($runStats["servers_failed"] ?? 0) + ($ok ? 0 : 1);
            foreach ($stats as $key => $value) {
                $runStats[$key] = (int) ($runStats[$key] ?? 0) + (int) $value;
            }
            $run->stats = $runStats;

            if ($error) {
                $errors = $run->errors ?? [];
                $errors[] = ["message" => $error, "at" => now()->toDateTimeString()];
                $run->errors = array_slice($errors, -50);
            }

            $run->progress = $this->progress($run);

            if ($run->processed_servers >= max(1, $run->total_servers)) {
                $this->finalizeLocked($run);
            }

            $run->save();
        });
    }

    /** @param array<string, mixed> $errorPayload */
    public function recordError(int $runId, array $errorPayload): void
    {
        DB::transaction(function () use ($runId, $errorPayload) {
            $run = ReconciliationRun::lockForUpdate()->find($runId);
            if (! $run) {
                return;
            }
            $errors = $run->errors ?? [];
            $errors[] = $errorPayload + ["at" => now()->toDateTimeString()];
            $run->errors = array_slice($errors, -50);
            $run->save();
        });
    }

    /** @param array<string, int|float> $stats */
    public function finishSingleRun(int $runId, RunStatus $status, array $stats = [], ?string $error = null): void
    {
        DB::transaction(function () use ($runId, $status, $stats, $error) {
            $run = ReconciliationRun::lockForUpdate()->find($runId);
            if (! $run) {
                return;
            }

            $run->stats = array_merge($run->stats ?? [], $stats);
            if ($error) {
                $errors = $run->errors ?? [];
                $errors[] = ["message" => $error, "at" => now()->toDateTimeString()];
                $run->errors = array_slice($errors, -50);
            }
            $run->status = $status;
            $run->progress = 100;
            $run->processed_items = $run->total_items ?: 1;
            $run->finished_at = now();
            $run->duration_ms = $run->started_at ? (int) $run->started_at->diffInMilliseconds(now()) : null;
            $run->save();
        });
    }

    public function failRun(int $runId, Throwable|string $error): void
    {
        $message = $error instanceof Throwable ? $error->getMessage() : $error;
        $this->finishSingleRun($runId, RunStatus::Failed, ["servers_failed" => 1], $message);
    }

    /** Detect runs that never finished because a worker died. */
    public function markStaleRuns(): int
    {
        $cutoff = now()->subMinutes((int) config("reconciliation.stale_run_minutes", 30));

        return ReconciliationRun::query()
            ->whereIn("status", [RunStatus::Pending->value, RunStatus::Running->value])
            ->where("created_at", "<", $cutoff)
            ->update([
                "status" => RunStatus::Failed->value,
                "finished_at" => now(),
                "progress" => 100,
                "updated_at" => now(),
            ]);
    }

    private function progress(ReconciliationRun $run): int
    {
        if ($run->status === RunStatus::Completed) {
            return 100;
        }

        $total = (int) ($run->total_items ?: $run->total_servers);
        if ($total <= 0) {
            return $run->status === RunStatus::Running ? 5 : 0;
        }

        $done = (int) ($run->total_items ? $run->processed_items : $run->processed_servers);

        return (int) min(99, max(0, round(($done / $total) * 100)));
    }

    private function finalizeLocked(ReconciliationRun $run): void
    {
        $scans = $run->scans()->get();
        $failed = $scans->filter(fn ($scan) => $scan->status->value === "failed")->count();
        $ok = $scans->count() - $failed;

        $run->status = match (true) {
            $ok === 0 && $failed > 0 => RunStatus::Failed,
            $failed > 0 => RunStatus::Partial,
            default => RunStatus::Completed,
        };
        $run->progress = 100;
        $run->finished_at = now();
        $run->duration_ms = $run->started_at ? (int) $run->started_at->diffInMilliseconds(now()) : null;
    }
}

