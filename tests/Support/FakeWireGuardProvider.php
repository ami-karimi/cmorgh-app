<?php

namespace Tests\Support;

use App\Models\Nas;
use App\Services\Reconciliation\Contracts\InventoryProvider;
use App\Support\Reconciliation\PeerQueue;
use App\Support\Reconciliation\ServerPeer;
use App\Support\Reconciliation\ServerProbeResult;

class FakeWireGuardProvider implements InventoryProvider
{
    public array $peerRows = [];
    public array $queueRows = [];
    public bool $ok = true;
    public ?string $error = null;
    public array $calls = [];

    public function protocol(): string
    {
        return "wireguard";
    }

    public function probe(Nas $server): ServerProbeResult
    {
        $this->calls[] = (int) $server->id;

        if (! $this->ok) {
            return ServerProbeResult::failed((int) $server->id, (string) $server->name, "wireguard", (string) ($this->error ?? "unreachable"), 12);
        }

        $peers = array_map(fn (array $peer) => ServerPeer::fromRouter($peer), $this->peerRows);
        $queues = array_map(fn (array $queue) => PeerQueue::fromRouter($queue), $this->queueRows);

        return new ServerProbeResult(
            serverId: (int) $server->id,
            serverName: (string) $server->name,
            protocol: "wireguard",
            ok: true,
            peers: $peers,
            queues: $queues,
            durationMs: 12,
            scannedAt: now(),
        );
    }

    public function setPeers(array $peers): void
    {
        $this->peerRows = $peers;
    }

    public function peers(): array
    {
        return $this->peerRows;
    }
}

