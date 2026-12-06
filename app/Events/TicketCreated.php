<?php

namespace App\Events;

use App\Models\SupportTicket;

class TicketCreated
{
    public function __construct(public readonly SupportTicket $ticket) {}
}
