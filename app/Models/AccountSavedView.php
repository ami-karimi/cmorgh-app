<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named filter/layout snapshot owned by one manager. */
class AccountSavedView extends Model
{
    protected $table = 'account_saved_views';

    protected $guarded = ['id'];

    protected $casts = [
        'filters' => 'array',
        'layout' => 'array',
        'is_default' => 'boolean',
    ];
}
