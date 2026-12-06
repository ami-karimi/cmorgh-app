<?php

namespace App\Jobs;

use App\Services\Reconciliation\ReconciliationEngine;
use App\Services\Reconciliation\ReconciliationRunService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RunServerReconciliationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout;
    public int $tries = 1;

    public function __construct(public int $runId, public int $serverId)
    {
        $this->timeout = (int) config("reconciliation.job.timeout", 900);
    }

    public function handle(ReconciliationEngine $engine): void
    {
        $slotKey = "reconciliation:server-slots";
        $slots = (int) \Illuminate\Support\Facades\Cache::increment($slotKey);
        \Illuminate\Support\Facades\Cache::put($slotKey, $slots, now()->addSeconds(1800));

        if ($slots > (int) config("reconciliation.concurrency.servers", 3)) {
            \Illuminate\Support\Facades\Cache::decrement($slotKey);
            $this->release(15);

            return;
        }

        try {
            $engine->reconcileServer($this->runId, $this->serverId);
        } catch (Throwable $e) {
            app(ReconciliationRunService::class)->recordError($this->runId, [
                "server_id" => $this->serverId,
                "message" => $e->getMessage(),
            ]);
            app(ReconciliationRunService::class)->completeServer($this->runId, false, [], $e->getMessage());
            throw $e;
        } finally {
            \Illuminate\Support\Facades\Cache::decrement($slotKey);
        }
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping("reconciliation-server-{$this->serverId}"))->expireAfter(600)];
    }

    public function failed(Throwable $e): void
    {
        app(ReconciliationRunService::class)->completeServer($this->runId, false, [], $e->getMessage());
    }
}

