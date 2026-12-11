<?php

namespace App\View\Components\Announcements;

use App\Services\Announcements\AnnouncementDisplay;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class TopBar extends Component
{
    public ?array $bar;

    public function __construct(AnnouncementDisplay $display)
    {
        $this->bar = $display->bar();
    }

    public function render(): View
    {
        return view('components.announcements.top-bar');
    }
}
