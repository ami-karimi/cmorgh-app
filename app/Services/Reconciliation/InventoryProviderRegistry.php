<?php

namespace App\Services\Reconciliation;

use App\Models\Nas;
use App\Services\Reconciliation\Contracts\InventoryProvider;
use InvalidArgumentException;

class InventoryProviderRegistry
{
    /** @var array<string, InventoryProvider> */
    private array $providers = [];

    public function __construct()
    {
        $this->register(new WireGuardInventoryProvider());
    }

    public function register(InventoryProvider $provider): void
    {
        $this->providers[$provider->protocol()] = $provider;
    }

    public function forProtocol(string $protocol): InventoryProvider
    {
        if (! isset($this->providers[$protocol])) {
            throw new InvalidArgumentException("No inventory provider registered for {$protocol}.");
        }

        return $this->providers[$protocol];
    }

    public function forServer(Nas $server): ?InventoryProvider
    {
        foreach ($server->server_type as $type) {
            if (isset($this->providers[$type])) {
                return $this->providers[$type];
            }
        }

        return null;
    }

    /** @return array<int, string> */
    public function protocols(): array
    {
        return array_keys($this->providers);
    }
}

