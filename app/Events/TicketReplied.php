<?php

namespace App\Events;

use App\Models\SupportMessage;

class TicketReplied
{
    public function __construct(public readonly SupportMessage $message) {}
}
