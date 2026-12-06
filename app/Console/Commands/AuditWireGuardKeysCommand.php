<?php

namespace App\Console\Commands;

use App\Services\WireGuardKeyAuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class AuditWireGuardKeysCommand extends Command
{
    protected $signature = "vpn:audit-wg-keys {--server= : فقط یک سرور} {--repair-safe : اصلاح خودکار موارد قابل اثبات} {--csv= : مسیر خروجی CSV}";

    protected $description = "بررسی هم‌خوانی Public Key، Private Key، فایل کانفیگ و Peer سرور";

    public function handle(WireGuardKeyAuditService $service): int
    {
        $serverId = $this->option("server") ? (int) $this->option("server") : null;

        $this->info("در حال بررسی کلیدهای WireGuard...");
        $audit = $service->audit($serverId);

        $rows = [];
        foreach ($audit["stats"] as $category => $count) {
            $rows[] = [$category, number_format($count)];
        }

        $this->table(["دسته", "تعداد"], $rows);

        if ($this->option("repair-safe")) {
            $result = $service->repairSafe($audit, auth()->id());
            $this->info("اصلاح امن: " . $result["updated"] . " موفق، " . $result["failed"] . " ناموفق.");
            foreach ($result["results"] as $row) {
                if (! $row["ok"]) {
                    $this->warn("wg#{$row["wg_id"]}: " . ($row["error"] ?? "خطا"));
                }
            }
        } else {
            $this->line("حالت فقط‌خواندنی است. برای اصلاح موارد قابل اثبات از --repair-safe استفاده کنید.");
        }

        if ($path = $this->option("csv")) {
            $this->writeCsv($path, $audit["rows"]);
            $this->info("CSV ذخیره شد: {$path}");
        }

        $safeCount = 0;
        foreach ($audit["rows"] as $row) {
            if (in_array($row["category"], [
                WireGuardKeyAuditService::SAFE_PUBLIC,
                WireGuardKeyAuditService::SAFE_KEYS_FROM_CONFIG,
                WireGuardKeyAuditService::SAFE_PRIVATE_FROM_FILE,
            ], true)) {
                $safeCount++;
            }
        }

        $this->line("موارد قابل اصلاح امن: {$safeCount}");

        return self::SUCCESS;
    }

    private function writeCsv(string $path, array $rows): void
    {
        $handle = fopen($path, "w");
        if (! $handle) {
            return;
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ["wg_id", "account_id", "username", "server_id", "server_name", "profile", "ip", "category", "stored_key", "server_key", "db_derived", "file_derived", "peer_id", "peer_disabled", "stored_key_on_server", "server_key_owner_wg"]);

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row["wg_id"],
                $row["account_id"],
                $row["username"],
                $row["server_id"],
                $row["server_name"],
                $row["profile_name"],
                $row["user_ip"],
                $row["category"],
                $row["stored_key"],
                $row["server_key"],
                $row["db_derived"],
                $row["file_derived"],
                $row["peer_id"],
                $row["peer_disabled"],
                $row["stored_key_on_server"] ? "1" : "0",
                $row["server_key_owner_wg"],
            ]);
        }

        fclose($handle);
    }
}

