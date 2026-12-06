<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Many legacy nas rows store "l2tp" even though they host WireGuard peers.
 * Add "wireguard" to the protocol list of every server that has WG configs so
 * supportsProtocol()/usage sync/auto-selection can see them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nas') || ! Schema::hasTable('wireguard_users')) {
            return;
        }

        $serverIds = DB::table('wireguard_users')->distinct()->pluck('server_id')->filter()->all();

        foreach (DB::table('nas')->whereIn('id', $serverIds)->get(['id', 'server_type']) as $server) {
            $value = (string) $server->server_type;
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                $types = $decoded;
            } else {
                $types = $value === '' ? [] : [$value];
            }

            $types = array_values(array_unique(array_filter(array_map('strval', $types), fn ($item) => $item !== '')));

            if (! in_array('wireguard', $types, true)) {
                $types[] = 'wireguard';
                DB::table('nas')->where('id', $server->id)->update([
                    'server_type' => json_encode($types, JSON_UNESCAPED_UNICODE),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Data normalization is not reversed.
    }
};
