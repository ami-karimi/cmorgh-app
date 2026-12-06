<?php

namespace App\Listeners;

use App\Events\StoreOrderChanged;
use App\Events\StoreOrderCreated;
use App\Services\TelegramNotificationService;
use App\Support\NotificationText;
use App\Support\TelegramNotificationEvent;
use Illuminate\Support\Facades\Log;

class SendOrderTelegramNotification
{
    public function __construct(private readonly TelegramNotificationService $telegram) {}

    public function handle(object $event): void
    {
        try {
            if ($event instanceof StoreOrderCreated) {
                $this->created($event);
            } elseif ($event instanceof StoreOrderChanged) {
                $this->changed($event);
            }
        } catch (\Throwable $e) {
            Log::warning('اعلان تلگرام سفارش ناموفق بود: '.$e->getMessage());
        }
    }

    private function created(StoreOrderCreated $event): void
    {
        $order = $event->order->loadMissing('user');

        $this->telegram->notify(
            TelegramNotificationEvent::OrderCreated,
            [
                'order_id' => $order->id,
                'customer' => NotificationText::user($order->user),
                'amount' => NotificationText::amount($order->price),
                'payment_method' => NotificationText::paymentMethod($order->payment_method),
                'payment_status' => NotificationText::orderStatus($order),
                'url' => route('admin.store.orders'),
                'time' => NotificationText::time($order->created_at),
            ],
            'order:'.$order->id.':created'
        );
    }

    private function changed(StoreOrderChanged $event): void
    {
        $order = $event->order->loadMissing('user');
        $oldStatus = (string) ($event->old['status'] ?? '');
        $newStatus = (string) ($event->new['status'] ?? '');
        $oldFulfillment = (string) ($event->old['fulfillment_state'] ?? '');
        $newFulfillment = (string) ($event->new['fulfillment_state'] ?? '');

        $base = [
            'order_id' => $order->id,
            'customer' => NotificationText::user($order->user),
            'amount' => NotificationText::amount($order->price),
            'payment_method' => NotificationText::paymentMethod($order->payment_method),
            'url' => route('admin.store.orders'),
            'time' => NotificationText::time($order->updated_at),
        ];

        if ($oldStatus !== $newStatus && $newStatus !== '') {
            if ($newStatus === 'paid') {
                $this->telegram->notify(
                    TelegramNotificationEvent::OrderPaid,
                    $base,
                    'order:'.$order->id.':paid'
                );
            } elseif ($newStatus === 'rejected') {
                $this->telegram->notify(
                    TelegramNotificationEvent::OrderPaymentFailed,
                    $base + ['reason' => $order->fulfillment_error ?: 'پرداخت یا فیش توسط مدیر رد شد.'],
                    'order:'.$order->id.':payment_failed:'.$oldStatus
                );
            } elseif ($newStatus === 'cancelled') {
                $this->telegram->notify(
                    TelegramNotificationEvent::OrderCancelled,
                    $base + ['reason' => 'سفارش لغو شد.'],
                    'order:'.$order->id.':cancelled:'.$oldStatus
                );
            } else {
                $this->telegram->notify(
                    TelegramNotificationEvent::OrderStatusChanged,
                    [
                        'order_id' => $order->id,
                        'customer' => NotificationText::user($order->user),
                        'old_status' => NotificationText::orderStatusValue($oldStatus),
                        'new_status' => NotificationText::orderStatusValue($newStatus),
                        'url' => route('admin.store.orders'),
                        'time' => NotificationText::time($order->updated_at),
                    ],
                    'order:'.$order->id.':status:'.$oldStatus.'->'.$newStatus
                );
            }
        }

        if ($oldFulfillment !== $newFulfillment && in_array($newFulfillment, ['requires_review', 'failed'], true)) {
            $this->telegram->notify(
                TelegramNotificationEvent::OrderRequiresReview,
                $base + ['reason' => $order->fulfillment_error ?: 'صدور خودکار سفارش نیازمند بررسی دستی است.'],
                'order:'.$order->id.':review:'.$newFulfillment
            );
        }
    }
}
