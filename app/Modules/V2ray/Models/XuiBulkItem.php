<?php

namespace App\Modules\V2ray\Models;

use App\Models\Accounts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-account result of a bulk operation. The remote change always happens
 * before the local row, so a failed item is safe to retry.
 */
class XuiBulkItem extends Model
{
    protected $table = 'xui_bulk_items';

    protected $guarded = ['id'];

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'attempts' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(XuiBulkOperation::class, 'bulk_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Accounts::class, 'account_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'در انتظار',
            self::STATUS_SUCCESS => 'موفق',
            self::STATUS_FAILED => 'ناموفق',
            default => (string) $this->status,
        };
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'bg-zinc-800 text-zinc-300 border-zinc-700',
            self::STATUS_SUCCESS => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20',
            self::STATUS_FAILED => 'bg-red-500/10 text-red-400 border-red-500/20',
            default => 'bg-zinc-800 text-zinc-300 border-zinc-700',
        };
    }

    public function wasClamped(): bool
    {
        return (bool) ($this->after['clamped'] ?? false);
    }
}
