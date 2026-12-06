<?php

namespace App\Services\Reconciliation\Contracts;

use App\Models\Nas;
use App\Support\Reconciliation\ServerProbeResult;

interface InventoryProvider
{
    public function protocol(): string;

    /** Read the live peer inventory without mutating anything. */
    public function probe(Nas $server): ServerProbeResult;
}

