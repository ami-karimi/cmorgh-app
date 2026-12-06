<?php

namespace App\Jobs;

use App\Services\Reconciliation\ReconciliationVerifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class VerifyReconciliationResultJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout;
    public int $tries = 1;

    public function __construct(public int $serverId, public ?int $actorId = null)
    {
        $this->timeout = (int) config("reconciliation.job.timeout", 900);
    }

    public function handle(ReconciliationVerifier $verifier): void
    {
        $verifier->verifyServer($this->serverId, $this->actorId);
    }
}

