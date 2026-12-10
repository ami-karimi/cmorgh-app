<?php

namespace App\Modules\V2ray\Services;

use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Integration\XuiResult;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;

/**
 * Pulls the inbound inventory of one panel into xui_inbounds.
 *
 * Saleability is deliberately operator-controlled: a sync only refreshes
 * technical fields, it never turns an inbound on sale by itself.
 */
class InboundSync
{
    public function __construct(private readonly XuiServer $server)
    {
    }

    public function run(): XuiResult
    {
        $client = new XuiPanelClient($this->server);
        $result = $client->inbounds();

        if (! $result->ok) {
            $this->server->markError($result->message);

            return $result;
        }

        $seen = [];
        $count = 0;

        foreach ((array) $result->data as $inbound) {
            if (! is_array($inbound) || ! isset($inbound['id'])) {
                continue;
            }

            $remoteId = (int) $inbound['id'];
            $seen[] = $remoteId;
            $settings = is_array($inbound['settings'] ?? null) ? $inbound['settings'] : [];
            $stream = is_array($inbound['streamSettings'] ?? null) ? $inbound['streamSettings'] : [];

            XuiInbound::updateOrCreate(
                ['xui_server_id' => $this->server->id, 'remote_id' => $remoteId],
                [
                    'remark' => mb_substr((string) ($inbound['remark'] ?? 'Inbound #' . $remoteId), 0, 190),
                    'tag' => isset($inbound['tag']) ? mb_substr((string) $inbound['tag'], 0, 120) : null,
                    'protocol' => (string) ($inbound['protocol'] ?? 'vless'),
                    'port' => (int) ($inbound['port'] ?? 0),
                    'network' => isset($stream['network']) ? (string) $stream['network'] : null,
                    'security' => isset($stream['security']) ? (string) $stream['security'] : null,
                    'settings' => $settings,
                    'stream_settings' => $stream,
                    'total' => (int) ($inbound['total'] ?? 0),
                    'up' => (int) ($inbound['up'] ?? 0),
                    'down' => (int) ($inbound['down'] ?? 0),
                    'enable' => (bool) ($inbound['enable'] ?? true),
                    'clients_count' => isset($settings['clients']) && is_array($settings['clients']) ? count($settings['clients']) : 0,
                    'synced_at' => now(),
                ]
            );
            $count++;
        }

        // Inbounds that vanished must stop being sold immediately.
        XuiInbound::query()
            ->where('xui_server_id', $this->server->id)
            ->when($seen !== [], fn ($q) => $q->whereNotIn('remote_id', $seen))
            ->update(['enable' => false, 'is_saleable' => false, 'clients_count' => 0]);

        $this->server->forceFill(['last_synced_at' => now()])->saveQuietly();

        return XuiResult::ok(['synced' => $count, 'total' => count($seen)], 'لیست Inboundها به‌روزرسانی شد.');
    }
}
