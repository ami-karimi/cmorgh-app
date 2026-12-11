<?php

namespace App\Livewire\Admin;

use App\Models\Announcement;
use App\Models\AnnouncementCategory;
use App\Models\AnnouncementMedia;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Announcements\AnnouncementAudience;
use App\Services\Announcements\AnnouncementImageService;
use App\Services\Announcements\AnnouncementPresenter;
use App\Support\HtmlSanitizer;
use App\Support\JalaliDateTime;
use App\Support\PersianNumber;
use App\Support\SafeLink;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

#[Layout('layouts.admin')]
#[Title('ساخت اطلاعیه | همراه سیمرغ')]
class AnnouncementEditor extends Component
{
    use WithFileUploads;

    public ?int $announcementId = null;

    public string $title = '';
    public string $short_description = '';
    public string $content = '';
    public ?int $category_id = null;

    public $imageUpload = null;
    public $bannerUpload = null;
    public ?string $image_path = null;
    public ?string $banner_path = null;
    public string $image_alt = '';
    public string $banner_alt = '';
    public string $image_link = '';
    public string $banner_link = '';

    public string $link_url = '';
    public string $button_text = '';

    public string $status = 'draft';
    public int $priority = 0;
    public string $starts_at = '';
    public string $ends_at = '';

    /** @var array<int, string> */
    public array $channels = ['center', 'card'];
    /** @var array<int, string> */
    public array $audience_roles = ['all'];
    /** @var array<int, string> */
    public array $placement_pages = ['all_panel'];

    /** @var array<string, mixed> */
    public array $theme = [];
    /** @var array<string, mixed> */
    public array $popup_settings = [];

    public string $template = 'simple';
    public bool $allow_raw_html = false;
    public bool $rawMode = false;

    /** @var array<int, int> */
    public array $parent_agent_ids = [];
    /** @var array<int, int> */
    public array $agent_ids = [];
    /** @var array<int, int> */
    public array $sub_agent_ids = [];
    /** @var array<int, int> */
    public array $user_ids = [];
    public bool $has_active_service = false;
    public bool $has_no_service = false;
    public $wallet_min = '';
    public $wallet_max = '';
    public string $joined_from = '';
    public string $joined_to = '';
    public string $userSearch = '';

    public function mount(?Announcement $announcement = null): void
    {
        Gate::authorize('announcements.manage');

        $this->theme = (array) config('announcements.theme_defaults', []);
        $this->popup_settings = (array) config('announcements.popup_defaults', []);

        $this->category_id = AnnouncementCategory::query()->where('slug', 'general')->value('id');

        if ($announcement && $announcement->exists) {
            $this->fillFromModel($announcement);
        }
    }

    private function fillFromModel(Announcement $announcement): void
    {
        $this->announcementId = $announcement->id;
        $this->title = (string) $announcement->title;
        $this->short_description = (string) $announcement->short_description;
        $this->content = (string) $announcement->content;
        $this->category_id = $announcement->category_id ? (int) $announcement->category_id : null;
        $this->image_path = $announcement->image_path;
        $this->banner_path = $announcement->banner_path;
        $this->image_alt = (string) $announcement->image_alt;
        $this->banner_alt = (string) $announcement->banner_alt;
        $this->image_link = (string) $announcement->image_link;
        $this->banner_link = (string) $announcement->banner_link;
        $this->link_url = (string) $announcement->link_url;
        $this->button_text = (string) $announcement->button_text;
        $this->status = (string) ($announcement->status ?: 'draft');
        $this->priority = (int) $announcement->priority;
        $this->starts_at = JalaliDateTime::input($announcement->starts_at);
        $this->ends_at = JalaliDateTime::input($announcement->ends_at);
        $this->channels = $announcement->channelList() ?: ['center', 'card'];
        $this->audience_roles = $announcement->roleList() ?: ['all'];
        $this->placement_pages = $announcement->pageList() ?: ['all_panel'];
        $this->theme = array_merge((array) config('announcements.theme_defaults', []), (array) ($announcement->theme ?? []));
        $this->popup_settings = array_merge((array) config('announcements.popup_defaults', []), (array) ($announcement->popup_settings ?? []));
        $this->template = (string) ($announcement->template ?: 'simple');
        $this->allow_raw_html = (bool) $announcement->allow_raw_html && Gate::allows('announcements.raw_html');
        $this->rawMode = $this->allow_raw_html;

        $targeting = (array) ($announcement->targeting ?? []);
        $this->parent_agent_ids = array_map('intval', (array) ($targeting['parent_agent_ids'] ?? []));
        $this->agent_ids = array_map('intval', (array) ($targeting['agent_ids'] ?? []));
        $this->sub_agent_ids = array_map('intval', (array) ($targeting['sub_agent_ids'] ?? []));
        $this->user_ids = array_map('intval', (array) ($targeting['user_ids'] ?? []));
        $this->has_active_service = (bool) ($targeting['has_active_service'] ?? false);
        $this->has_no_service = (bool) ($targeting['has_no_service'] ?? false);
        $this->wallet_min = $targeting['wallet_min'] ?? '';
        $this->wallet_max = $targeting['wallet_max'] ?? '';
        $this->joined_from = ($targeting['joined_from'] ?? null) ? JalaliDateTime::input($targeting['joined_from']) : '';
        $this->joined_to = ($targeting['joined_to'] ?? null) ? JalaliDateTime::input($targeting['joined_to']) : '';
    }

    public function applyTemplate(string $key): void
    {
        $templates = (array) config('announcements.templates', []);
        if (! isset($templates[$key])) {
            return;
        }

        $template = $templates[$key];
        $this->template = $key;
        $this->channels = array_values(array_intersect(array_keys((array) config('announcements.channels', [])), (array) ($template['channels'] ?? ['center'])));

        if (isset($template['theme']) && is_array($template['theme'])) {
            $this->theme = array_merge($this->theme, $template['theme']);
        }

        $this->theme['popup_layout'] = $template['layout'] ?? 'image_top';

        $category = AnnouncementCategory::query()->where('slug', $template['category'] ?? 'general')->first();
        if ($category) {
            $this->category_id = $category->id;
        }

        $this->dispatch('toast', type: 'success', title: 'قالب اعمال شد', message: 'قالب «' . ($template['label'] ?? $key) . '» روی فرم اعمال شد و قابل شخصی‌سازی است.');
    }

    public function updatedImageUpload(): void
    {
        $this->validateOnly('imageUpload', ['imageUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144']]);
    }

    public function updatedBannerUpload(): void
    {
        $this->validateOnly('bannerUpload', ['bannerUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144']]);
    }

    public function removeImage(string $field): void
    {
        if (! in_array($field, ['image', 'banner'], true)) {
            return;
        }

        $this->{$field . '_path'} = null;
        $this->{$field . 'Upload'} = null;
    }

    public function selectMedia(int $id, string $field): void
    {
        if (! in_array($field, ['image', 'banner'], true)) {
            return;
        }

        $media = AnnouncementMedia::findOrFail($id);
        $this->{$field . '_path'} = $media->path;
        $this->{$field . 'Upload'} = null;

        if ($field === 'image' && trim($this->image_alt) === '') {
            $this->image_alt = (string) $media->alt;
        }
        if ($field === 'banner' && trim($this->banner_alt) === '') {
            $this->banner_alt = (string) $media->alt;
        }
    }

    public function uploadCroppedImage(string $dataUrl, string $field, AnnouncementImageService $images): void
    {
        Gate::authorize('announcements.manage');

        if (! in_array($field, ['image', 'banner'], true)) {
            return;
        }

        try {
            $media = $images->storeBase64($dataUrl, auth()->id(), $field === 'image' ? $this->image_alt : $this->banner_alt);
        } catch (RuntimeException $exception) {
            $this->addError('cropper', $exception->getMessage());
            return;
        }

        $this->{$field . '_path'} = $media->path;
        $this->{$field . 'Upload'} = null;
        $this->dispatch('toast', type: 'success', title: 'تصویر ذخیره شد', message: 'نسخه WebP فشرده‌شده ذخیره و برای فرم انتخاب شد.');
    }

    public function save(): void
    {
        $this->persist($this->status);
    }

    public function saveDraft(): void
    {
        $this->persist('draft');
    }

    public function publish(): void
    {
        $this->persist('published');
    }

    public function archive(): void
    {
        $this->persist('archived');
    }

    private function persist(string $status): void
    {
        Gate::authorize('announcements.manage');

        $this->status = in_array($status, ['draft', 'published', 'archived'], true) ? $status : 'draft';
        $this->content = HtmlSanitizer::clean($this->content, true);

        $allowedKeys = ['draft', 'published', 'archived'];
        $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:200000'],
            'category_id' => ['nullable', 'integer', 'exists:announcement_categories,id'],
            'status' => ['required', 'in:' . implode(',', $allowedKeys)],
            'priority' => ['required', 'integer', 'min:0', 'max:100'],
            'starts_at' => ['nullable', 'string', 'max:32'],
            'ends_at' => ['nullable', 'string', 'max:32'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', 'in:' . implode(',', array_keys((array) config('announcements.channels', [])))],
            'audience_roles' => ['required', 'array', 'min:1'],
            'audience_roles.*' => ['string', 'in:' . implode(',', array_keys((array) config('announcements.roles', [])))],
            'placement_pages' => ['required', 'array', 'min:1'],
            'placement_pages.*' => ['string', 'in:' . implode(',', array_keys((array) config('announcements.pages', [])))],
            'link_url' => ['nullable', 'string', 'max:500'],
            'button_text' => ['nullable', 'string', 'max:80'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'banner_alt' => ['nullable', 'string', 'max:255'],
            'image_link' => ['nullable', 'string', 'max:500'],
            'banner_link' => ['nullable', 'string', 'max:500'],
            'imageUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'bannerUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'parent_agent_ids.*' => ['integer', 'exists:users,id'],
            'agent_ids.*' => ['integer', 'exists:users,id'],
            'sub_agent_ids.*' => ['integer', 'exists:users,id'],
            'user_ids.*' => ['integer', 'exists:users,id'],
            'wallet_min' => ['nullable', 'numeric', 'min:0'],
            'wallet_max' => ['nullable', 'numeric', 'min:0'],
            'joined_from' => ['nullable', 'string', 'max:32'],
            'joined_to' => ['nullable', 'string', 'max:32'],
        ]);

        if (trim(strip_tags($this->content)) === '' && ! preg_match('/<(img|table|hr)\b/i', $this->content)) {
            $this->addError('content', 'متن اطلاعیه را وارد کنید.');
            return;
        }

        try {
            $startsAt = $this->parseDateTime($this->starts_at, false);
            $endsAt = $this->parseDateTime($this->ends_at, true);
            $joinedFrom = $this->parseDateOnly($this->joined_from, false);
            $joinedTo = $this->parseDateOnly($this->joined_to, true);
        } catch (\InvalidArgumentException $exception) {
            $this->addError('starts_at', $exception->getMessage());
            return;
        }

        if ($startsAt && $endsAt && $endsAt <= $startsAt) {
            $this->addError('ends_at', 'زمان پایان باید بعد از زمان شروع باشد.');
            return;
        }

        if ($this->wallet_min !== '' && $this->wallet_max !== '' && (int) $this->wallet_min > (int) $this->wallet_max) {
            $this->addError('wallet_max', 'حداکثر موجودی نمی‌تواند کمتر از حداقل باشد.');
            return;
        }

        if (trim($this->button_text) !== '' && trim($this->link_url) === '') {
            $this->addError('link_url', 'برای دکمه اقدام، لینک مقصد را وارد کنید.');
            return;
        }

        foreach ([['link_url', 'لینک مقصد'], ['image_link', 'لینک تصویر اصلی'], ['banner_link', 'لینک تصویر بنر']] as [$field, $label]) {
            if (trim((string) $this->{$field}) !== '' && SafeLink::normalize($this->{$field}) === null) {
                $this->addError($field, $label . ' معتبر نیست. فقط http(s)، مسیر داخلی، mailto یا tel مجاز است.');
                return;
            }
        }

        $roles = array_values(array_unique($this->audience_roles));
        if (in_array('all', $roles, true)) {
            $roles = ['all'];
        }

        $pages = array_values(array_unique($this->placement_pages));
        if (in_array('all', $pages, true)) {
            $pages = ['all'];
        }

        $channels = array_values(array_unique(array_intersect(array_keys((array) config('announcements.channels', [])), $this->channels)));
        if ($channels === []) {
            $this->addError('channels', 'حداقل یک روش نمایش را انتخاب کنید.');
            return;
        }

        $targeting = [
            'parent_agent_ids' => array_values(array_unique(array_map('intval', $this->parent_agent_ids))),
            'agent_ids' => array_values(array_unique(array_map('intval', $this->agent_ids))),
            'sub_agent_ids' => array_values(array_unique(array_map('intval', $this->sub_agent_ids))),
            'user_ids' => array_values(array_unique(array_map('intval', $this->user_ids))),
            'has_active_service' => $this->has_active_service,
            'has_no_service' => $this->has_no_service,
            'wallet_min' => $this->wallet_min === '' ? null : (int) $this->wallet_min,
            'wallet_max' => $this->wallet_max === '' ? null : (int) $this->wallet_max,
            'joined_from' => $joinedFrom,
            'joined_to' => $joinedTo,
        ];

        $theme = array_merge((array) config('announcements.theme_defaults', []), $this->theme);
        $theme['bar_bg'] = SafeLink::color($theme['bar_bg'] ?? null, '#1d4ed8');
        $theme['bar_text'] = SafeLink::color($theme['bar_text'] ?? null, '#eff6ff');
        $theme['bar_button_bg'] = SafeLink::color($theme['bar_button_bg'] ?? null, '#ffffff');
        $theme['bar_button_text'] = SafeLink::color($theme['bar_button_text'] ?? null, '#1d4ed8');
        $theme['popup_bg'] = SafeLink::color($theme['popup_bg'] ?? null, '#111c2e');
        $theme['popup_text'] = SafeLink::color($theme['popup_text'] ?? null, '#e2e8f0');
        $theme['popup_accent'] = SafeLink::color($theme['popup_accent'] ?? null, '#3b82f6');
        $theme['popup_layout'] = in_array($theme['popup_layout'] ?? '', ['image_top', 'image_side', 'text_only'], true) ? $theme['popup_layout'] : 'image_top';
        $theme['bar_size'] = in_array($theme['bar_size'] ?? '', ['sm', 'md', 'lg'], true) ? $theme['bar_size'] : 'md';
        $theme['bar_icon'] = array_key_exists($theme['bar_icon'] ?? '', (array) config('announcements.icons', [])) ? $theme['bar_icon'] : 'bell';
        $theme['bar_dismissible'] = (bool) ($theme['bar_dismissible'] ?? true);
        $theme['bar_show_image'] = (bool) ($theme['bar_show_image'] ?? false);
        $theme['popup_width'] = max(320, min(900, (int) ($theme['popup_width'] ?? 680)));
        $theme['popup_radius'] = max(0, min(36, (int) ($theme['popup_radius'] ?? 22)));
        $theme['popup_overlay'] = (bool) ($theme['popup_overlay'] ?? true);
        $theme['popup_animation'] = in_array($theme['popup_animation'] ?? '', ['fade-up', 'fade', 'zoom'], true) ? $theme['popup_animation'] : 'fade-up';

        $popup = array_merge((array) config('announcements.popup_defaults', []), $this->popup_settings);
        $popup['display_mode'] = in_array($popup['display_mode'] ?? '', ['once', 'repeat', 'every_login'], true) ? $popup['display_mode'] : 'repeat';
        $popup['cooldown_hours'] = max(0, min(8760, (int) ($popup['cooldown_hours'] ?? 24)));
        $popup['delay_seconds'] = max(0, min(60, (int) ($popup['delay_seconds'] ?? 3)));
        $popup['max_views'] = max(0, min(1000, (int) ($popup['max_views'] ?? 0)));
        $popup['close_on_cta'] = (bool) ($popup['close_on_cta'] ?? true);

        $images = app(AnnouncementImageService::class);

        try {
            if ($this->imageUpload) {
                $media = $images->storeUploadedFile($this->imageUpload, auth()->id(), $this->image_alt ?: null);
                $this->image_path = $media->path;
                $this->imageUpload = null;
            }

            if ($this->bannerUpload) {
                $media = $images->storeUploadedFile($this->bannerUpload, auth()->id(), $this->banner_alt ?: null);
                $this->banner_path = $media->path;
                $this->bannerUpload = null;
            }
        } catch (RuntimeException $exception) {
            $this->addError('imageUpload', $exception->getMessage());
            return;
        }

        $allowRaw = $this->allow_raw_html && Gate::allows('announcements.raw_html');

        $announcement = $this->announcementId ? Announcement::findOrFail($this->announcementId) : new Announcement();
        $isNew = ! $announcement->exists;
        $old = $isNew ? [] : $announcement->only(['title', 'status', 'priority', 'channels', 'audience_roles']);

        $announcement->fill([
            'title' => trim($this->title),
            'short_description' => trim($this->short_description) ?: null,
            'content' => $this->content,
            'category_id' => $this->category_id,
            'image_path' => $this->image_path,
            'image_alt' => trim($this->image_alt) ?: null,
            'image_link' => SafeLink::normalize($this->image_link),
            'banner_path' => $this->banner_path,
            'banner_alt' => trim($this->banner_alt) ?: null,
            'banner_link' => SafeLink::normalize($this->banner_link),
            'link_url' => SafeLink::normalize($this->link_url),
            'button_text' => trim($this->button_text) ?: null,
            'status' => $this->status,
            'priority' => $this->priority,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'channels' => $channels,
            'audience_roles' => $roles,
            'placement_pages' => $pages,
            'targeting' => $targeting,
            'theme' => $theme,
            'popup_settings' => $popup,
            'template' => $this->template,
            'content_format' => 'html',
            'allow_raw_html' => $allowRaw,
            'updated_by' => auth()->id(),
        ]);

        if ($isNew) {
            $announcement->created_by = auth()->id();
        }

        if ($this->status === 'published' && ! $announcement->published_at) {
            $announcement->published_at = now();
        }

        $announcement->save();

        $this->announcementId = $announcement->id;

        try {
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $isNew ? 'announcement.create' : 'announcement.update',
                'entity' => 'announcement',
                'entity_id' => $announcement->id,
                'old_value' => $old,
                'new_value' => $announcement->only(['title', 'status', 'priority', 'channels', 'audience_roles']),
                'ip' => request()->ip(),
            ]);
        } catch (\Throwable) {
            // Auditing is best-effort.
        }

        session()->flash('success', $this->status === 'published' ? 'اطلاعیه منتشر شد.' : 'تغییرات اطلاعیه ذخیره شد.');
        $this->redirect(route('admin.announcements'), navigate: true);
    }

    private function parseDateTime(string $value, bool $endOfDay): ?string
    {
        $value = trim(JalaliDateTime::normalize($value));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^[0-9]{4}\/[0-9]{2}\/[0-9]{2}$/', $value)) {
            $value .= $endOfDay ? ' 23:59' : ' 00:00';
        }

        return JalaliDateTime::parse($value);
    }

    private function parseDateOnly(string $value, bool $endOfDay): ?string
    {
        $value = trim(JalaliDateTime::normalize($value));
        if ($value === '') {
            return null;
        }

        if (preg_match('/^[0-9]{4}\/[0-9]{2}\/[0-9]{2}$/', $value)) {
            $value .= $endOfDay ? ' 23:59' : ' 00:00';
        }

        return JalaliDateTime::parse($value);
    }

    public function render()
    {
        Gate::authorize('announcements.manage');

        $selectedUsers = $this->user_ids === []
            ? collect()
            : User::query()->whereIn('id', $this->user_ids)->get(['id', 'name', 'phone', 'role']);

        $userResults = mb_strlen(trim($this->userSearch)) >= 2
            ? User::query()
                ->where(fn ($q) => $q->where('name', 'like', '%' . trim($this->userSearch) . '%')
                    ->orWhere('phone', 'like', '%' . trim($this->userSearch) . '%')
                    ->orWhere('email', 'like', '%' . trim($this->userSearch) . '%')
                    ->orWhere('id', trim($this->userSearch)))
                ->orderBy('name')
                ->limit(12)
                ->get(['id', 'name', 'phone', 'role'])
            : collect();

        $previewCategories = AnnouncementCategory::query()->get();
        $preview = $this->previewAnnouncement($previewCategories);
        $presenter = app(AnnouncementPresenter::class);

        $targeting = [
            'parent_agent_ids' => $this->parent_agent_ids,
            'agent_ids' => $this->agent_ids,
            'sub_agent_ids' => $this->sub_agent_ids,
            'user_ids' => $this->user_ids,
            'has_active_service' => $this->has_active_service,
            'has_no_service' => $this->has_no_service,
            'wallet_min' => $this->wallet_min === '' ? null : (int) $this->wallet_min,
            'wallet_max' => $this->wallet_max === '' ? null : (int) $this->wallet_max,
            'joined_from' => null,
            'joined_to' => null,
        ];

        return view('livewire.admin.announcement-editor', [
            'categories' => AnnouncementCategory::active()->get(),
            'templates' => config('announcements.templates', []),
            'pageGroups' => $this->pageGroups(),
            'agents' => User::query()->where('role', 'agent')->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'subAgents' => User::query()->where('role', 'sub_agent')->where('is_active', 1)->orderBy('name')->get(['id', 'name']),
            'selectedUsers' => $selectedUsers,
            'userResults' => $userResults,
            'mediaLibrary' => AnnouncementMedia::query()->latest('id')->limit(24)->get(),
            'previewBar' => $presenter->bar($preview),
            'previewPopup' => $presenter->popup($preview),
            'previewCard' => $presenter->card($preview),
            'audienceEstimate' => app(AnnouncementAudience::class)->estimate($this->audience_roles, $targeting),
            'canRawHtml' => Gate::allows('announcements.raw_html'),
        ]);
    }

    /** @return array<string, array<int, array{key: string, label: string}>> */
    private function pageGroups(): array
    {
        $groups = [];

        foreach ((array) config('announcements.pages', []) as $key => $page) {
            $group = $page['group'] ?? 'سایر';
            $groups[$group][] = ['key' => $key, 'label' => $page['label'] ?? $key];
        }

        return $groups;
    }

    private function previewAnnouncement($categories): Announcement
    {
        $preview = new Announcement();
        $preview->forceFill([
            'title' => $this->title ?: 'عنوان اطلاعیه شما',
            'short_description' => $this->short_description,
            'content' => HtmlSanitizer::clean($this->content, true) ?: '<p>متن اطلاعیه در این بخش نمایش داده می‌شود.</p>',
            'image_path' => $this->image_path,
            'banner_path' => $this->banner_path,
            'image_alt' => $this->image_alt,
            'banner_alt' => $this->banner_alt,
            'link_url' => $this->link_url,
            'button_text' => $this->button_text,
            'status' => $this->status,
            'starts_at' => null,
            'ends_at' => null,
            'channels' => $this->channels,
            'audience_roles' => $this->audience_roles,
            'placement_pages' => $this->placement_pages,
            'theme' => $this->theme,
            'popup_settings' => $this->popup_settings,
            'targeting' => [],
        ]);
        $preview->applyDefaults();
        $preview->syncLegacyColumns();
        $preview->setRelation('category', $categories->firstWhere('id', $this->category_id));

        return $preview;
    }

    public function addUser(int $id): void
    {
        $user = User::find($id);
        if (! $user) {
            return;
        }

        if (! in_array($user->id, $this->user_ids, true)) {
            $this->user_ids[] = $user->id;
        }

        $this->userSearch = '';
    }

    public function removeUser(int $id): void
    {
        $this->user_ids = array_values(array_filter($this->user_ids, fn ($value) => (int) $value !== $id));
    }

    public function clearTargeting(): void
    {
        $this->reset(['parent_agent_ids', 'agent_ids', 'sub_agent_ids', 'user_ids', 'has_active_service', 'has_no_service', 'wallet_min', 'wallet_max', 'joined_from', 'joined_to', 'userSearch']);
    }
}
