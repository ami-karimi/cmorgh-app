<?php

namespace App\Services\WireGuard;

use App\Contracts\WireGuardInfoProvider;
use App\Services\WireguardService;

class MikrotikWireGuardInfoProvider implements WireGuardInfoProvider
{
    public function interfaceInfoFor(int $serverId): array
    {
        // Reuses the existing RouterOS service instead of duplicating the API calls.
        return (new WireguardService(\App\Models\Nas::findOrFail($serverId)))->interfaceInfo();
    }
}
