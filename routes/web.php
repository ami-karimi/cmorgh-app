<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use App\Http\Controllers\Admin\BackupDownloadController;
use App\Livewire\Admin\BackupManager;


Route::get('/', [\App\Http\Controllers\WelcomeController::class,'index'])->name('main');

Route::get('/downloads', \App\Livewire\User\DownloadLibrary::class)->name('downloads.index');
Route::get('/downloads/{slug}/file', [\App\Http\Controllers\DownloadCenterController::class, 'download'])->middleware('throttle:60,1')->name('downloads.file');
Route::get('/downloads/{slug}', [\App\Http\Controllers\DownloadCenterController::class, 'show'])->name('downloads.show');

Route::get('/sub/{hash}', \App\Livewire\User\PublicAccountView::class)->middleware('throttle:60,1')->name('public.account.show');

// Announcement display/click telemetry. Public so guests can report the
// login-page banner/popup they actually saw; the controller re-checks audience
// eligibility and the stats service dedupes every event at the database level.
Route::post('/announcements/{announcement}/event', \App\Http\Controllers\AnnouncementEventController::class)
    ->middleware('throttle:120,1')
    ->name('announcements.event');

// V2Ray subscription content. Opaque token, public by design (client apps poll
// it without cookies), rate limited, and proxied through the panel server-side.
Route::get('/v2ray/sub/{token}', [\App\Modules\V2ray\Http\Controllers\SubscriptionController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('v2ray.subscription');

// Human readable status page for the same opaque token (no login required).
Route::get('/v2ray/status/{token}', \App\Livewire\User\V2raySubscriptionStatus::class)
    ->middleware('throttle:30,1')
    ->name('v2ray.status');

// One-click login from the Android app's "open panel" button. The token is
// the short-lived mobile_tokens token returned by the mobile API.
Route::get('/t/{token}', \App\Http\Controllers\MobilePanelLoginController::class)
    ->middleware('throttle:30,1')
    ->name('mobile.panel.login');

// One-click login from the Telegram bot. The token is random, hashed at rest,
// short-lived, single-use, and rate-limited.
Route::get('/telegram/panel-login/{token}', \App\Http\Controllers\TelegramPanelLoginController::class)
    ->middleware('throttle:10,1')
    ->name('telegram.panel.login');


Route::middleware('guest')->group(function () {
    Route::get('/login', \App\Livewire\Auth\Login::class)->name('login');

});

use Illuminate\Support\Facades\File;

Route::get('/download-wg/{profile}', function ($profile) {
    // این مسیر عمداً عمومی است تا کاربر بدون ورود کانفیگ را بگیرد.
    // فقط نام فایل اعتبارسنجی می‌شود تا path traversal و فایل‌های غیرکانفیگ مسدود شوند.
    $profile = basename((string) $profile);
    if (! preg_match('/^[A-Za-z0-9_-]{1,80}$/', $profile)) {
        abort(404, 'فایل کانفیگ یافت نشد.');
    }

    $path = public_path('configs/' . $profile . '.conf');

    if (!File::exists($path)) {
        abort(404, 'فایل کانفیگ یافت نشد.');
    }

    $headers = [
        'Content-Type' => 'application/octet-stream',
        'Cache-Control' => 'no-store, no-cache',
        'X-Content-Type-Options' => 'nosniff',
    ];

    return response()->download($path, $profile . '.conf', $headers);
})->middleware('throttle:60,1')->name('download.wg.config');



Route::middleware(['auth'])->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();

        $request->session()->regenerateToken();
        return redirect('/login');
    })->name('logout');

    Route::post('/impersonation/leave', [\App\Http\Controllers\ImpersonationController::class, 'leave'])->name('impersonation.leave');
    Route::get('/dashboard', function () {
        return redirect(auth()->user()->dashboard_url);
    })->name('user.dashboard');

    Route::get('/support', \App\Livewire\User\SupportCenter::class)->middleware('auth')->name('support.index');

    Route::get('/announcements', \App\Livewire\Shared\AnnouncementCenter::class)->name('announcements.center');

});

Route::middleware(['auth', 'is_customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();

        $request->session()->regenerateToken();
        return redirect('/login');
    })->name('logout');

    Route::get('/dashboard', \App\Livewire\Customer\Dashboard::class)->name('dashboard');
    Route::get('/services', \App\Livewire\Customer\Dashboard::class)->name('services');
    Route::get('/services/{id}/renew', \App\Livewire\Shared\RenewServicePage::class)->name('services.renew');
    Route::get('/account', \App\Livewire\Customer\Account::class)->name('account');
    Route::get('/my-orders', \App\Livewire\Customer\MyOrders::class)->name('orders');
    Route::get('/wallet', \App\Livewire\Customer\Wallet::class)->name('wallet');

});

 Route::get('/store', \App\Livewire\Store\Storefront::class)->name('store.index');
 Route::get('/tutorials', \App\Livewire\User\ConnectionGuide::class)->name('tutorials.index');

Route::middleware(['auth', 'is_reseller'])->prefix('reseller')->name('reseller.')->group(function () {

    Route::post('/logout', function (Request $request) {
        Auth::logout();
        $request->session()->invalidate();

        $request->session()->regenerateToken();
        return redirect('/login');
    })->name('logout');

    Route::get('/',\App\Livewire\Agent\Dashboard::class)->name('dashboard');
    Route::get('/customers',\App\Livewire\Agent\CustomerManager::class)->name('customers');
    Route::get('/settings',\App\Livewire\Agent\AgentSettingsManager::class)->name('settings');
    Route::get('/financial',\App\Livewire\Agent\FinancialManager::class)->name('financial');
    Route::get('/account/accounts', \App\Livewire\Agent\AccountManager::class)->name('accounts.index');
    Route::get('/v2ray', \App\Livewire\Agent\V2ray\ServiceList::class)->name('v2ray.index');
    Route::get('/profile', \App\Livewire\Agent\ProfileSettings::class)->name('profile.show');
    Route::get('/store-order', \App\Livewire\Agent\AgentOrdersManager::class)->name('store.orders');
    Route::get('/sub-agents', \App\Livewire\Agent\SubAgentManager::class)->name('sub-agents');
    Route::get('/account/create/{customer_id?}', \App\Livewire\Agent\AccountCreate::class)->name('accounts.create');
    Route::get('/users/{id}', \App\Livewire\Agent\UserDetails::class)->name('users.show');
    Route::get('/account/{id}/renew', \App\Livewire\Shared\RenewServicePage::class)->name('accounts.renew');
    Route::get('/account/{id}', \App\Livewire\Agent\AccountDetail::class)->name('accounts.show');
});


Route::middleware(['auth', 'is_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/',\App\Livewire\Admin\Dashboard::class)->name('dashboard');
    Route::get('/tutorial', \App\Livewire\Admin\TutorialManager::class)->name('tutorial');
    Route::get('/downloads', \App\Livewire\Admin\DownloadCenter::class)->name('downloads');
    Route::get('/store-orders', \App\Livewire\Admin\StoreOrdersManager::class)->name('store.orders');
    Route::get('/promotions', \App\Livewire\Admin\PromotionsManager::class)->name('promotions');
    Route::get('/managers/list',\App\Livewire\Admin\ManagerList::class)->name('managers.list');
    Route::get('/managers/create',\App\Livewire\Admin\ManagerCreate::class)->name('managers.create');
    Route::get('/managers/{manager}/edit', \App\Livewire\Admin\ManagerEdit::class)->name('managers.edit');
    Route::get('/announcements', \App\Livewire\Admin\AnnouncementsManager::class)->name('announcements');
    Route::get('/announcements/create', \App\Livewire\Admin\AnnouncementEditor::class)->name('announcements.create');
    Route::get('/announcements/{announcement}/edit', \App\Livewire\Admin\AnnouncementEditor::class)->name('announcements.edit');
    Route::get('/announcements/{announcement}/stats', \App\Livewire\Admin\AnnouncementStatsPage::class)->name('announcements.stats');
    Route::post('/announcements/media', [\App\Http\Controllers\Admin\AnnouncementMediaController::class, 'store'])->name('announcements.media.store');
    Route::get('/support', \App\Livewire\Admin\SupportManager::class)->name('support');
    Route::get('/financial-transactions', \App\Livewire\Admin\AdminFinancialManager::class)->name('financial');
    Route::get('/payment-methods', \App\Livewire\Admin\AdminPaymentMethods::class)->name('payment.methods');
    Route::get('/system-monitor', \App\Livewire\Admin\SystemMonitor::class)->name('system.monitor');
    Route::get('/system-check', \App\Livewire\Admin\SystemCheck::class)->name('system.check');

    // System Reconciliation & Cleanup Center
    Route::get('/reconciliation', \App\Livewire\Admin\ReconciliationCenter::class)->name('reconciliation.index');
    Route::get('/cleanup', \App\Livewire\Admin\CleanupCenter::class)->name('cleanup.index');
    Route::get('/reconciliation/export', [\App\Http\Controllers\Admin\ReconciliationExportController::class, 'issues'])->name('reconciliation.export');
    Route::get('/cleanup/export', [\App\Http\Controllers\Admin\ReconciliationExportController::class, 'cleanup'])->name('cleanup.export');
    Route::get('/reconciliation/settings', \App\Livewire\Admin\ReconciliationSettingsPage::class)->name('reconciliation.settings');
    Route::get('/dns-infrastructure', \App\Livewire\Admin\DnsInfrastructure::class)->name('dns.infrastructure');
    Route::get('/charge/list',\App\Livewire\Admin\ChargeManager::class)->name('charge.list');
    Route::get('/nas/list',\App\Livewire\Admin\ServerManager::class)->name('nas.list');

    // V2Ray (3x-ui) module — servers live in the dedicated xui_servers table.
    Route::prefix('v2ray')->name('v2ray.')->group(function () {
        Route::get('/', \App\Livewire\Admin\V2ray\Dashboard::class)->name('dashboard');
        Route::get('/bulk', \App\Livewire\Admin\V2ray\BulkManager::class)->name('bulk');
        Route::get('/servers', \App\Livewire\Admin\V2ray\ServerManager::class)->name('servers');
        Route::get('/servers/{server}', \App\Livewire\Admin\V2ray\InboundManager::class)->name('inbounds');
        Route::get('/accounts', \App\Livewire\Admin\V2ray\AccountManager::class)->name('accounts');
        Route::get('/plans', \App\Livewire\Admin\V2ray\PlanManager::class)->name('plans');
        Route::get('/subscriptions', \App\Livewire\Admin\V2ray\SubscriptionManager::class)->name('subscriptions');
        Route::get('/reports', \App\Livewire\Admin\V2ray\ReportCenter::class)->name('reports');
    });
    Route::get('/groups/list',\App\Livewire\Admin\GroupManager::class)->name('groups.list');
    Route::get('/accounts/list',\App\Livewire\Admin\AccountManager::class)->name('accounts.list');
    Route::get('/accounts/activity',\App\Livewire\Admin\ActivityLogManager::class)->name('accounts.logs');
    Route::get('/accounts/create',\App\Livewire\Admin\AccountCreate::class)->name('accounts.create');
    Route::get('/accounts/{id}/renew', \App\Livewire\Shared\RenewServicePage::class)->name('accounts.renew');
    Route::get('/accounts/{id}',\App\Livewire\Admin\AccountDetails::class)->name('accounts.show');
    Route::get('/users',\App\Livewire\Admin\UserManager::class)->name('users.index');
    Route::prefix('radius')->name('radius.')->group(function () {
        Route::get('/overview', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('overview');
        Route::get('/sessions', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('sessions');
        Route::get('/authentication', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('authentication');
        Route::get('/accounting', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('accounting');
        Route::get('/nas', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('nas');
        Route::get('/policies', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('policies');
        Route::get('/multilogin', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('multilogin');
        Route::get('/infrastructure', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('infrastructure');
        Route::get('/performance', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('performance');
        Route::get('/cache', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('cache');
        Route::get('/workers', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('workers');
        Route::get('/health', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('health');
        Route::get('/configuration', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('configuration');
        Route::get('/audit', \App\Livewire\Admin\Radius\RadiusCenter::class)->name('audit');
    });

    Route::get('/settings',\App\Livewire\Admin\SiteSettings::class)->name('settings');
    Route::get('/notification-settings',\App\Livewire\Admin\NotificationSettings::class)->name('notifications.settings');
    Route::get('/manage-charges',\App\Livewire\Admin\ManageCharges::class)->name('manage_charges');
    Route::get('/users/{id}',\App\Livewire\Admin\UserDetails::class)->name('users.show');
    Route::get('/backups', BackupManager::class)->name('backups');

    Route::get('/backups/{backup}/download', BackupDownloadController::class)
        ->middleware('signed')
        ->name('backups.download');


});
