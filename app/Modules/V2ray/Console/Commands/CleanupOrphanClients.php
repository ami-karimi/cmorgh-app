<?php

namespace App\Modules\V2ray\Console\Commands;

use App\Models\Accounts;
use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Console\Command;

/**
 * Removes clients that only exist on the panel.
 *
 * A timed-out create can commit on 3x-ui while the Arta transaction rolls
 * back, leaving a paid-for identity with no local mapping ("arta-<id>-<name>").
 * This command adopts the deterministic naming to find and delete them.
 */
class CleanupOrphanClients extends Command
{
    protected $signature = 'vpn:xui-cleanup {--server= : Only this xui_servers id} {--dry-run : List orphans without deleting} {--force : Also delete identities touched in the last 10 minutes}';

    protected $description = 'Delete orphaned Arta clients left on 3x-ui panels';

    public function handle(): int
    {
        $query = XuiServer::query()->where('is_enabled', true);
        if ($this->option('server')) {
            $query->whereKey((int) $this->option('server'));
        }

        $total = 0;
        $deleted = 0;

        foreach ($query->get() as $server) {
            $result = (new XuiPanelClient($server))->allClients();
            if (! $result->ok || ! is_array($result->data)) {
                $this->error('[' . $server->name . '] ' . $result->message);

                continue;
            }

            foreach ($result->data as $remote) {
                $email = (string) ($remote['email'] ?? '');
                if ($email === '' || ! str_starts_with($email, 'arta-')) {
                    continue;
                }

                if (XuiClient::where('email', $email)->exists()) {
                    continue;
                }

                $total++;

                preg_match('/^arta-(\d+)-/', $email, $match);
                $account = isset($match[1]) ? Accounts::find((int) $match[1]) : null;

                // Never race an in-flight provisioning attempt.
                if (! $this->option('force') && $account && $account->updated_at && $account->updated_at->greaterThan(now()->subMinutes(10))) {
                    $this->warn('[' . $server->name . '] skip (recently touched): ' . $email);

                    continue;
                }

                if ($this->option('dry-run')) {
                    $this->line('[' . $server->name . '] orphan: ' . $email);

                    continue;
                }

                $delete = (new XuiPanelClient($server))->deleteClient($email);
                if ($delete->ok) {
                    $deleted++;
                    $this->info('[' . $server->name . '] deleted orphan: ' . $email);
                } else {
                    $this->error('[' . $server->name . '] failed to delete ' . $email . ': ' . $delete->message);
                }
            }
        }

        $this->info('orphans found: ' . $total . ', deleted: ' . $deleted);

        return self::SUCCESS;
    }
}
