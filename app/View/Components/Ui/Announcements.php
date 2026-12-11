<?php

namespace App\View\Components\Ui;

use App\Models\Announcement;
use App\Services\Announcements\AnnouncementDisplay;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Announcements extends Component
{
    public Collection $announcements;

    public function __construct(AnnouncementDisplay $display)
    {
        $this->announcements = $display->centerItems(auth()->user())->take(5)->values();
    }

    public function render(): View
    {
        return view('components.ui.announcements');
    }
}
