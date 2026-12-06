<?php

namespace App\Support\Reconciliation;

use App\Models\Nas;

final class DetectionContext
{
    /** @param array<int, DatabasePeer> $dbPeers @param array<string, array<int, DatabasePeer>> $globalByKey @param array<string, array<int, DatabasePeer>> $globalByIp */
    public function __construct(
        public readonly Nas $server,
        public readonly ServerProbeResult $probe,
        public readonly array $dbPeers,
        public readonly array $globalByKey,
        public readonly array $globalByIp,
    ) {}

    /** @return array<string, array<int, ServerPeer>> */
    public function serverPeersByKey(): array
    {
        return $this->probe->peersByKey();
    }

    /** @return array<string, array<int, ServerPeer>> */
    public function serverPeersByIp(): array
    {
        return $this->probe->peersByIp();
    }

    /** @return array<int, DatabasePeer> */
    public function dbPeersByKey(?string $key): array
    {
        if (! $key) {
            return [];
        }

        return array_values(array_filter($this->dbPeers, fn (DatabasePeer $peer) => $peer->publicKey === $key));
    }

    /** @return array<int, DatabasePeer> */
    public function dbPeersByIp(?string $ip): array
    {
        if (! $ip) {
            return [];
        }

        return array_values(array_filter($this->dbPeers, fn (DatabasePeer $peer) => $peer->ip === $ip));
    }

    public function queueForIp(?string $ip): ?PeerQueue
    {
        if (! $ip) {
            return null;
        }

        return $this->probe->queuesByTarget()[$ip] ?? null;
    }
}

