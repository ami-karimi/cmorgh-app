<?php

namespace App\Console\Commands;

use App\Models\Radacct;
use App\Models\RadPostAuth;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class ClearRadius extends Command
{
    protected $signature = 'vpn:clear-radius {--days=90 : Keep sessions newer than this many days}';

    protected $description = 'Delete only old RADIUS accounting/auth history (retention-based, never recent sessions)';

    public function handle()
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = Carbon::now()->subDays($days);

        $sessions = Radacct::whereNotNull('acctstoptime')
            ->where('acctstoptime', '<', $cutoff)
            ->delete();

        $authLogs = RadPostAuth::whereNotNull('created_at')
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info("Deleted {$sessions} old sessions and {$authLogs} old auth logs older than {$days} days.");

        return self::SUCCESS;
    }
}
