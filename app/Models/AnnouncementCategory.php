<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnnouncementCategory extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => \App\Services\Announcements\AnnouncementCache::flush());
        static::deleted(fn () => \App\Services\Announcements\AnnouncementCache::flush());
    }

    public function announcements(): HasMany
    {
        return $this->hasMany(Announcement::class, 'category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    public function getIconNameAttribute(): string
    {
        return array_key_exists($this->icon, config('announcements.icons', [])) ? $this->icon : 'bell';
    }
}
