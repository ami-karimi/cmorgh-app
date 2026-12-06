<?php

namespace App\Console\Commands;

use App\Enums\Reconciliation\RunType;
use App\Jobs\RunServerReconciliationJob;
use App\Models\Nas;
use App\Models\ReconciliationRun;
use App\Services\Reconciliation\ReconciliationEngine;
use App\Services\Reconciliation\ReconciliationRunService;
use Illuminate\Console\Command;

class RunReconciliationCommand extends Command
{
    protected $signature = "reconciliation:run {--server= : فقط یک سرور} {--sync : اجرای هم‌زمان بدون صف} {--trigger=command}";

    protected $description = "بررسی مغایرت دیتابیس و Peerهای WireGuard روی سرورها";

    public function handle(ReconciliationRunService $runs, ReconciliationEngine $engine): int
    {
        $query = Nas::query()->supportsProtocol("wireguard")->orderBy("name");
        if ($this->option("server")) {
            $query->whereKey((int) $this->option("server"));
        } else {
            $query->where("is_enabled", true);
        }

        $servers = $query->get();
        if ($servers->isEmpty()) {
            $this->error("هیچ سرور وایرگاردی برای بررسی یافت نشد.");

            return self::FAILURE;
        }

        $run = $runs->create(
            RunType::ServerReconciliation,
            $servers->pluck("id")->map(fn ($id) => (int) $id)->all(),
            null,
            (string) $this->option("trigger"),
            $servers->count(),
        );
        $runs->markRunning($run);

        $this->info("Run #{$run->id} با " . $servers->count() . " سرور ایجاد شد.");

        if ($this->option("sync")) {
            foreach ($servers as $server) {
                $this->line("بررسی {$server->name} ...");
                $result = $engine->reconcileServer($run->id, (int) $server->id);
                $this->line(($result["ok"] ?? false) ? "  انجام شد" : "  خطا: " . ($result["error"] ?? "نامشخص"));
            }

            $fresh = ReconciliationRun::find($run->id);
            $this->info("وضعیت نهایی: " . ($fresh?->status?->value ?? "unknown"));
        } else {
            foreach ($servers as $server) {
                RunServerReconciliationJob::dispatch($run->id, (int) $server->id)
                    ->onQueue((string) config("reconciliation.queue", "default"));
            }
            $this->info("Jobها در صف قرار گرفتند.");
        }

        return self::SUCCESS;
    }
}

