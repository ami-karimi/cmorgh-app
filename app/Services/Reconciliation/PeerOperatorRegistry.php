<?php

namespace App\Services\Reconciliation;

use App\Services\Reconciliation\Contracts\PeerOperator;
use InvalidArgumentException;

class PeerOperatorRegistry
{
    /** @var array<string, PeerOperator> */
    private array $operators = [];

    public function __construct()
    {
        $this->register(new WireGuardPeerOperator());
    }

    public function register(PeerOperator $operator): void
    {
        $this->operators[$operator->protocol()] = $operator;
    }

    public function forProtocol(string $protocol): PeerOperator
    {
        if (! isset($this->operators[$protocol])) {
            throw new InvalidArgumentException("No peer operator registered for {$protocol}.");
        }

        return $this->operators[$protocol];
    }
}

