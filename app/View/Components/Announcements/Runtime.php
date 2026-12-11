<?php

namespace App\View\Components\Announcements;

use App\Services\Announcements\AnnouncementDisplay;
use App\Support\PersianNumber;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Runtime extends Component
{
    public ?array $popup;

    public function __construct(AnnouncementDisplay $display)
    {
        $this->popup = $display->popup();
    }

    public function render(): View
    {
        return view('components.announcements.runtime');
    }
}
