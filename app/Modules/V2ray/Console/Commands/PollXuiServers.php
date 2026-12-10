<?php

namespace App\Modules\V2ray\Console\Commands;

use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiServerMetric;
use Illuminate\Console\Command;

/** Samples /panel/api/server/status into xui_server_metrics for the dashboard. */
class PollXuiServers extends Command
{
    protected $signature = 'vpn:xui-poll {--server= : Only this xui_servers id}';

    protected $description = 'Poll V2Ray (3x-ui) server health and resource metrics';

    public function handle(): int
    {
        $query = XuiServer::query()->where('is_enabled', true);
        if ($this->option('server')) {
            $query->whereKey((int) $this->option('server'));
        }

        foreach ($query->get() as $server) {
            $result = (new XuiPanelClient($server))->status();
            if (! $result->ok) {
                $server->markError($result->message);
                $this->error('[' . $server->name . '] ' . $result->message);

                continue;
            }

            $status = (array) $result->data;
            $loads = (array) ($status['loads'] ?? []);
            $xray = (array) ($status['xray'] ?? []);

            XuiServerMetric::create([
                'xui_server_id' => $server->id,
                'captured_at' => now(),
                'cpu' => (float) ($status['cpu'] ?? 0),
                'mem_used' => (int) ($status['mem']['current'] ?? 0),
                'mem_total' => (int) ($status['mem']['total'] ?? 0),
                'disk_used' => (int) ($status['disk']['current'] ?? 0),
                'disk_total' => (int) ($status['disk']['total'] ?? 0),
                'uptime' => (int) ($status['uptime'] ?? 0),
                'load1' => (float) ($loads[0] ?? 0),
                'load5' => (float) ($loads[1] ?? 0),
                'load15' => (float) ($loads[2] ?? 0),
                'xray_state' => (string) ($xray['state'] ?? ''),
                'xray_version' => (string) ($xray['version'] ?? ''),
            ]);

            $server->forceFill([
                'version' => (string) ($status['panelVersion'] ?? $server->version),
            ])->saveQuietly();
            $server->markOk((string) ($status['panelVersion'] ?? ''));
        }

        return self::SUCCESS;
    }
}
