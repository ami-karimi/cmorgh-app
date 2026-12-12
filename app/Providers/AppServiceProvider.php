<?php

namespace App\Providers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use App\Models\User;
use App\Models\StoreOrder;
use App\Models\Financial;
use App\Models\Accounts;
use App\Models\Nas;
use App\Models\SupportTicket;
use App\Observers\DashboardCacheObserver;
use App\Observers\UserObserver;
use App\Observers\FinancialObserver;
use App\Observers\StoreOrderObserver;
use App\Observers\AccountObserver;
use App\Observers\SupportTicketObserver;
use App\Observers\TopupRequestObserver;
use App\Observers\BackupObserver;
use App\Events\TicketCreated;
use App\Events\TicketReplied;
use App\Events\TicketStatusChanged;
use App\Events\StoreOrderCreated;
use App\Events\StoreOrderChanged;
use App\Events\UserRegistered;
use App\Events\UserBlocked;
use App\Events\UserRoleChanged;
use App\Events\TopupRequestStatusChanged;
use App\Events\BankPaymentNeedsReview;
use App\Events\BackupFailed;
use App\Listeners\SendTicketTelegramNotification;
use App\Listeners\SendOrderTelegramNotification;
use App\Listeners\SendUserTelegramNotification;
use App\Listeners\SendPaymentTelegramNotification;
use App\Listeners\SendBackupTelegramNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Contracts\WireGuardInfoProvider::class, function () {
            return new \App\Services\WireGuard\MikrotikWireGuardInfoProvider();
        });

        if (file_exists(app_path('Helper/Helper.php'))) {
            require_once app_path('Helper/Helper.php');
        }

        $this->app->singleton(\App\Services\Reconciliation\ReconciliationSettings::class);

        // One audience/display resolver per request: it memoizes service and
        // wallet lookups used by targeting and by the layout components.
        $this->app->singleton(\App\Services\Announcements\AnnouncementAudience::class);
        $this->app->singleton(\App\Services\Announcements\AnnouncementDisplay::class);
        $this->app->singleton(\App\Services\Announcements\AnnouncementPresenter::class);
        $this->app->singleton(\App\Services\Announcements\AnnouncementStateStore::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        Carbon::setLocale('fa');

        // Panel-wide entry point. It mirrors IsAdmin and is the ability every
        // navigation item resolves to unless a module provides a narrower gate.
        Gate::define('admin.access', fn (User $user) => (int) $user->is_active === 1
            && in_array($user->role, ['admin', 'manager'], true));

        Gate::define('radius.view', fn (User $user) => in_array($user->role, ['admin', 'manager'], true));
        Gate::define('radius.manage', fn (User $user) => $user->role === 'admin');
        Gate::define('radius.audit', fn (User $user) => in_array($user->role, ['admin', 'manager'], true));
        Gate::define('radius.tools', fn (User $user) => $user->role === 'admin');

        // Account management module. Managers may read, filter, export and run
        // every non-destructive batch; permanent deletion stays admin-only.
        Gate::define('accounts.manage', fn (User $user) => (int) $user->is_active === 1
            && in_array($user->role, ['admin', 'manager'], true));
        Gate::define('accounts.export', fn (User $user) => (int) $user->is_active === 1
            && in_array($user->role, ['admin', 'manager'], true));
        // Permanent deletion is available to the panel staff (admin + manager):
        // the panel owner usually signs in with the manager role. It is still
        // guarded by a confirmation dialog, an audit row and an explicit
        // "delete server config" opt-in.
        Gate::define('accounts.bulk.delete', fn (User $user) => (int) $user->is_active === 1
            && in_array($user->role, ['admin', 'manager'], true));

        // Announcement & campaign module. Managers can operate the module;
        // raw HTML editing is an explicit admin-only capability.
        Gate::define('announcements.manage', fn (User $user) => (int) $user->is_active === 1
            && in_array($user->role, ['admin', 'manager'], true));
        Gate::define('announcements.raw_html', fn (User $user) => (int) $user->is_active === 1
            && $user->role === 'admin');

        // Livewire only replays a small persistent-middleware list on /livewire/update.
        Livewire::addPersistentMiddleware(\App\Http\Middleware\IsAdmin::class);
        Livewire::addPersistentMiddleware(\App\Http\Middleware\IsReseller::class);
        Livewire::addPersistentMiddleware(\App\Http\Middleware\IsCustomer::class);

        User::observe(UserObserver::class);
        Financial::observe(FinancialObserver::class);
        StoreOrder::observe(StoreOrderObserver::class);
        Accounts::observe(AccountObserver::class);
        Accounts::observe(\App\Observers\ServiceLifecycleObserver::class);
        SupportTicket::observe(SupportTicketObserver::class);
        \App\Models\TopupRequest::observe(TopupRequestObserver::class);
        \App\Models\Backup::observe(BackupObserver::class);

        // Operational alerts are registered explicitly so the mapping is
        // reviewable in one place and does not depend on event discovery.
        Event::listen(TicketCreated::class, SendTicketTelegramNotification::class);
        Event::listen(TicketReplied::class, SendTicketTelegramNotification::class);
        Event::listen(TicketStatusChanged::class, SendTicketTelegramNotification::class);
        Event::listen(StoreOrderCreated::class, SendOrderTelegramNotification::class);
        Event::listen(StoreOrderChanged::class, SendOrderTelegramNotification::class);
        Event::listen(UserRegistered::class, SendUserTelegramNotification::class);
        Event::listen(UserBlocked::class, SendUserTelegramNotification::class);
        Event::listen(UserRoleChanged::class, SendUserTelegramNotification::class);
        Event::listen(TopupRequestStatusChanged::class, SendPaymentTelegramNotification::class);
        Event::listen(BankPaymentNeedsReview::class, SendPaymentTelegramNotification::class);
        Event::listen(BackupFailed::class, SendBackupTelegramNotification::class);

        // Any write that changes a dashboard number must invalidate the cached
        // dashboard payload immediately (see App\Dashboard\DashboardCache).
        $dashboardCacheObserver = DashboardCacheObserver::class;
        StoreOrder::observe($dashboardCacheObserver);
        Financial::observe($dashboardCacheObserver);
        Accounts::observe($dashboardCacheObserver);
        SupportTicket::observe($dashboardCacheObserver);
        Nas::observe($dashboardCacheObserver);
        User::observe($dashboardCacheObserver);

        View::composer('layouts.customer', function ($view) {
            $host = request()->getHost();
            $host = str_replace('www.', '', $host);

            $agent = \Illuminate\Support\Facades\Schema::hasTable('users')
                ? User::where('custom_domain', $host)
                    ->where('domain_status', 'approved')
                    ->first()
                : null;

            if(Auth::user()){
                $agent = auth()->user()->parentAgent;
            }


            if ($agent) {
                $brand_name = $agent->brand_name ?? 'پنل کاربری';
                $brand_logo = $agent->brand_logo ? asset('storage/' . $agent->brand_logo) : null;
            } else {
                $brand_name = setting('SITE_TITLE', 'همراه سیمرغ');
                $brand_logo = setting('SITE_LOGO');
            }

            // ارسال متغیرها به فایل Blade
            $view->with('brand_name', $brand_name)
                ->with('brand_logo', $brand_logo);


        });


        View::composer('layouts.app', function ($view) {
            $host = request()->getHost();
            $host = str_replace('www.', '', $host);

            $agent = \Illuminate\Support\Facades\Schema::hasTable('users')
                ? User::where('custom_domain', $host)
                    ->where('domain_status', 'approved')
                    ->first()
                : null;
            if(Auth::user()){
                $agent = auth()->user()->parentAgent;
            }

            if ($agent) {
                $brand_name = $agent->brand_name ?? 'پنل کاربری';
                $brand_logo = $agent->brand_logo ? asset('storage/' . $agent->brand_logo) : null;
            } else {
                $brand_name = setting('SITE_TITLE', 'همراه سیمرغ');
                $brand_logo = setting('SITE_LOGO');
            }

            // ارسال متغیرها به فایل Blade
            $view->with('brand_name', $brand_name)
                ->with('brand_logo', $brand_logo);


        });



        View::composer('layouts.store', function ($view) {
            $host = request()->getHost();
            $host = str_replace('www.', '', $host);

            $agent = \Illuminate\Support\Facades\Schema::hasTable('users')
                ? User::where('custom_domain', $host)
                    ->where('domain_status', 'approved')
                    ->first()
                : null;
            if(Auth::user()){
                $agent = auth()->user()->parentAgent;
            }

            if ($agent) {
                $brand_name = $agent->brand_name ?? 'پنل کاربری';
                $brand_logo = $agent->brand_logo ? asset('storage/' . $agent->brand_logo) : null;
            } else {
                $brand_name = setting('SITE_TITLE', 'همراه سیمرغ');
                $brand_logo = setting('SITE_LOGO');
            }

            // ارسال متغیرها به فایل Blade
            $view->with('brand_name', $brand_name)
                ->with('brand_logo', $brand_logo);


        });



        View::composer('layouts.admin', function ($view) {
            $pendingOrdersCount = \Illuminate\Support\Facades\Schema::hasTable('store_orders')
                ? StoreOrder::where('status', 'pending')->count()
                : 0;

            $view->with('pendingOrdersCount', $pendingOrdersCount);
        });

        // Admin-panel values override the matching .env values at runtime.
        $this->app->booted(function () {
            try {
                $this->app->make(\App\Services\Reconciliation\ReconciliationSettings::class)->applyToConfig();
            } catch (\Throwable) {
                // A database outage must not break the whole admin panel.
            }
        });

    }
}
