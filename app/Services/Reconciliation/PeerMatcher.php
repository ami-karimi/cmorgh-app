<?php

namespace App\Services\Reconciliation;

use App\Support\Reconciliation\DatabasePeer;
use App\Support\Reconciliation\DetectionContext;
use App\Support\Reconciliation\ServerPeer;

/**
 * Pair server peers with database rows using two independent identifiers:
 * public key first, then the assigned IP. A name is never used as identity.
 */
class PeerMatcher
{
    /**
     * @return array{pairs: array<int, array{db: DatabasePeer, server: ServerPeer, matched_by: string}>, unmatched_db: array<int, DatabasePeer>, unmatched_server: array<int, ServerPeer>}
     */
    public function pair(DetectionContext $context): array
    {
        $serverByKey = $context->serverPeersByKey();
        $serverByIp = $context->serverPeersByIp();
        $used = [];
        $pairs = [];
        $unmatchedDb = [];

        foreach ($context->dbPeers as $dbPeer) {
            $candidate = null;
            $matchedBy = null;

            if ($dbPeer->publicKey) {
                foreach ($serverByKey[$dbPeer->publicKey] ?? [] as $serverPeer) {
                    if (! isset($used[$serverPeer->id])) {
                        $candidate = $serverPeer;
                        $matchedBy = "public_key";
                        break;
                    }
                }
            }

            if (! $candidate && $dbPeer->ip) {
                foreach ($serverByIp[$dbPeer->ip] ?? [] as $serverPeer) {
                    if (! isset($used[$serverPeer->id])) {
                        $candidate = $serverPeer;
                        $matchedBy = "ip";
                        break;
                    }
                }
            }

            if ($candidate) {
                $used[$candidate->id] = true;
                $pairs[] = ["db" => $dbPeer, "server" => $candidate, "matched_by" => $matchedBy];
            } else {
                $unmatchedDb[] = $dbPeer;
            }
        }

        $unmatchedServer = array_values(array_filter(
            $context->probe->peers,
            fn (ServerPeer $peer) => ! isset($used[$peer->id])
        ));

        return ["pairs" => $pairs, "unmatched_db" => $unmatchedDb, "unmatched_server" => $unmatchedServer];
    }
}

