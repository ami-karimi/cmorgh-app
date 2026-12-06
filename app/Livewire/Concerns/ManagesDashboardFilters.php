<?php

namespace App\Livewire\Concerns;

use App\Dashboard\DashboardScope;
use App\Dashboard\Period;
use App\Services\Dashboard\DashboardService;
use Livewire\Attributes\Url;

/**
 * Shared period filter / refresh behaviour for the admin and reseller
 * dashboards. Keeping it here guarantees both dashboards interpret
 * "امروز" / "۷ روز اخیر" / a custom Jalali range identically.
 */
trait ManagesDashboardFilters
{
    // A sales dashboard that opens on an empty "today" chart is not useful;
    // the last seven days is the smallest window that always carries signal.
    #[Url(as: 'period')]
    public string $period = 'last7';

    #[Url(as: 'from')]
    public string $customFrom = '';

    #[Url(as: 'to')]
    public string $customTo = '';

    public ?string $loadError = null;

    abstract protected function dashboardScope(): DashboardScope;

    public function setPeriod(string $key): void
    {
        $this->period = Period::normalizeKey($key);
        $this->loadError = null;
    }

    public function applyCustomRange(): void
    {
        $this->resetErrorBag('customRange');

        $range = Period::custom($this->customFrom, $this->customTo);

        if (! $range) {
            $this->addError('customRange', 'بازه تاریخ معتبر نیست؛ تاریخ شروع و پایان را از تقویم انتخاب کنید (حداکثر یک سال).');

            return;
        }

        $this->customFrom = $range->jalaliFrom();
        $this->customTo = $range->jalaliTo();
        $this->period = 'custom';
        $this->loadError = null;
    }

    public function refresh(): void
    {
        try {
            app(DashboardService::class)->refresh($this->dashboardScope(), $this->resolvePeriod());
            $this->loadError = null;
            $this->dispatch('dashboard-refreshed');
            $this->dispatch('toast', type: 'success', title: 'به‌روزرسانی شد', message: 'آمار داشبورد با آخرین داده‌های سیستم بازخوانی شد.');
        } catch (\Throwable $e) {
            report($e);
            $this->loadError = 'به‌روزرسانی انجام نشد. دوباره تلاش کنید.';
        }
    }

    protected function resolvePeriod(): Period
    {
        if ($this->period === 'custom') {
            return Period::custom($this->customFrom, $this->customTo) ?? Period::resolve('this_month');
        }

        return Period::resolve($this->period);
    }
}
