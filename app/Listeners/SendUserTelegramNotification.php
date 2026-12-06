<?php

namespace App\Listeners;

use App\Events\UserBlocked;
use App\Events\UserRegistered;
use App\Events\UserRoleChanged;
use App\Services\TelegramNotificationService;
use App\Support\NotificationText;
use App\Support\TelegramNotificationEvent;
use Illuminate\Support\Facades\Log;

class SendUserTelegramNotification
{
    public function __construct(private readonly TelegramNotificationService $telegram) {}

    public function handle(object $event): void
    {
        try {
            if ($event instanceof UserRegistered) {
                $user = $event->user;

                $this->telegram->notify(
                    TelegramNotificationEvent::UserRegistered,
                    [
                        'user_id' => $user->id,
                        'name' => $user->name ?: 'بدون نام',
                        'role' => NotificationText::role($user->role),
                        'url' => route('admin.users.show', $user->id),
                        'time' => NotificationText::time($user->created_at),
                    ],
                    'user:'.$user->id.':registered'
                );
            } elseif ($event instanceof UserRoleChanged) {
                $user = $event->user;

                $this->telegram->notify(
                    TelegramNotificationEvent::UserRoleChanged,
                    [
                        'user_id' => $user->id,
                        'name' => $user->name ?: 'بدون نام',
                        'old_role' => NotificationText::role($event->oldRole),
                        'new_role' => NotificationText::role($user->role),
                        'url' => route('admin.users.show', $user->id),
                        'time' => NotificationText::time($user->updated_at),
                    ],
                    'user:'.$user->id.':role:'.$event->oldRole.'->'.$user->role
                );
            } elseif ($event instanceof UserBlocked) {
                $user = $event->user;

                $this->telegram->notify(
                    TelegramNotificationEvent::UserBlocked,
                    [
                        'user_id' => $user->id,
                        'name' => $user->name ?: 'بدون نام',
                        'role' => NotificationText::role($user->role),
                        'url' => route('admin.users.show', $user->id),
                        'time' => NotificationText::time($user->updated_at),
                    ],
                    'user:'.$user->id.':blocked:'.optional($user->updated_at)->timestamp
                );
            }
        } catch (\Throwable $e) {
            Log::warning('اعلان تلگرام کاربر ناموفق بود: '.$e->getMessage());
        }
    }
}
