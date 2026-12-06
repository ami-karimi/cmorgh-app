<?php

namespace App\Jobs;

use App\Services\Reconciliation\Cleanup\CleanupProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ProcessCleanupJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout;
    public int $tries = 1;

    public function __construct(
        public int $runId,
        public array $candidateIds,
        public int $actorId,
        public bool $dryRun = false,
        public ?string $requestKey = null,
    ) {
        $this->timeout = (int) config("reconciliation.job.timeout", 900);
    }

    public function handle(CleanupProcessor $processor): void
    {
        $processor->processBatch($this->runId, $this->candidateIds, $this->actorId, $this->dryRun, $this->requestKey);
    }

    public function failed(Throwable $e): void
    {
        app(\App\Services\Reconciliation\ReconciliationRunService::class)->failRun($this->runId, $e);
    }
}

