<?php

namespace App\Services\Reconciliation;

use App\Services\Reconciliation\Detectors\Detector;
use App\Services\Reconciliation\Detectors\DuplicateDetector;
use App\Services\Reconciliation\Detectors\IdentityDetector;
use App\Services\Reconciliation\Detectors\OwnershipDetector;
use App\Services\Reconciliation\Detectors\PresenceDetector;
use App\Services\Reconciliation\Detectors\StateDetector;

class DetectorRegistry
{
    /** @var array<int, Detector> */
    private array $detectors;

    public function __construct(PeerMatcher $matcher)
    {
        $this->detectors = [
            new PresenceDetector($matcher),
            new IdentityDetector($matcher),
            new DuplicateDetector(),
            new OwnershipDetector(),
            new StateDetector($matcher),
        ];
    }

    /** @return array<int, Detector> */
    public function all(): array
    {
        return $this->detectors;
    }
}

