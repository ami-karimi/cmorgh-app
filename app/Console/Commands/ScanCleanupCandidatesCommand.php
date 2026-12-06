<?php

namespace App\Console\Commands;

use App\Enums\Reconciliation\RunType;
use App\Jobs\ScanExpiredServicesJob;
use App\Services\Reconciliation\Cleanup\CleanupScanner;
use App\Services\Reconciliation\ReconciliationRunService;
use Illuminate\Console\Command;

class ScanCleanupCandidatesCommand extends Command
{
    protected $signature = "cleanup:scan {--sync : اجرای هم‌زمان بدون صف}";

    protected $description = "شناسایی سرویس‌های قدیمی و ساخت کاندیدهای پاکسازی (بدون حذف)";

    public function handle(ReconciliationRunService $runs, CleanupScanner $scanner): int
    {
        $run = $runs->create(RunType::ExpiredScan, [], null, "command", 1);
        $runs->markRunning($run);

        if ($this->option("sync")) {
            $stats = $scanner->scan($run->id, null);
            $this->info("اسکن کامل شد.");
            foreach ($stats as $key => $value) {
                $this->line("{$key}: {$value}");
            }
        } else {
            ScanExpiredServicesJob::dispatch($run->id, null)
                ->onQueue((string) config("reconciliation.queue", "default"));
            $this->info("Job اسکن در صف قرار گرفت. Run #{$run->id}");
        }

        return self::SUCCESS;
    }
}

