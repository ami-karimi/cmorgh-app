<?php

namespace App\Modules\V2ray\Models;

use Illuminate\Database\Eloquent\Model;

class XuiOperation extends Model
{
    protected $table = 'xui_operations';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'request' => 'array',
            'response' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
