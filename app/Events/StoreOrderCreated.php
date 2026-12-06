<?php

namespace App\Events;

use App\Models\StoreOrder;

class StoreOrderCreated
{
    public function __construct(public readonly StoreOrder $order) {}
}
