<?php

namespace App\Services\Reconciliation\Contracts;

use App\Models\Nas;
use App\Support\Reconciliation\DatabasePeer;
use App\Support\Reconciliation\OperationResult;
use App\Support\Reconciliation\ServerPeer;

interface PeerOperator
{
    public function protocol(): string;

    public function deletePeer(Nas $server, ServerPeer $peer): OperationResult;

    public function setPeerEnabled(Nas $server, ServerPeer $peer, bool $enabled): OperationResult;

    public function recreatePeer(Nas $server, DatabasePeer $dbPeer): OperationResult;

    public function syncDatabaseMetadata(Nas $server, DatabasePeer $dbPeer, ServerPeer $peer, ?string $speedLimit = null): OperationResult;

    public function updateSpeedLimit(Nas $server, DatabasePeer $dbPeer, string $limit): OperationResult;
}

