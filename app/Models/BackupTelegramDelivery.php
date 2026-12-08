<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One Telegram file delivery for one backup and one destination chat.
 *
 * The row is the single source of truth for the Telegram channel: the backup
 * record keeps reporting the primary upload status, and this row reports the
 * independent file delivery status.
 */
class BackupTelegramDelivery extends Model
{
    protected $fillable = [
        'backup_id',
        'chat_id',
        'recipient_name',
        'status',
        'attempts',
        'file_name',
        'file_size',
        'staged_path',
        'parse_mode',
        'message',
        'error',
        'telegram_message_id',
        'last_attempt_at',
        'sent_at',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'file_size' => 'integer',
        'telegram_message_id' => 'integer',
        'last_attempt_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'pending' => 'در انتظار ارسال',
        'sending' => 'در حال ارسال',
        'sent' => 'ارسال شد',
        'failed' => 'ناموفق',
        'too_large' => 'بیش از محدودیت حجم',
        'skipped' => 'رد شد',
    ];

    public const TERMINAL_STATUSES = ['sent', 'failed', 'too_large', 'skipped'];

    public function backup()
    {
        return $this->belongsTo(Backup::class);
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', ['pending', 'sending']);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getSizeForHumansAttribute(): string
    {
        $bytes = (int) $this->file_size;

        if ($bytes <= 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return round($bytes / (1024 ** $index), 2) . ' ' . $units[$index];
    }
}
