<?php

namespace App\Livewire\Admin;

use App\Dashboard\DashboardScope;
use App\Livewire\Concerns\ManagesDashboardFilters;
use App\Services\Dashboard\DashboardService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('داشبورد هوشمند | همراه سیمرغ')]
#[Layout('layouts.admin')]
class Dashboard extends Component
{
    use ManagesDashboardFilters;

    /** Expiry window tab inside the VPN accounts section: today | tomorrow | 3 | 7 */
    public string $expiryWindow = '7';

    /** Which list the accounts section shows: expiring | expired */
    public string $accountView = 'expiring';

    public function mount(): void
    {
        abort_unless(Auth::check() && in_array(Auth::user()->role, ['admin', 'manager'], true), 403);

        $this->expiryWindow = in_array($this->expiryWindow, ['today', 'tomorrow', '3', '7'], true) ? $this->expiryWindow : '7';
    }

    public function setExpiryWindow(string $window): void
    {
        $this->expiryWindow = in_array($window, ['today', 'tomorrow', '3', '7'], true) ? $window : '7';
    }

    public function setAccountView(string $view): void
    {
        $this->accountView = $view === 'expired' ? 'expired' : 'expiring';
    }

    protected function dashboardScope(): DashboardScope
    {
        return DashboardScope::admin();
    }

    public function render()
    {
        $period = $this->resolvePeriod();
        $payload = null;
        $error = null;

        try {
            $payload = app(DashboardService::class)->payload($this->dashboardScope(), $period);
        } catch (\Throwable $e) {
            report($e);
            $error = 'دریافت اطلاعات داشبورد با خطا مواجه شد. جزئیات در گزارش سیستم ثبت شد.';
        }

        return view('livewire.admin.dashboard', [
            'payload' => $payload,
            'range' => $period,
            'error' => $this->loadError ?? $error,
            'expiryWindow' => $this->expiryWindow,
            'accountView' => $this->accountView,
        ]);
    }
}
