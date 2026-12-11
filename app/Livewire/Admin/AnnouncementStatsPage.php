<?php

namespace App\Livewire\Admin;

use App\Models\Announcement;
use App\Models\AnnouncementEvent;
use App\Services\Announcements\AnnouncementStats;
use App\Support\JalaliDateTime;
use App\Support\PersianNumber;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('آمار اطلاعیه | همراه سیمرغ')]
class AnnouncementStatsPage extends Component
{
    public Announcement $announcement;
    public int $days = 30;

    public function mount(Announcement $announcement): void
    {
        abort_unless(auth()->check() && auth()->user()->can('announcements.manage'), 403);
        $this->announcement = $announcement->load('category');
    }

    public function updatedDays(): void
    {
        $this->days = max(7, min(180, (int) $this->days));
    }

    public function render()
    {
        $summary = app(AnnouncementStats::class)->summary($this->announcement, $this->days);

        $labels = [];
        $impressions = [];
        $clicks = [];

        foreach ($summary['series'] as $date => $point) {
            $labels[] = JalaliDateTime::display($date, 'm/d');
            $impressions[] = $point['impressions'];
            $clicks[] = $point['clicks'] + $point['cta'];
        }

        $roleLabels = config('announcements.roles', []);
        $roles = [];
        foreach ($summary['roles'] as $role => $events) {
            $roles[] = [
                'role' => $roleLabels[$role] ?? ($role === 'guest' ? 'مهمان' : $role),
                'impressions' => (int) ($events['impression'] ?? 0),
                'clicks' => (int) ($events['banner_click'] ?? 0) + (int) ($events['cta_click'] ?? 0),
                'reads' => (int) ($events['content_read'] ?? 0),
            ];
        }

        return view('livewire.admin.announcement-stats', [
            'summary' => $summary,
            'labels' => $labels,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'roles' => $roles,
            'recentEvents' => AnnouncementEvent::query()->where('announcement_id', $this->announcement->id)->latest('id')->limit(20)->get(),
        ]);
    }
}
