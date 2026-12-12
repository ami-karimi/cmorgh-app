<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One confirmed bulk action over VPN accounts.
 *
 * The row keeps the filter snapshot, the exact target count that was previewed
 * and running counters, so a batch remains auditable after it finishes.
 */
class AccountBulkOperation extends Model
{
    protected $table = 'account_bulk_operations';

    protected $guarded = ['id'];

    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING = 'running';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const TYPE_ENABLE = 'enable';
    public const TYPE_DISABLE = 'disable';
    public const TYPE_ARCHIVE = 'archive';
    public const TYPE_DELETE = 'delete';
    public const TYPE_ADD_DAYS = 'add_days';
    public const TYPE_REDUCE_DAYS = 'reduce_days';
    public const TYPE_SET_EXPIRE = 'set_expire';
    public const TYPE_RENEW = 'renew';
    public const TYPE_ADD_GB = 'add_gb';
    public const TYPE_REDUCE_GB = 'reduce_gb';
    public const TYPE_SET_MAX_GB = 'set_max_gb';
    public const TYPE_CHANGE_GROUP = 'change_group';
    public const TYPE_CHANGE_CREATOR = 'change_creator';
    public const TYPE_ADD_NOTE = 'add_note';
    public const TYPE_SET_TAGS = 'set_tags';
    public const TYPE_REMOVE_TAGS = 'remove_tags';
    public const TYPE_ASSIGN_CUSTOMER = 'assign_customer';

    /** @var array<string, string> */
    public const TYPES = [
        self::TYPE_ENABLE => 'فعال‌سازی گروهی',
        self::TYPE_DISABLE => 'غیرفعال‌سازی گروهی',
        self::TYPE_ARCHIVE => 'انتقال به آرشیو',
        self::TYPE_DELETE => 'حذف دائمی',
        self::TYPE_ADD_DAYS => 'افزایش روز اعتبار',
        self::TYPE_REDUCE_DAYS => 'کاهش روز اعتبار',
        self::TYPE_SET_EXPIRE => 'تنظیم تاریخ انقضا',
        self::TYPE_RENEW => 'تمدید گروهی (بر اساس پلن)',
        self::TYPE_ADD_GB => 'افزایش حجم',
        self::TYPE_REDUCE_GB => 'کاهش حجم',
        self::TYPE_SET_MAX_GB => 'تعیین سقف حجم',
        self::TYPE_CHANGE_GROUP => 'تغییر پلن (هم‌پروتکل)',
        self::TYPE_CHANGE_CREATOR => 'انتقال به نماینده',
        self::TYPE_ADD_NOTE => 'افزودن یادداشت',
        self::TYPE_SET_TAGS => 'افزودن برچسب',
        self::TYPE_REMOVE_TAGS => 'حذف برچسب',
        self::TYPE_ASSIGN_CUSTOMER => 'اتصال به مشتری (رفع اکانت بدون مشتری)',
    ];

    /** Types that take a numeric amount stored in payload[amount]. */
    public const AMOUNT_TYPES = [
        self::TYPE_ADD_DAYS,
        self::TYPE_REDUCE_DAYS,
        self::TYPE_ADD_GB,
        self::TYPE_REDUCE_GB,
        self::TYPE_SET_MAX_GB,
    ];

    /** Types that are destructive and need an extra confirmation step. */
    public const DESTRUCTIVE_TYPES = [
        self::TYPE_DELETE,
        self::TYPE_ARCHIVE,
    ];

    /** Types reserved for full administrators. */
    public const ADMIN_ONLY_TYPES = [
        self::TYPE_DELETE,
    ];

    protected $casts = [
        'payload' => 'array',
        'filters' => 'array',
        'selection_ids' => 'array',
        'previewed_count' => 'integer',
        'processed' => 'integer',
        'succeeded' => 'integer',
        'failed' => 'integer',
        'skipped' => 'integer',
        'confirmed_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(AccountBulkItem::class, 'bulk_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_RUNNING], true);
    }

    public function progressPercent(): int
    {
        if ($this->previewed_count <= 0) {
            return $this->isFinished() ? 100 : 0;
        }

        return (int) min(100, round(($this->processed / $this->previewed_count) * 100));
    }
}
