<?php

namespace App\Services\Reconciliation\Detectors;

use App\Support\Reconciliation\DetectedIssue;
use App\Support\Reconciliation\DetectionContext;

interface Detector
{
    /** @return array<int, DetectedIssue> */
    public function detect(DetectionContext $context): array;
}

