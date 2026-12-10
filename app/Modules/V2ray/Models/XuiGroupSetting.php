<?php

namespace App\Modules\V2ray\Models;

use App\Models\Group;
use Illuminate\Database\Eloquent\Model;

class XuiGroupSetting extends Model
{
    protected $table = 'xui_group_settings';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'allow_renew' => 'boolean',
            'allow_user_server_choice' => 'boolean',
        ];
    }

    public function group()
    {
        return $this->belongsTo(Group::class, 'group_id');
    }
}
