<?php

namespace App\Models;

use App\Services\Announcements\AnnouncementCache;
use App\Support\HtmlSanitizer;
use App\Support\SafeLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'is_active' => 'boolean',
        'allow_raw_html' => 'boolean',
        'priority' => 'integer',
        'category_id' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'published_at' => 'datetime',
        'channels' => 'array',
        'audience_roles' => 'array',
        'placement_pages' => 'array',
        'targeting' => 'array',
        'theme' => 'array',
        'popup_settings' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $announcement) {
            $announcement->content = HtmlSanitizer::clean($announcement->content, true);
            $announcement->applyDefaults();
            $announcement->syncLegacyColumns();
        });

        static::saved(fn () => AnnouncementCache::flush());
        static::deleted(fn () => AnnouncementCache::flush());
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AnnouncementCategory::class, 'category_id');
    }

    public function states(): HasMany
    {
        return $this->hasMany(AnnouncementUserState::class, 'announcement_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AnnouncementEvent::class, 'announcement_id');
    }

    public function dailyStats(): HasMany
    {
        return $this->hasMany(AnnouncementDailyStat::class, 'announcement_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function scopeLive(Builder $query): Builder
    {
        $now = now();

        return $query->where('status', 'published')
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    public function scopeForChannel(Builder $query, string $channel): Builder
    {
        return $query->whereJsonContains('channels', $channel);
    }

    public function applyDefaults(): void
    {
        $this->status = $this->status ?: ((int) $this->is_active === 1 ? 'published' : 'draft');

        if (! is_array($this->channels) || $this->channels === []) {
            $this->channels = ['center', 'card'];
        }

        if (! is_array($this->audience_roles) || $this->audience_roles === []) {
            $this->audience_roles = match ($this->target ?? 'all') {
                'agents' => ['agent', 'sub_agent'],
                'customers' => ['customer'],
                default => ['all'],
            };
        }

        if (! is_array($this->placement_pages) || $this->placement_pages === []) {
            $this->placement_pages = ['all_panel'];
        }

        $this->targeting = array_merge(config('announcements.targeting_defaults', []), is_array($this->targeting) ? $this->targeting : []);
        $this->theme = array_merge(config('announcements.theme_defaults', []), is_array($this->theme) ? $this->theme : []);
        $this->popup_settings = array_merge(config('announcements.popup_defaults', []), is_array($this->popup_settings) ? $this->popup_settings : []);
        $this->content_format = $this->content_format ?: 'html';
        $this->template = $this->template ?: 'simple';
        $this->priority = (int) ($this->priority ?? 0);
        $this->link_url = SafeLink::normalize($this->link_url);
        $this->image_link = SafeLink::normalize($this->image_link);
        $this->banner_link = SafeLink::normalize($this->banner_link);

        if ($this->status === 'published' && ! $this->published_at) {
            $this->published_at = now();
        }
    }

    /** Keeps the legacy target/is_active columns in sync for older screens. */
    public function syncLegacyColumns(): void
    {
        $roles = $this->audience_roles ?: ['all'];
        $hasAgents = in_array('all', $roles, true) || in_array('agent', $roles, true) || in_array('sub_agent', $roles, true);
        $hasCustomers = in_array('all', $roles, true) || in_array('customer', $roles, true);

        $this->target = match (true) {
            $hasAgents && $hasCustomers => 'all',
            $hasAgents => 'agents',
            $hasCustomers => 'customers',
            default => 'all',
        };

        $this->is_active = $this->status === 'published';
    }

    public function isLiveNow(): bool
    {
        if ($this->status !== 'published') {
            return false;
        }

        if ($this->starts_at && $this->starts_at->isFuture()) {
            return false;
        }

        return ! ($this->ends_at && $this->ends_at->isPast());
    }

    public function getStateAttribute(): string
    {
        if ($this->status === 'archived') {
            return 'archived';
        }

        if ($this->status !== 'published') {
            return 'draft';
        }

        if ($this->starts_at && $this->starts_at->isFuture()) {
            return 'scheduled';
        }

        if ($this->ends_at && $this->ends_at->isPast()) {
            return 'expired';
        }

        return 'active';
    }

    public function getStateLabelAttribute(): string
    {
        return config('announcements.state_labels.' . $this->state, $this->state);
    }

    public function getStateToneAttribute(): string
    {
        return match ($this->state) {
            'active' => 'success',
            'scheduled' => 'warning',
            'expired' => 'danger',
            default => 'muted',
        };
    }

    public function getSafeContentAttribute(): string
    {
        return HtmlSanitizer::clean($this->attributes['content'] ?? '', true);
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? asset('storage/' . ltrim($this->image_path, '/')) : null;
    }

    public function getBannerUrlAttribute(): ?string
    {
        return $this->banner_path ? asset('storage/' . ltrim($this->banner_path, '/')) : null;
    }

    public function getCoverUrlAttribute(): ?string
    {
        return $this->banner_url ?: $this->image_url;
    }

    public function getPlainContentAttribute(): string
    {
        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($this->safe_content)) ?: '');

        return $plain;
    }

    public function getExcerptAttribute(): string
    {
        $text = $this->short_description ?: $this->plain_content;

        return mb_strlen($text) > 180 ? mb_substr($text, 0, 177) . '…' : $text;
    }

    public function getCtrAttribute(): float
    {
        $impressions = (int) ($this->impressions_count ?? 0);
        if ($impressions <= 0) {
            return 0.0;
        }

        return round((((int) $this->banner_clicks_count + (int) $this->cta_clicks_count) / $impressions) * 100, 1);
    }

    public function channelList(): array
    {
        return array_values(array_intersect(array_keys(config('announcements.channels', [])), (array) ($this->channels ?? [])));
    }

    public function roleList(): array
    {
        return array_values(array_intersect(array_keys(config('announcements.roles', [])), (array) ($this->audience_roles ?? [])));
    }

    public function pageList(): array
    {
        return array_values(array_intersect(array_keys(config('announcements.pages', [])), (array) ($this->placement_pages ?? [])));
    }
}
