<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time consistency repair for accounts whose single WireGuard config was
 * moved to another server by the old change-server flow but never updated
 * accounts.wg_server_id. Accounts with multiple configs are left untouched
 * because one server column cannot represent them safely.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable("accounts") || ! Schema::hasTable("wireguard_users") || ! Schema::hasColumn("accounts", "wg_server_id")) {
            return;
        }

        DB::table("wireguard_users")
            ->select("user_id", DB::raw("MIN(server_id) as server_id"), DB::raw("COUNT(*) as peer_count"))
            ->whereNotNull("user_id")
            ->groupBy("user_id")
            ->havingRaw("COUNT(*) = 1")
            ->orderBy("user_id")
            ->chunk(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table("accounts")
                        ->where("id", $row->user_id)
                        ->where("service_group", "wireguard")
                        ->where(function ($query) use ($row) {
                            $query->whereNull("wg_server_id")
                                ->orWhere("wg_server_id", "!=", $row->server_id);
                        })
                        ->update(["wg_server_id" => (int) $row->server_id]);
                }
            });
    }

    public function down(): void
    {
        // Data repair is intentionally not reversed.
    }
};

