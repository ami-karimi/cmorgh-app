<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Jobs\BackupDatabaseJob;
use App\Jobs\BackupMikroTikJob;
use App\Jobs\CleanupOldBackupsJob;
use App\Models\BackupSetting;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\ProcessBankMessages;

/*
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
*/

Schedule::command('vpn:sync-wg-usage')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/wireguard_sync.log'));

Schedule::command('orders:fulfill-paid')->everyMinute()->withoutOverlapping()->onOneServer();

Schedule::command('backups:dispatch-due')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();


Schedule::command('bank:sync-payment')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();



Schedule::command('vpn:xui-sync')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/v2ray_sync.log'));

Schedule::command('vpn:xui-poll')
    ->everyTwoMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('vpn:xui-alerts')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('vpn:xui-cleanup')
    ->dailyAt('04:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/v2ray_cleanup.log'));

// Per-user/agent V2Ray expiry and traffic alerts (in-app + Telegram DM).
Schedule::command('v2ray:notify-alerts')
    ->dailyAt('09:00')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('vpn:sync-radius-usage')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/radius_sync.log'));


Schedule::command('vpn:clear-radius')
    ->everySixHours()
    ->withoutOverlapping()
    ->onOneServer();


Schedule::call(function () {
    $settings = BackupSetting::current();

    if (! $settings->enabled) {
        return;
    }

    if ($settings->database_enabled) {
        BackupDatabaseJob::dispatch(now()->toDateTimeString())->onQueue('backups');
    }

    if ($settings->mikrotik_enabled) {
        $modelClass = config('backup.device_model');
        $activeColumn = 'is_enabled';

        $modelClass::query()
            ->when($activeColumn, fn ($q) => $q->where($activeColumn, true))
            ->pluck('id')
            ->each(fn ($id) => BackupMikroTikJob::dispatch($id, now()->toDateTimeString())
                ->onQueue('backups'));
    }
})
    ->dailyAt('03:00')
    ->name('daily-backups')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::job(new CleanupOldBackupsJob)
    ->dailyAt('04:30')
    ->name('cleanup-old-backups')
    ->withoutOverlapping()
    ->onOneServer();

// Staged Telegram delivery copies are temporary: drop abandoned files and
// close deliveries left behind by a crashed worker.
Schedule::command('backups:prune-telegram-staging')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();


Schedule::command('vpn:disable-expired')->dailyAt('00:00')->onOneServer();

// Reconciliation Center: detect daily, scan cleanup candidates, never auto-delete.
Schedule::command("reconciliation:run")
    ->dailyAt("02:30")
    ->when(fn () => (bool) config("reconciliation.enabled", true))
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path("logs/reconciliation.log"));

Schedule::command("cleanup:scan")
    ->dailyAt("03:15")
    ->when(fn () => (bool) config("reconciliation.enabled", true) && (bool) config("reconciliation.cleanup.enabled", true))
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path("logs/cleanup_scan.log"));

Schedule::call(function () {
    app(\App\Services\Reconciliation\ReconciliationRunService::class)->markStaleRuns();
})->hourly()->name("reconciliation-stale-runs");