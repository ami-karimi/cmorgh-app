<?php

namespace App\Support\Reconciliation;

use Carbon\Carbon;

/** Result of one read-only server probe. Failure is never treated as an empty server. */
final class ServerProbeResult
{
    /** @param array<int, ServerPeer> $peers @param array<int, PeerQueue> $queues */
    public function __construct(
        public readonly int $serverId,
        public readonly string $serverName,
        public readonly string $protocol,
        public readonly bool $ok,
        public readonly array $peers = [],
        public readonly array $queues = [],
        public readonly ?string $error = null,
        public readonly int $durationMs = 0,
        public readonly ?Carbon $scannedAt = null,
    ) {}

    public static function failed(int $serverId, string $serverName, string $protocol, string $error, int $durationMs = 0): self
    {
        return new self($serverId, $serverName, $protocol, false, [], [], $error, $durationMs, now());
    }

    /** @return array<string, array<int, ServerPeer>> */
    public function peersByKey(): array
    {
        $out = [];
        foreach ($this->peers as $peer) {
            if ($peer->publicKey) {
                $out[$peer->publicKey][] = $peer;
            }
        }
        return $out;
    }

    /** @return array<string, array<int, ServerPeer>> */
    public function peersByIp(): array
    {
        $out = [];
        foreach ($this->peers as $peer) {
            foreach ($peer->allowedIps as $ip) {
                $out[$ip][] = $peer;
            }
        }
        return $out;
    }

    /** @return array<string, PeerQueue> */
    public function queuesByTarget(): array
    {
        $out = [];
        foreach ($this->queues as $queue) {
            $target = trim(explode("/", $queue->target)[0]);
            if ($target !== "") {
                $out[$target] = $queue;
            }
        }
        return $out;
    }
}

