<?php

namespace App\Models;

use App\Support\TelegramNotificationEvent;
use Illuminate\Database\Eloquent\Model;

class TelegramNotificationSetting extends Model
{
    protected $table = 'telegram_notification_settings';

    protected $fillable = ['event', 'enabled', 'parse_mode', 'template', 'recipient_ids'];

    protected $casts = [
        'enabled' => 'boolean',
        'recipient_ids' => 'array',
    ];

    /**
     * Every registered event always has a row, so a newly deployed event
     * inherits its safe default instead of being silently ignored.
     */
    public static function forEvent(TelegramNotificationEvent $event): self
    {
        return self::query()->firstOrCreate(
            ['event' => $event->value],
            [
                'enabled' => $event->defaultEnabled(),
                'parse_mode' => 'HTML',
                'template' => $event->defaultTemplate(),
            ]
        );
    }

    public function recipientIds(): array
    {
        return array_values(array_filter(array_map('intval', $this->recipient_ids ?? [])));
    }
}
