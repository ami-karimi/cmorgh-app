<?php

namespace App\Events;

use App\Models\SupportTicket;

class TicketStatusChanged
{
    public function __construct(
        public readonly SupportTicket $ticket,
        public readonly string $oldStatus,
    ) {}
}
