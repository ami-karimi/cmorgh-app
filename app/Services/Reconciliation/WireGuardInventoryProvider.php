<?php

namespace App\Services\Reconciliation;

use App\Models\Nas;
use App\Services\Reconciliation\Contracts\InventoryProvider;
use App\Services\WireguardService;
use App\Support\Reconciliation\PeerQueue;
use App\Support\Reconciliation\ServerPeer;
use App\Support\Reconciliation\ServerProbeResult;
use Illuminate\Support\Facades\Log;

class WireGuardInventoryProvider implements InventoryProvider
{
    public function protocol(): string
    {
        return "wireguard";
    }

    public function probe(Nas $server): ServerProbeResult
    {
        $started = microtime(true);

        try {
            $service = new WireguardService($server);
            $result = $service->probeInventory();
        } catch (\Throwable $e) {
            Log::warning("Reconciliation probe crashed for server {$server->id}: " . $e->getMessage());
            return ServerProbeResult::failed((int) $server->id, (string) $server->name, "wireguard", $e->getMessage(), (int) round((microtime(true) - $started) * 1000));
        }

        $duration = (int) ($result["duration_ms"] ?? round((microtime(true) - $started) * 1000));

        if (! ($result["ok"] ?? false)) {
            return ServerProbeResult::failed((int) $server->id, (string) $server->name, "wireguard", (string) ($result["error"] ?? "پاسخ نامعتبر از سرور"), $duration);
        }

        $peers = [];
        foreach (($result["peers"] ?? []) as $peer) {
            if (is_array($peer)) {
                $peers[] = ServerPeer::fromRouter($peer);
            }
        }

        $queues = [];
        foreach (($result["queues"] ?? []) as $queue) {
            if (is_array($queue)) {
                $queues[] = PeerQueue::fromRouter($queue);
            }
        }

        return new ServerProbeResult(
            serverId: (int) $server->id,
            serverName: (string) $server->name,
            protocol: "wireguard",
            ok: true,
            peers: $peers,
            queues: $queues,
            error: $result["queue_error"] ?? null,
            durationMs: $duration,
            scannedAt: now(),
        );
    }
}

