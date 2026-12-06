<?php

namespace App\Listeners;

use App\Events\TicketCreated;
use App\Events\TicketReplied;
use App\Events\TicketStatusChanged;
use App\Services\TelegramNotificationService;
use App\Support\NotificationText;
use App\Support\TelegramNotificationEvent;
use Illuminate\Support\Facades\Log;

class SendTicketTelegramNotification
{
    public function __construct(private readonly TelegramNotificationService $telegram) {}

    public function handle(object $event): void
    {
        try {
            if ($event instanceof TicketCreated) {
                $this->created($event);
            } elseif ($event instanceof TicketReplied) {
                $this->replied($event);
            } elseif ($event instanceof TicketStatusChanged) {
                $this->statusChanged($event);
            }
        } catch (\Throwable $e) {
            Log::warning('اعلان تلگرام تیکت ناموفق بود: '.$e->getMessage());
        }
    }

    private function created(TicketCreated $event): void
    {
        $ticket = $event->ticket->loadMissing('user');

        $this->telegram->notify(
            TelegramNotificationEvent::TicketCreated,
            [
                'number' => $ticket->number,
                'user' => NotificationText::user($ticket->user),
                'subject' => NotificationText::excerpt($ticket->subject, 160),
                'priority' => NotificationText::priority($ticket->priority),
                'status' => NotificationText::ticketStatus($ticket->status),
                'url' => route('admin.support'),
                'time' => NotificationText::time($ticket->created_at),
            ],
            'ticket:'.$ticket->id.':created'
        );
    }

    private function replied(TicketReplied $event): void
    {
        $message = $event->message->loadMissing(['ticket.user', 'user']);
        $ticket = $message->ticket;

        if (! $ticket || $message->is_internal) {
            return;
        }

        // Replies written by administrators do not need to be echoed back.
        if ($message->user && in_array($message->user->role, ['admin', 'manager'], true)) {
            return;
        }

        $this->telegram->notify(
            TelegramNotificationEvent::TicketReplied,
            [
                'number' => $ticket->number,
                'user' => NotificationText::user($message->user ?? $ticket->user),
                'subject' => NotificationText::excerpt($ticket->subject, 160),
                'message_excerpt' => NotificationText::excerpt($message->message),
                'url' => route('admin.support'),
                'time' => NotificationText::time($message->created_at),
            ],
            'ticket:'.$ticket->id.':reply:'.$message->id
        );
    }

    private function statusChanged(TicketStatusChanged $event): void
    {
        $ticket = $event->ticket->loadMissing('user');

        if ($event->oldStatus === $ticket->status) {
            return;
        }

        $data = [
            'number' => $ticket->number,
            'user' => NotificationText::user($ticket->user),
            'subject' => NotificationText::excerpt($ticket->subject, 160),
            'url' => route('admin.support'),
            'time' => NotificationText::time($ticket->updated_at),
        ];

        if ($ticket->status === 'closed') {
            $this->telegram->notify(
                TelegramNotificationEvent::TicketClosed,
                $data,
                'ticket:'.$ticket->id.':closed:'.$event->oldStatus
            );

            return;
        }

        $this->telegram->notify(
            TelegramNotificationEvent::TicketStatusChanged,
            $data + [
                'old_status' => NotificationText::ticketStatus($event->oldStatus),
                'new_status' => NotificationText::ticketStatus($ticket->status),
            ],
            'ticket:'.$ticket->id.':status:'.$event->oldStatus.'->'.$ticket->status
        );
    }
}
