<?php

namespace App\Events;

use App\Models\TopupRequest;

class TopupRequestStatusChanged
{
    public function __construct(
        public readonly TopupRequest $request,
        public readonly string $oldStatus,
        public readonly string $newStatus,
    ) {}
}
