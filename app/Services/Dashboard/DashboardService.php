<?php

namespace App\Services\Dashboard;

use App\Dashboard\DashboardCache;
use App\Dashboard\DashboardScope;
use App\Dashboard\Period;
use Closure;

/**
 * Single entry point used by the dashboard components.
 *
 * The whole payload (metrics + action center) is cached together so a page
 * render, a filter change and a chart re-render always describe the same
 * instant. DashboardCache embeds a data version that observers bump on every
 * relevant write, so entries are invalidated immediately after an order,
 * ticket, wallet or account change instead of waiting for the TTL.
 */
final class DashboardService
{
    public function __construct(
        private readonly DashboardMetricsService $metrics,
        private readonly ActionCenterService $actionCenter,
    ) {}

    /** @return array<string, mixed> */
    public function payload(DashboardScope $scope, Period $period): array
    {
        return DashboardCache::remember($scope, $period, function () use ($scope, $period) {
            $metrics = $this->metrics->build($scope, $period);

            return [
                'metrics' => $metrics,
                'action_center' => $this->actionCenter->build($scope, $period, $metrics),
            ];
        });
    }

    /** Force a recomputation (the dashboard refresh button). */
    public function refresh(DashboardScope $scope, Period $period): void
    {
        DashboardCache::forget($scope, $period);

        if (app()->bound(ServerMonitorService::class)) {
            app(ServerMonitorService::class)->flush();
        }
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public function remember(DashboardScope $scope, Period $period, Closure $callback): array
    {
        return DashboardCache::remember($scope, $period, $callback);
    }
}
