<?php

namespace App\Livewire\Agent;

use App\Dashboard\DashboardScope;
use App\Livewire\Concerns\ManagesDashboardFilters;
use App\Services\Dashboard\DashboardService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('داشبورد نماینده | همراه سیمرغ')]
#[Layout('layouts.agent')]
class Dashboard extends Component
{
    use ManagesDashboardFilters;

    public string $expiryWindow = '7';

    public string $accountView = 'expiring';

    public function mount(): void
    {
        $user = Auth::user();

        abort_unless($user && in_array($user->role, ['agent', 'sub_agent'], true), 403);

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
        return DashboardScope::forReseller(Auth::user());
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

        return view('livewire.agent.dashboard', [
            'payload' => $payload,
            'range' => $period,
            'error' => $this->loadError ?? $error,
            'expiryWindow' => $this->expiryWindow,
            'accountView' => $this->accountView,
        ]);
    }
}
