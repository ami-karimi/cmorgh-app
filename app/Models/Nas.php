<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Nas extends Model
{
    protected $table = 'nas';

    protected $guarded = [];

    protected $casts = [
        'is_enabled' => 'boolean',
        'in_app' => 'boolean',
        'unlimited' => 'boolean',
    ];

    /** Legacy rows store plain strings ("l2tp"); newer rows store JSON arrays. */
    public function getServerTypeAttribute($value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }

        $decoded = json_decode((string) $value, true);
        if (is_array($decoded)) {
            return array_values(array_filter($decoded, fn ($item) => $item !== null && $item !== ''));
        }

        return $value === null || $value === '' ? [] : [(string) $value];
    }

    public function setServerTypeAttribute($value): void
    {
        $this->attributes['server_type'] = is_array($value)
            ? json_encode(array_values($value), JSON_UNESCAPED_UNICODE)
            : (string) $value;
    }

    /** Matches both legacy strings and JSON arrays without JSON_CONTAINS errors. */
    public function scopeSupportsProtocol($query, $protocol)
    {
        return $query->where('server_type', 'like', '%' . $protocol . '%');
    }

    public function getUsersOnline()
    {
        return $this->hasMany(Radacct::class, 'nasipaddress', 'ipaddress')->whereNull('acctstoptime');
    }
}
