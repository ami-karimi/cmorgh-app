<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One account inside a bulk operation, with its before/after snapshot. */
class AccountBulkItem extends Model
{
    protected $table = 'account_bulk_items';

    protected $guarded = ['id'];

    public const STATUS_PENDING = 'pending';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SKIPPED = 'skipped';

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'attempts' => 'integer',
        'processed_at' => 'datetime',
    ];

    public function operation(): BelongsTo
    {
        return $this->belongsTo(AccountBulkOperation::class, 'bulk_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Accounts::class, 'account_id');
    }
}
