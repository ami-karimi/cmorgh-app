<?php

namespace App\Console\Commands;

use App\Enums\Reconciliation\CleanupStatus;
use App\Enums\Reconciliation\RunType;
use App\Jobs\ProcessCleanupJob;
use App\Models\CleanupCandidate;
use App\Models\User;
use App\Services\Reconciliation\Cleanup\CleanupProcessor;
use App\Services\Reconciliation\ReconciliationRunService;
use Illuminate\Console\Command;

class ProcessCleanupCommand extends Command
{
    protected $signature = "cleanup:process {--candidates=* : شناسه کاندیدها} {--all : همه کاندیدهای تأییدشده} {--dry-run : فقط پیش‌نمایش} {--actor= : شناسه مدیر اجراکننده} {--sync : اجرای هم‌زمان بدون صف}";

    protected $description = "اجرای کنترل‌شده پاکسازی کاندیدهای تأییدشده";

    public function handle(ReconciliationRunService $runs, CleanupProcessor $processor): int
    {
        $ids = array_values(array_map("intval", (array) $this->option("candidates")));

        if ($this->option("all")) {
            $ids = CleanupCandidate::query()
                ->where("status", CleanupStatus::Approved->value)
                ->orderBy("id")
                ->pluck("id")
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        if ($ids === []) {
            $this->error("هیچ کاندیدی انتخاب نشده است.");

            return self::FAILURE;
        }

        $actor = $this->option("actor")
            ? User::find((int) $this->option("actor"))
            : User::whereIn("role", ["admin", "manager"])->orderBy("id")->first();

        if (! $actor) {
            $this->error("مدیر اجراکننده یافت نشد.");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option("dry-run");
        $run = $runs->create(RunType::CleanupProcess, [], $actor->id, "command", count($ids));
        $runs->markRunning($run);

        if ($this->option("sync")) {
            $result = $processor->processBatch($run->id, $ids, (int) $actor->id, $dryRun);
            $this->table(["وضعیت", "تعداد"], collect($result["summary"])->map(fn ($v, $k) => [$k, $v])->all());
        } else {
            ProcessCleanupJob::dispatch($run->id, $ids, (int) $actor->id, $dryRun, null)
                ->onQueue((string) config("reconciliation.queue", "default"));
            $this->info("Job پاکسازی در صف قرار گرفت. Run #{$run->id}");
        }

        return self::SUCCESS;
    }
}

