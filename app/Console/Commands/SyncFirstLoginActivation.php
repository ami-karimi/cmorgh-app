<?php

namespace App\Console\Commands;

use App\Models\Accounts;
use App\Services\Renewal\FirstLoginActivationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SyncFirstLoginActivation extends Command
{
    protected $signature = 'vpn:sync-first-login {--limit=500 : Maximum accounts per run}';

    protected $description = 'Convert RADIUS first_login markers into real expiration dates';

    public function handle(FirstLoginActivationService $service): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $processed = 0;
        $changed = 0;

        Accounts::query()
            ->where('expire_set', 0)
            ->whereHas('group')
            ->where(function ($query) {
                $query->whereNotNull('expire_date')
                    ->orWhere(function ($firstLoginOnly) {
                        $firstLoginOnly->whereNotNull('first_login')
                            ->whereHas('group', fn ($group) => $group->where('first_login', 1));
                    });
            })
            ->with('group')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (Accounts $account) use ($service, &$changed, &$processed) {
                $processed++;

                // Only log recent activations; normalizing years-old rows must
                // not pollute the activity timeline with today's timestamp.
                $recent = $account->first_login
                    && CarbonImmutable::parse($account->first_login)->greaterThan(now()->subMinutes(15));

                if ($service->activate($account, null, (bool) $recent)) {
                    $changed++;
                }
            });

        $this->info("First-login sync: {$processed} checked, {$changed} updated.");

        return Command::SUCCESS;
    }
}
