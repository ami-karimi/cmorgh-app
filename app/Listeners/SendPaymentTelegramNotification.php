<?php

namespace App\Listeners;

use App\Events\BankPaymentNeedsReview;
use App\Events\TopupRequestStatusChanged;
use App\Services\TelegramNotificationService;
use App\Support\NotificationText;
use App\Support\TelegramNotificationEvent;
use Illuminate\Support\Facades\Log;

class SendPaymentTelegramNotification
{
    public function __construct(private readonly TelegramNotificationService $telegram) {}

    public function handle(object $event): void
    {
        try {
            if ($event instanceof TopupRequestStatusChanged) {
                $this->topupChanged($event);
            } elseif ($event instanceof BankPaymentNeedsReview) {
                $this->bankNeedsReview($event);
            }
        } catch (\Throwable $e) {
            Log::warning('اعلان تلگرام پرداخت ناموفق بود: '.$e->getMessage());
        }
    }

    private function topupChanged(TopupRequestStatusChanged $event): void
    {
        $request = $event->request->loadMissing('user');

        // Order payments are announced by the order.paid event; avoid double alerts.
        if ($request->purpose === 'order' || $event->oldStatus === $event->newStatus) {
            return;
        }

        if ($event->newStatus === 'completed') {
            $this->telegram->notify(
                TelegramNotificationEvent::PaymentTopupSucceeded,
                [
                    'request_id' => $request->id,
                    'user' => NotificationText::user($request->user),
                    'amount' => NotificationText::amount($request->requested_amount),
                    'url' => route('admin.manage_charges'),
                    'time' => NotificationText::time($request->settled_at ?? $request->updated_at),
                ],
                'topup:'.$request->id.':completed'
            );
        } elseif ($event->newStatus === 'rejected') {
            $this->telegram->notify(
                TelegramNotificationEvent::PaymentTopupFailed,
                [
                    'request_id' => $request->id,
                    'user' => NotificationText::user($request->user),
                    'amount' => NotificationText::amount($request->requested_amount),
                    'reason' => $request->rejection_reason ?: 'درخواست رد شد.',
                    'url' => route('admin.manage_charges'),
                    'time' => NotificationText::time($request->updated_at),
                ],
                'topup:'.$request->id.':rejected:'.$event->oldStatus
            );
        }
    }

    private function bankNeedsReview(BankPaymentNeedsReview $event): void
    {
        $message = $event->message;

        $this->telegram->notify(
            TelegramNotificationEvent::PaymentNeedsReview,
            [
                'amount' => NotificationText::amount($message->deposit_amount),
                'account_number' => $message->account_number ?: 'نامشخص',
                'reason' => $event->reason,
                'url' => route('admin.manage_charges'),
                'time' => NotificationText::time($message->transaction_datetime ?? $message->created_at),
            ],
            'bank:'.$message->id.':needs_review'
        );
    }
}
