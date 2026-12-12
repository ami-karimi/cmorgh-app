<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Per-manager table layout (visible columns, order, page size). */
class AccountTableSetting extends Model
{
    protected $table = 'account_table_settings';

    protected $guarded = ['id'];

    protected $casts = [
        'columns' => 'array',
        'column_order' => 'array',
        'cards' => 'array',
        'per_page' => 'integer',
    ];
}
