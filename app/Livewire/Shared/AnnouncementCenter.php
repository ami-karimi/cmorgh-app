<?php

namespace App\Livewire\Shared;

use App\Models\Announcement;
use App\Services\Announcements\AnnouncementDisplay;
use App\Services\Announcements\AnnouncementPresenter;
use App\Services\Announcements\AnnouncementStateStore;
use App\Services\Announcements\AnnouncementStats;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Livewire\Component;
use Livewire\WithPagination;

class AnnouncementCenter extends Component
{
    use WithPagination;

    public string $tab = 'all';
    public string $search = '';
    public string $categoryFilter = 'all';
    public int $perPage = 8;

    public bool $showModal = false;
    public ?array $selected = null;

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function updatedTab(): void { $this->resetPage(); }
    public function updatedSearch(): void { $this->resetPage(); }
    public function updatedCategoryFilter(): void { $this->resetPage(); }

    public function open(int $id): void
    {
        $announcement = $this->allowedAnnouncements()->firstWhere('id', $id);
        if (! $announcement) {
            abort(404);
        }

        $user = auth()->user();
        app(AnnouncementStats::class)->record($announcement, 'content_read', $user, null, null, true);

        $state = app(AnnouncementStateStore::class)->forUser($user, [$id])[$id] ?? [];
        $this->selected = app(AnnouncementPresenter::class)->card($announcement, true);
        $this->selected['content'] = $announcement->safe_content;
        $this->selected['read'] = ($state['read_at'] ?? null) !== null || $this->selected['read'];
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->selected = null;
    }

    public function markRead(int $id): void
    {
        $announcement = $this->allowedAnnouncements()->firstWhere('id', $id);
        if (! $announcement) {
            return;
        }

        app(AnnouncementStats::class)->record($announcement, 'content_read', auth()->user(), null, null, true);
    }

    public function markAllRead(): void
    {
        $user = auth()->user();
        $display = app(AnnouncementDisplay::class);
        $items = $display->centerItems($user);
        $read = $display->readIds($user, $items->pluck('id')->all());
        $stats = app(AnnouncementStats::class);

        foreach ($items as $announcement) {
            if (! in_array($announcement->id, $read, true)) {
                $stats->record($announcement, 'content_read', $user, null, null, true);
            }
        }

        session()->flash('success', 'همه اطلاعیه‌ها خوانده‌شده شدند.');
    }

    public function render()
    {
        $user = auth()->user();
        abort_unless($user, 403);

        $display = app(AnnouncementDisplay::class);
        $all = $display->centerItems($user);
        $readIds = $display->readIds($user, $all->pluck('id')->all());

        $base = $all->map(fn (Announcement $announcement) => [
            'announcement' => $announcement,
            'read' => in_array($announcement->id, $readIds, true),
        ]);

        if (in_array($this->tab, ['unread', 'read'], true)) {
            $wanted = $this->tab === 'read';
            $base = $base->filter(fn (array $item) => $item['read'] === $wanted)->values();
        }

        if (trim($this->search) !== '') {
            $term = mb_strtolower(trim($this->search));
            $base = $base->filter(function (array $item) use ($term) {
                $announcement = $item['announcement'];

                return str_contains(mb_strtolower($announcement->title), $term)
                    || str_contains(mb_strtolower((string) $announcement->short_description), $term)
                    || str_contains(mb_strtolower($announcement->plain_content), $term);
            })->values();
        }

        if ($this->categoryFilter !== 'all') {
            $base = $base->filter(fn (array $item) => (string) $item['announcement']->category_id === (string) $this->categoryFilter)->values();
        }

        $page = Paginator::resolveCurrentPage('page');
        $paginator = new LengthAwarePaginator(
            $base->slice(($page - 1) * $this->perPage, $this->perPage)->values(),
            $base->count(),
            $this->perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        );

        $presenter = app(AnnouncementPresenter::class);
        $items = collect($paginator->items())
            ->map(fn (array $item) => $presenter->card($item['announcement'], $item['read']))
            ->all();

        $categories = $all->map(fn (Announcement $announcement) => $announcement->category)->filter()->unique('id')->values();

        $layout = match ($user->role) {
            'admin', 'manager' => 'layouts.admin',
            'agent', 'sub_agent' => 'layouts.agent',
            default => 'layouts.customer',
        };

        return view('livewire.shared.announcement-center', [
            'announcements' => $items,
            'paginator' => $paginator,
            'categories' => $categories,
            'unreadCount' => $base->filter(fn (array $item) => ! $item['read'])->count(),
            'allUnreadCount' => $display->unreadCount($user),
            'totalCount' => $all->count(),
            'selected' => $this->selected,
        ])->layout($layout)->title('مرکز اطلاعیه‌ها | همراه سیمرغ');
    }

    /** @return \Illuminate\Support\Collection<int, Announcement> */
    private function allowedAnnouncements()
    {
        return app(AnnouncementDisplay::class)->centerItems(auth()->user());
    }
}
