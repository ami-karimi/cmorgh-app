<?php

namespace App\Events;

use App\Models\StoreOrder;

class StoreOrderChanged
{
    /** @param array<string, mixed> $old @param array<string, mixed> $new */
    public function __construct(
        public readonly StoreOrder $order,
        public readonly array $old,
        public readonly array $new,
    ) {}
}
