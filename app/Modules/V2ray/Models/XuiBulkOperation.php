<?php

namespace App\Modules\V2ray\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One approved bulk action over V2Ray accounts.
 *
 * The row keeps the exact filter snapshot, the count that was previewed and
 * the running counters, so a batch stays auditable after it finishes.
 */
class XuiBulkOperation extends Model
{
    protected $table = 'xui_bulk_operations';

    protected $guarded = ['id'];

    public const STATUS_PENDING = 'pending';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const TYPE_ADD_DAYS = 'add_days';

    public const TYPE_SUB_DAYS = 'sub_days';

    public const TYPE_ADD_GB = 'add_gb';

    public const TYPE_SUB_GB = 'sub_gb';

    public const TYPE_RESET_USAGE = 'reset_usage';

    public const TYPE_SET_EXPIRY = 'set_expiry';

    public const TYPE_ENABLE = 'enable';

    public const TYPE_DISABLE = 'disable';

    /** @var array<string, string> */
    public const TYPES = [
        self::TYPE_ADD_DAYS => 'افزودن روز به انقضا',
        self::TYPE_SUB_DAYS => 'کاهش روز از انقضا',
        self::TYPE_ADD_GB => 'افزودن حجم (گیگابایت)',
        self::TYPE_SUB_GB => 'کاهش حجم (گیگابایت)',
        self::TYPE_RESET_USAGE => 'ریست مصرف',
        self::TYPE_SET_EXPIRY => 'تنظیم انقضا از امروز',
        self::TYPE_ENABLE => 'فعال‌سازی',
        self::TYPE_DISABLE => 'غیرفعال‌سازی',
    ];

    /** Types that take a numeric amount. */
    public const AMOUNT_TYPES = [
        self::TYPE_ADD_DAYS,
        self::TYPE_SUB_DAYS,
        self::TYPE_ADD_GB,
        self::TYPE_SUB_GB,
        self::TYPE_SET_EXPIRY,
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'amount' => 'integer',
            'previewed_count' => 'integer',
            'processed' => 'integer',
            'succeeded' => 'integer',
            'failed' => 'integer',
            'confirmed_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(XuiBulkItem::class, 'bulk_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'در انتظار اجرا',
            self::STATUS_RUNNING => 'در حال اجرا',
            self::STATUS_COMPLETED => 'تکمیل‌شده',
            self::STATUS_FAILED => 'ناموفق',
            default => (string) $this->status,
        };
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'bg-zinc-800 text-zinc-300 border-zinc-700',
            self::STATUS_RUNNING => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
            self::STATUS_COMPLETED => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20',
            self::STATUS_FAILED => 'bg-red-500/10 text-red-400 border-red-500/20',
            default => 'bg-zinc-800 text-zinc-300 border-zinc-700',
        };
    }

    public function progressPercent(): int
    {
        $total = max((int) $this->previewed_count, (int) $this->processed);

        if ($total <= 0) {
            return $this->status === self::STATUS_COMPLETED ? 100 : 0;
        }

        return (int) min(100, round(((int) $this->processed / $total) * 100));
    }

    public function isAmountType(): bool
    {
        return in_array($this->type, self::AMOUNT_TYPES, true);
    }

    public function amountLabel(): string
    {
        return match ($this->type) {
            self::TYPE_ADD_DAYS, self::TYPE_SUB_DAYS, self::TYPE_SET_EXPIRY => number_format((int) $this->amount) . ' روز',
            self::TYPE_ADD_GB, self::TYPE_SUB_GB => number_format((int) $this->amount) . ' گیگابایت',
            default => '—',
        };
    }
}
