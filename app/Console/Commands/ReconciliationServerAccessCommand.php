<?php

namespace App\Console\Commands;

use App\Models\Nas;
use App\Models\ReconciliationServerAccess;
use App\Models\User;
use Illuminate\Console\Command;

class ReconciliationServerAccessCommand extends Command
{
    protected $signature = "reconciliation:access {user : شناسه یا ایمیل کاربر} {--allow=* : شناسه سرورهای مجاز} {--deny=* : شناسه سرورهای غیرمجاز} {--list : نمایش دسترسی فعلی}";

    protected $description = "مدیریت دسترسی سرور‌به‌سرور مدیران برای مرکز مغایرت‌ها";

    public function handle(): int
    {
        $user = User::where("id", $this->argument("user"))->orWhere("email", $this->argument("user"))->first();
        if (! $user || ! in_array($user->role, ["admin", "manager"], true)) {
            $this->error("کاربر مدیر یافت نشد.");

            return self::FAILURE;
        }

        $allow = array_values(array_filter(array_map("intval", (array) $this->option("allow"))));
        $deny = array_values(array_filter(array_map("intval", (array) $this->option("deny"))));

        foreach ($allow as $serverId) {
            if (! Nas::whereKey($serverId)->exists()) {
                $this->error("سرور {$serverId} وجود ندارد.");

                return self::FAILURE;
            }
            ReconciliationServerAccess::firstOrCreate(["user_id" => $user->id, "server_id" => $serverId]);
        }

        if ($deny !== []) {
            ReconciliationServerAccess::where("user_id", $user->id)->whereIn("server_id", $deny)->delete();
        }

        $mapped = ReconciliationServerAccess::where("user_id", $user->id)->pluck("server_id")->all();
        $this->info("دسترسی‌های ثبت‌شده {$user->email}: " . (empty($mapped) ? "بدون محدودیت (همه سرورها)" : implode(", ", $mapped)));
        $this->line("نکته: اگر برای مدیر هیچ رکوردی ثبت نشود، رفتار قبلی یعنی دسترسی به همه سرورها حفظ می‌شود.");

        return self::SUCCESS;
    }
}

