<?php

namespace App\Modules\V2ray\Services;

use App\Models\Group;
use App\Modules\V2ray\Models\XuiGroupSetting;
use App\Modules\V2ray\Models\XuiInbound;
use Illuminate\Support\Collection;

/**
 * Resolves which inbound (and therefore which server) may serve a plan.
 */
class PlanCatalog
{
    public static function settingsFor(Group $group): XuiGroupSetting
    {
        return XuiGroupSetting::firstOrNew(['group_id' => $group->id]);
    }

    /** @return Collection<int, XuiInbound> */
    public static function allowedInbounds(Group $group): Collection
    {
        return XuiInbound::query()
            ->select('xui_inbounds.*')
            ->join('xui_group_inbounds as pivot', 'pivot.xui_inbound_id', '=', 'xui_inbounds.id')
            ->join('xui_servers as server', 'server.id', '=', 'xui_inbounds.xui_server_id')
            ->where('pivot.group_id', $group->id)
            ->where('xui_inbounds.is_saleable', true)
            ->where('xui_inbounds.enable', true)
            ->where('server.is_enabled', true)
            ->where('server.is_saleable', true)
            ->whereNull('server.deleted_at')
            ->orderBy('pivot.priority')
            ->orderBy('server.priority')
            ->orderByRaw('(xui_inbounds.up + xui_inbounds.down) asc')
            ->get();
    }

    /**
     * Choose one inbound for the plan. When the customer picked a server or an
     * inbound explicitly it must be inside the allowed set, otherwise the
     * strategy decides: priority, least loaded or random.
     */
    public static function choose(Group $group, ?int $serverId = null, ?int $inboundId = null): ?XuiInbound
    {
        $allowed = self::allowedInbounds($group);

        if ($inboundId !== null) {
            return $allowed->firstWhere('id', $inboundId);
        }

        if ($serverId !== null) {
            return $allowed->firstWhere('xui_server_id', $serverId);
        }

        if ($allowed->isEmpty()) {
            return null;
        }

        $strategy = self::settingsFor($group)->strategy ?: 'priority';

        if ($strategy === 'random') {
            return $allowed->random();
        }

        if ($strategy === 'least_loaded') {
            return $allowed->sortBy(fn (XuiInbound $inbound) => ($inbound->up + $inbound->down) / max(1, $inbound->total ?: 1))->first();
        }

        return $allowed->first();
    }

    /** @return Collection<int, \App\Modules\V2ray\Models\XuiServer> */
    public static function serversFor(Group $group): Collection
    {
        return self::allowedInbounds($group)
            ->map(fn (XuiInbound $inbound) => $inbound->server)
            ->filter()
            ->unique('id')
            ->values();
    }
}
