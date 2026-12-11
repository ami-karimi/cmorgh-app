<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnouncementMedia extends Model
{
    protected $table = 'announcement_media';

    protected $guarded = ['id'];

    protected $casts = [
        'size_bytes' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    public function getUrlAttribute(): string
    {
        return asset('storage/' . ltrim($this->path, '/'));
    }

    public function getThumbUrlAttribute(): string
    {
        return $this->thumb_path
            ? asset('storage/' . ltrim($this->thumb_path, '/'))
            : $this->url;
    }

    public function isUsed(): bool
    {
        return Announcement::where('image_path', $this->path)
            ->orWhere('banner_path', $this->path)
            ->orWhere('content', 'like', '%' . $this->path . '%')
            ->exists();
    }
}
