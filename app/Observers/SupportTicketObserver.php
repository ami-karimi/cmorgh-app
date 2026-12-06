<?php

namespace App\Observers;

use App\Events\TicketStatusChanged;
use App\Models\SupportTicket;

class SupportTicketObserver
{
    public function updated(SupportTicket $ticket): void
    {
        if (! $ticket->wasChanged('status')) {
            return;
        }

        $old = (string) $ticket->getOriginal('status');
        $new = (string) $ticket->status;

        if ($old === '' || $old === $new) {
            return;
        }

        event(new TicketStatusChanged($ticket, $old));
    }
}
