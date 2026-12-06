<?php

namespace App\Models;

use App\Support\TelegramNotificationEvent;
use Illuminate\Database\Eloquent\Model;

class TelegramNotificationLog extends Model
{
    protected $table = 'telegram_notification_logs';

    protected $fillable = [
        'event', 'dedupe_key', 'chat_id', 'recipient_id', 'status',
        'attempts', 'parse_mode', 'message', 'error', 'sent_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function recipient()
    {
        return $this->belongsTo(TelegramRecipient::class, 'recipient_id');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'sent' => 'ارسال شد',
            'failed' => 'ناموفق',
            'skipped' => 'رد شد',
            default => 'در انتظار ارسال',
        };
    }

    public function getEventLabelAttribute(): string
    {
        return TelegramNotificationEvent::tryFrom($this->event)?->label() ?? $this->event;
    }
}
