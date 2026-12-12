<?php

namespace App\Jobs;

use App\Models\AccountBulkOperation;
use App\Services\Accounts\AccountBulkService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Runs one confirmed account bulk operation on the default queue. */
class RunAccountBulkOperation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $operationId)
    {
    }

    public function handle(AccountBulkService $service): void
    {
        $operation = AccountBulkOperation::find($this->operationId);

        if (! $operation || $operation->isFinished()) {
            return;
        }

        $service->run($operation);
    }

    public function failed(Throwable $e): void
    {
        AccountBulkOperation::query()
            ->whereKey($this->operationId)
            ->whereIn('status', [AccountBulkOperation::STATUS_PENDING, AccountBulkOperation::STATUS_RUNNING])
            ->update([
                'status' => AccountBulkOperation::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => now(),
            ]);
    }
}
