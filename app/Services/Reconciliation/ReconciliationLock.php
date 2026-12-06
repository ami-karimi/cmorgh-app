<?php

namespace App\Services\Reconciliation;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** Short-lived distributed locks for scans and destructive operations. */
class ReconciliationLock
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function attempt(string $key, int $seconds, callable $callback, string $message = "عملیات هم‌زمان دیگری روی این مورد در حال اجراست.")
    {
        $lock = Cache::lock($key, $seconds);

        if (! $lock->get()) {
            throw new ReconciliationLockException($message);
        }

        try {
            return $callback();
        } finally {
            try {
                $lock->release();
            } catch (Throwable) {
                // The lock may have expired; never mask the original result.
            }
        }
    }

    public function serverScanKey(int $serverId): string
    {
        return "reconciliation:scan:server:{$serverId}";
    }

    public function serverMutationKey(int $serverId): string
    {
        return "reconciliation:mutate:server:{$serverId}";
    }

    public function issueKey(int $issueId): string
    {
        return "reconciliation:issue:{$issueId}";
    }

    public function candidateKey(int $candidateId): string
    {
        return "reconciliation:cleanup:candidate:{$candidateId}";
    }
}

