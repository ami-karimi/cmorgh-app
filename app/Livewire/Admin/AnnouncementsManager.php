<?php

namespace App\Livewire\Admin;

use App\Models\Announcement;
use App\Models\AnnouncementCategory;
use App\Models\AnnouncementMedia;
use App\Models\AuditLog;
use App\Services\Announcements\AnnouncementImageService;
use App\Services\Announcements\AnnouncementStats;
use App\Support\PersianNumber;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use RuntimeException;

#[Layout('layouts.admin')]
#[Title('مدیریت اطلاعیه‌ها و تبلیغات | همراه سیمرغ')]
class AnnouncementsManager extends Component
{
    use WithFileUploads, WithPagination;

    public string $tab = 'dashboard';

    public string $search = '';
    public string $statusFilter = 'all';
    public string $channelFilter = 'all';
    public string $categoryFilter = 'all';
    public string $sort = 'priority';
    public int $perPage = 12;

    public ?int $categoryId = null;
    public string $categoryName = '';
    public string $categorySlug = '';
    public string $categoryColor = '#3b82f6';
    public string $categoryDescription = '';
    public string $categoryIcon = 'bell';
    public int $categorySort = 0;
    public bool $categoryActive = true;

    /** @var array<int, mixed> */
    public array $mediaUploads = [];
    public string $mediaAlt = '';

    public function mount(): void
    {
        Gate::authorize('announcements.manage');
        $this->tab = in_array(request()->query('tab'), ['dashboard', 'list', 'categories', 'media'], true)
            ? (string) request()->query('tab')
            : 'dashboard';
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['dashboard', 'list', 'categories', 'media'], true)) {
            return;
        }

        $this->tab = $tab;
        $this->resetPage();
        $this->resetValidation();
    }

    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedStatusFilter(): void { $this->resetPage(); }
    public function updatedChannelFilter(): void { $this->resetPage(); }
    public function updatedCategoryFilter(): void { $this->resetPage(); }
    public function updatedSort(): void { $this->resetPage(); }
    public function updatedPerPage(): void { $this->resetPage(); }

    public function toggleStatus(int $id): void
    {
        Gate::authorize('announcements.manage');

        $announcement = Announcement::findOrFail($id);
        $old = $announcement->status;

        if ($announcement->status === 'published') {
            $announcement->status = 'draft';
        } else {
            $announcement->status = 'published';
            $announcement->published_at = $announcement->published_at ?: now();
        }

        $announcement->save();
        $this->audit('announcement.toggle', $announcement->id, ['status' => $old], ['status' => $announcement->status]);
        session()->flash('success', $announcement->status === 'published' ? 'اطلاعیه منتشر شد.' : 'اطلاعیه از انتشار خارج شد.');
    }

    public function duplicate(int $id): void
    {
        Gate::authorize('announcements.manage');

        $source = Announcement::findOrFail($id);
        $copy = $source->replicate(['impressions_count', 'unique_viewers_count', 'banner_clicks_count', 'cta_clicks_count', 'dismissals_count', 'reads_count']);
        $copy->title = mb_substr($source->title . ' (کپی)', 0, 255);
        $copy->status = 'draft';
        $copy->published_at = null;
        $copy->created_by = auth()->id();
        $copy->updated_by = auth()->id();
        $copy->save();

        $this->audit('announcement.duplicate', $copy->id, [], ['from' => $source->id]);
        session()->flash('success', 'نسخه پیش‌نویس از اطلاعیه ساخته شد.');
        $this->redirect(route('admin.announcements.edit', $copy->id), navigate: true);
    }

    public function delete(int $id): void
    {
        Gate::authorize('announcements.manage');

        $announcement = Announcement::findOrFail($id);
        $this->audit('announcement.delete', $announcement->id, ['title' => $announcement->title], []);
        $announcement->delete();
        session()->flash('success', 'اطلاعیه حذف شد.');
    }

    public function editCategory(int $id): void
    {
        $category = AnnouncementCategory::findOrFail($id);
        $this->categoryId = $category->id;
        $this->categoryName = $category->name;
        $this->categorySlug = $category->slug;
        $this->categoryColor = $category->color;
        $this->categoryDescription = (string) $category->description;
        $this->categoryIcon = $category->icon;
        $this->categorySort = (int) $category->sort_order;
        $this->categoryActive = (bool) $category->is_active;
        $this->tab = 'categories';
        $this->resetValidation();
    }

    public function resetCategoryForm(): void
    {
        $this->reset(['categoryId', 'categoryName', 'categorySlug', 'categoryDescription', 'categoryIcon', 'categoryActive']);
        $this->categoryColor = '#3b82f6';
        $this->categorySort = 0;
        $this->resetValidation();
    }

    public function saveCategory(): void
    {
        Gate::authorize('announcements.manage');

        $slug = trim($this->categorySlug);
        if ($slug === '') {
            $slug = Str::slug($this->categoryName) ?: 'category-' . Str::lower(Str::random(6));
        }
        $slug = Str::slug($slug) ?: 'category-' . Str::lower(Str::random(6));
        $this->categorySlug = $slug;

        $this->validate([
            'categoryName' => ['required', 'string', 'max:120'],
            'categorySlug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/', 'unique:announcement_categories,slug,' . ($this->categoryId ?: 'NULL')],
            'categoryColor' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'categoryDescription' => ['nullable', 'string', 'max:255'],
            'categoryIcon' => ['required', 'in:' . implode(',', array_keys((array) config('announcements.icons', [])))],
            'categorySort' => ['integer', 'min:0', 'max:9999'],
        ]);

        $category = AnnouncementCategory::updateOrCreate(
            ['id' => $this->categoryId],
            [
                'name' => $this->categoryName,
                'slug' => $this->categorySlug,
                'color' => $this->categoryColor,
                'bg_color' => $this->categoryColor . '14',
                'icon' => $this->categoryIcon,
                'description' => $this->categoryDescription ?: null,
                'sort_order' => $this->categorySort,
                'is_active' => $this->categoryActive,
            ]
        );

        $this->audit($this->categoryId ? 'announcement.category.update' : 'announcement.category.create', $category->id, [], ['name' => $category->name]);
        $this->resetCategoryForm();
        session()->flash('success', 'دسته‌بندی ذخیره شد.');
    }

    public function toggleCategory(int $id): void
    {
        Gate::authorize('announcements.manage');
        $category = AnnouncementCategory::findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);
    }

    public function deleteCategory(int $id): void
    {
        Gate::authorize('announcements.manage');
        $category = AnnouncementCategory::withCount('announcements')->findOrFail($id);

        if ($category->announcements_count > 0) {
            session()->flash('error', 'این دسته‌بندی روی ' . PersianNumber::format($category->announcements_count) . ' اطلاعیه استفاده شده و قابل حذف نیست.');
            return;
        }

        $this->audit('announcement.category.delete', $category->id, ['name' => $category->name], []);
        $category->delete();
        session()->flash('success', 'دسته‌بندی حذف شد.');
    }

    public function uploadMedia(AnnouncementImageService $images): void
    {
        Gate::authorize('announcements.manage');

        $this->validate([
            'mediaUploads' => ['required', 'array', 'max:10'],
            'mediaUploads.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144'],
            'mediaAlt' => ['nullable', 'string', 'max:250'],
        ]);

        try {
            foreach ($this->mediaUploads as $upload) {
                $images->storeUploadedFile($upload, auth()->id(), $this->mediaAlt ?: null);
            }
        } catch (RuntimeException $exception) {
            $this->addError('mediaUploads', $exception->getMessage());
            return;
        }

        $this->reset(['mediaUploads', 'mediaAlt']);
        session()->flash('success', 'تصاویر به کتابخانه رسانه اضافه شدند.');
    }

    public function deleteMedia(int $id, AnnouncementImageService $images): void
    {
        Gate::authorize('announcements.manage');
        $media = AnnouncementMedia::findOrFail($id);

        if ($media->isUsed()) {
            session()->flash('error', 'این تصویر در یک اطلاعیه استفاده شده است؛ ابتدا تصویر را از اطلاعیه حذف کنید.');
            return;
        }

        $images->delete($media);
        session()->flash('success', 'تصویر حذف شد.');
    }

    public function render()
    {
        Gate::authorize('announcements.manage');

        $stats = app(AnnouncementStats::class);
        $dashboard = $stats->dashboard();

        $query = Announcement::query()->with('category');

        if (trim($this->search) !== '') {
            $term = '%' . trim($this->search) . '%';
            $query->where(fn ($q) => $q->where('title', 'like', $term)->orWhere('short_description', 'like', $term)->orWhere('content', 'like', $term));
        }

        match ($this->statusFilter) {
            'draft' => $query->where('status', 'draft'),
            'published' => $query->where('status', 'published'),
            'active' => $query->live(),
            'scheduled' => $query->where('status', 'published')->whereNotNull('starts_at')->where('starts_at', '>', now()),
            'expired' => $query->where('status', 'published')->whereNotNull('ends_at')->where('ends_at', '<=', now()),
            'archived' => $query->where('status', 'archived'),
            default => null,
        };

        if ($this->channelFilter !== 'all') {
            $query->whereJsonContains('channels', $this->channelFilter);
        }

        if ($this->categoryFilter !== 'all') {
            $this->categoryFilter === 'none'
                ? $query->whereNull('category_id')
                : $query->where('category_id', (int) $this->categoryFilter);
        }

        match ($this->sort) {
            'newest' => $query->latest('id'),
            'oldest' => $query->oldest('id'),
            'views' => $query->orderByDesc('impressions_count'),
            'title' => $query->orderBy('title'),
            default => $query->orderByDesc('priority')->orderByDesc('id'),
        };

        $announcements = $query->paginate($this->perPage);

        return view('livewire.admin.announcements-manager', [
            'dashboard' => $dashboard,
            'announcements' => $announcements,
            'categories' => AnnouncementCategory::query()->withCount('announcements')->orderBy('sort_order')->orderBy('name')->get(),
            'media' => AnnouncementMedia::query()->latest('id')->limit(36)->get(),
            'channelOptions' => config('announcements.channels', []),
            'statusOptions' => config('announcements.statuses', []),
            'iconOptions' => config('announcements.icons', []),
        ]);
    }

    private function audit(string $action, int $id, array $old, array $new): void
    {
        try {
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'entity' => 'announcement',
                'entity_id' => $id,
                'old_value' => $old,
                'new_value' => $new,
                'ip' => request()->ip(),
            ]);
        } catch (\Throwable) {
            // Audit logging must not block content management.
        }
    }
}
