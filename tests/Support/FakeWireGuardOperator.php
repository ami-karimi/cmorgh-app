<?php

namespace Tests\Support;

use App\Models\Nas;
use App\Services\Reconciliation\Contracts\PeerOperator;
use App\Support\Reconciliation\DatabasePeer;
use App\Support\Reconciliation\OperationResult;
use App\Support\Reconciliation\ServerPeer;

class FakeWireGuardOperator implements PeerOperator
{
    public array $deleted = [];
    public array $disabled = [];
    public ?string $failPeerId = null;

    public function __construct(private readonly FakeWireGuardProvider $provider) {}

    public function protocol(): string
    {
        return "wireguard";
    }

    public function deletePeer(Nas $server, ServerPeer $peer): OperationResult
    {
        if ($this->failPeerId === $peer->id) {
            return OperationResult::failure("fake delete failure");
        }

        $this->deleted[] = $peer->id;
        $this->provider->setPeers(array_values(array_filter(
            $this->provider->peers(),
            fn (array $row) => (string) ($row[".id"] ?? "") !== $peer->id
        )));

        return OperationResult::ok("fake peer deleted");
    }

    public function setPeerEnabled(Nas $server, ServerPeer $peer, bool $enabled): OperationResult
    {
        if ($this->failPeerId === $peer->id) {
            return OperationResult::failure("fake toggle failure");
        }

        $this->disabled[] = ["peer" => $peer->id, "enabled" => $enabled];
        $rows = $this->provider->peers();
        foreach ($rows as $index => $row) {
            if ((string) ($row[".id"] ?? "") === $peer->id) {
                $rows[$index]["disabled"] = ! $enabled;
            }
        }
        $this->provider->setPeers($rows);

        return OperationResult::ok("fake peer state updated");
    }

    public function recreatePeer(Nas $server, DatabasePeer $dbPeer): OperationResult
    {
        $this->provider->setPeers(array_merge($this->provider->peers(), [[
            ".id" => "*recreated",
            "interface" => "ROS_WG_USERS",
            "public-key" => $dbPeer->publicKey,
            "allowed-address" => $dbPeer->ip . "/32",
            "disabled" => false,
        ]]));

        return OperationResult::ok("fake peer recreated");
    }

    public function syncDatabaseMetadata(Nas $server, DatabasePeer $dbPeer, ServerPeer $peer, ?string $speedLimit = null): OperationResult
    {
        return OperationResult::ok("fake metadata synced");
    }

    public function updateSpeedLimit(Nas $server, DatabasePeer $dbPeer, string $limit): OperationResult
    {
        return OperationResult::ok("fake speed updated");
    }
}

