<?php

namespace App\Jobs;

use App\Services\Reconciliation\Cleanup\CleanupScanner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ScanExpiredServicesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout;
    public int $tries = 1;

    public function __construct(public int $runId, public ?int $actorId = null)
    {
        $this->timeout = (int) config("reconciliation.job.timeout", 900);
    }

    public function handle(CleanupScanner $scanner): void
    {
        $scanner->scan($this->runId, $this->actorId);
    }

    public function failed(Throwable $e): void
    {
        app(\App\Services\Reconciliation\ReconciliationRunService::class)->failRun($this->runId, $e);
    }
}

