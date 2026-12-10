<?php

namespace App\Jobs;

use App\Modules\V2ray\Models\XuiBulkOperation;
use App\Modules\V2ray\Services\BulkService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Runs one approved V2Ray bulk operation on the default queue.
 * The service itself chunks the target set and records per-item results.
 */
class RunXuiBulkOperation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $bulkId)
    {
    }

    public function handle(BulkService $service): void
    {
        $operation = XuiBulkOperation::find($this->bulkId);

        if (! $operation) {
            return;
        }

        $service->run($operation);
    }

    public function failed(Throwable $e): void
    {
        XuiBulkOperation::query()
            ->whereKey($this->bulkId)
            ->whereIn('status', [
                XuiBulkOperation::STATUS_PENDING,
                XuiBulkOperation::STATUS_RUNNING,
            ])
            ->update([
                'status' => XuiBulkOperation::STATUS_FAILED,
                'finished_at' => now(),
            ]);
    }
}
