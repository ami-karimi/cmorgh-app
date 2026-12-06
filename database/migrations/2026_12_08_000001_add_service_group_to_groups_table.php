<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('groups')) {
            return;
        }

        if (! Schema::hasColumn('groups', 'service_group')) {
            Schema::table('groups', function (Blueprint $table) {
                // Explicit protocol binding. Name matching remains only as a
                // backward-compatible fallback for rows that predate this column.
                $table->string('service_group', 30)->nullable()->after('group_type')->index();
            });
        }

        // Backfill in a deterministic order. Anything that is not clearly
        // WireGuard/V2Ray/OpenVPN is the shared RADIUS (L2TP) service.
        DB::table('groups')->whereNull('service_group')->orWhere('service_group', '')->update(['service_group' => 'l2tp_cisco']);

        $patterns = [
            'wireguard' => ['%وایرگارد%', '%wireguard%', '%WireGuard%', '%WG%'],
            'v2ray' => ['%v2ray%', '%V2ray%', '%V2Ray%'],
            'openvpn' => ['%openvpn%', '%OpenVPN%'],
        ];

        foreach ($patterns as $protocol => $likes) {
            DB::table('groups')
                ->where(function ($query) use ($likes) {
                    foreach ($likes as $like) {
                        $query->orWhere('name', 'like', $like);
                    }
                })
                ->update(['service_group' => $protocol]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('groups') && Schema::hasColumn('groups', 'service_group')) {
            Schema::table('groups', function (Blueprint $table) {
                $table->dropColumn('service_group');
            });
        }
    }
};
