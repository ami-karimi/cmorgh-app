<?php

namespace App\Services\Reconciliation;

use App\Enums\Reconciliation\RunType;
use App\Jobs\ProcessCleanupJob;
use App\Jobs\RunServerReconciliationJob;
use App\Jobs\ScanExpiredServicesJob;
use App\Models\Nas;
use App\Models\ReconciliationRun;
use App\Models\User;
use InvalidArgumentException;

class ReconciliationDispatcher
{
    public function __construct(
        private readonly ReconciliationRunService $runs,
        private readonly ServerAccessPolicy $access,
    ) {}

    /** Queue a reconciliation run for one server or every allowed WireGuard server. */
    public function dispatchServers(?int $serverId, User $actor, string $trigger = "manual"): ReconciliationRun
    {
        $allowed = $this->access->allowedServerIds($actor);

        $query = Nas::query()->whereIn("id", $allowed)->supportsProtocol("wireguard")->orderBy("name");
        if ($serverId !== null) {
            if (! in_array($serverId, $allowed, true)) {
                abort(403, "شما مجوز بررسی این سرور را ندارید.");
            }
            $query->whereKey($serverId);
        } else {
            $query->where("is_enabled", true);
        }

        $servers = $query->get();

        if ($servers->isEmpty()) {
            throw new InvalidArgumentException("هیچ سرور وایرگارد مجاز و فعالی برای بررسی یافت نشد.");
        }

        $run = $this->runs->create(
            RunType::ServerReconciliation,
            $servers->pluck("id")->map(fn ($id) => (int) $id)->all(),
            $actor->id,
            $trigger,
            $servers->count(),
        );

        $this->runs->markRunning($run);

        foreach ($servers as $server) {
            RunServerReconciliationJob::dispatch($run->id, (int) $server->id)
                ->onQueue((string) config("reconciliation.queue", "default"));
        }

        return $run;
    }

    public function dispatchCleanupScan(User $actor, string $trigger = "manual"): ReconciliationRun
    {
        $run = $this->runs->create(RunType::ExpiredScan, [], $actor->id, $trigger, 1);
        $this->runs->markRunning($run);

        ScanExpiredServicesJob::dispatch($run->id, $actor->id)
            ->onQueue((string) config("reconciliation.queue", "default"));

        return $run;
    }

    /** @param array<int, int> $candidateIds */
    public function dispatchCleanupProcessing(array $candidateIds, User $actor, bool $dryRun = false, ?string $requestKey = null): ReconciliationRun
    {
        if ($candidateIds === []) {
            throw new InvalidArgumentException("هیچ کاندیدایی انتخاب نشده است.");
        }

        $run = $this->runs->create(RunType::CleanupProcess, [], $actor->id, "manual", count($candidateIds));
        $this->runs->markRunning($run);

        ProcessCleanupJob::dispatch($run->id, array_values($candidateIds), $actor->id, $dryRun, $requestKey)
            ->onQueue((string) config("reconciliation.queue", "default"));

        return $run;
    }
}

