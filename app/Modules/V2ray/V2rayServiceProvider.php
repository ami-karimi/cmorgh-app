<?php

namespace App\Modules\V2ray;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Entry point of the V2Ray (3x-ui) module.
 *
 * The module is deliberately self contained: integration, models and the
 * admin/reseller/customer UI all live here or reference this namespace, while
 * the commercial source of truth stays in the existing panel tables.
 */
class V2rayServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(base_path('config/v2ray.php'), 'v2ray');
    }

    public function boot(): void
    {
        $isAdmin = fn (User $user) => $user->role === 'admin';
        $isManagerUp = fn (User $user) => in_array($user->role, ['admin', 'manager'], true);

        // Managers are the panel's trusted staff: they may configure servers,
        // inbounds and plans. Only destructive account deletion stays admin-only.
        Gate::define('v2ray.servers.manage', $isManagerUp);
        Gate::define('v2ray.inbounds.manage', $isManagerUp);
        Gate::define('v2ray.plans.manage', $isManagerUp);
        Gate::define('v2ray.accounts.view', $isManagerUp);
        Gate::define('v2ray.accounts.create', $isManagerUp);
        Gate::define('v2ray.accounts.delete', $isAdmin);
        Gate::define('v2ray.bulk.run', $isManagerUp);
        Gate::define('v2ray.reports.view', $isManagerUp);
        Gate::define('v2ray.settings.manage', $isManagerUp);
        Gate::define('v2ray.reseller.access', fn (User $user) => in_array($user->role, ['agent', 'sub_agent'], true));

        if ($this->app->runningInConsole()) {
            $this->commands([
                \App\Modules\V2ray\Console\Commands\SyncXuiUsage::class,
                \App\Modules\V2ray\Console\Commands\PollXuiServers::class,
                \App\Modules\V2ray\Console\Commands\ScanXuiAlerts::class,
                \App\Modules\V2ray\Console\Commands\CleanupOrphanClients::class,
            ]);
        }
    }
}
