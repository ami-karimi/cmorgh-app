<?php

namespace App\Console\Commands;

use App\Models\ReconciliationIssue;
use App\Models\User;
use App\Services\Reconciliation\ReconciliationVerifier;
use Illuminate\Console\Command;

class VerifyReconciliationCommand extends Command
{
    protected $signature = "reconciliation:verify {--server= : شناسه سرور} {--issue= : شناسه مغایرت} {--actor= : شناسه مدیر}";

    protected $description = "بررسی مجدد سرور یا یک مغایرت و رفع خودکار موارد اصلاح‌شده";

    public function handle(ReconciliationVerifier $verifier): int
    {
        $actorId = $this->option("actor")
            ? (int) $this->option("actor")
            : User::whereIn("role", ["admin", "manager"])->orderBy("id")->value("id");

        if ($issueId = $this->option("issue")) {
            $issue = ReconciliationIssue::find($issueId);
            if (! $issue) {
                $this->error("مغایرت یافت نشد.");

                return self::FAILURE;
            }

            $result = $verifier->verifyIssue($issue, $actorId ? User::find($actorId) : null);
            $this->line("وضعیت مغایرت: " . $result["status"]);
            $this->line("Run #" . $result["run_id"] . " — " . $result["run_status"]);

            return self::SUCCESS;
        }

        $serverId = (int) $this->option("server");
        if (! $serverId) {
            $this->error("شناسه سرور یا مغایرت را وارد کنید.");

            return self::FAILURE;
        }

        $run = $verifier->verifyServer($serverId, $actorId ?: null);
        $this->info("Run #{$run->id} با وضعیت " . ($run->status?->value ?? "unknown") . " پایان یافت.");

        return self::SUCCESS;
    }
}

