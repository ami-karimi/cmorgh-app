<?php

namespace App\Modules\V2ray\Integration;

/**
 * What a given 3x-ui panel actually supports. Detected once on connect and
 * stored on xui_servers.capabilities so the UI can adapt instead of guessing.
 */
final class XuiCapabilities
{
    public function __construct(
        public readonly string $panelVersion = '',
        public readonly bool $clientsApi = false,
        public readonly bool $lastOnline = false,
        public readonly bool $apiTokens = false,
        public readonly bool $usageHistory = false,
        public readonly ?string $subUri = null,
        public readonly bool $subEnabled = false,
        public readonly bool $subJsonEnabled = false,
    ) {
    }

    public static function fromArray(?array $data): self
    {
        $data = is_array($data) ? $data : [];

        return new self(
            panelVersion: (string) ($data['panel_version'] ?? ''),
            clientsApi: (bool) ($data['clients_api'] ?? false),
            lastOnline: (bool) ($data['last_online'] ?? false),
            apiTokens: (bool) ($data['api_tokens'] ?? false),
            usageHistory: (bool) ($data['usage_history'] ?? false),
            subUri: isset($data['sub_uri']) ? (string) $data['sub_uri'] : null,
            subEnabled: (bool) ($data['sub_enabled'] ?? false),
            subJsonEnabled: (bool) ($data['sub_json_enabled'] ?? false),
        );
    }

    public function toArray(): array
    {
        return [
            'panel_version' => $this->panelVersion,
            'clients_api' => $this->clientsApi,
            'last_online' => $this->lastOnline,
            'api_tokens' => $this->apiTokens,
            'usage_history' => $this->usageHistory,
            'sub_uri' => $this->subUri,
            'sub_enabled' => $this->subEnabled,
            'sub_json_enabled' => $this->subJsonEnabled,
        ];
    }

    /** v2.x panels keep clients inside the inbound settings JSON. */
    public function isLegacy(): bool
    {
        return ! $this->clientsApi;
    }

    public function versionLabel(): string
    {
        return $this->panelVersion !== '' ? $this->panelVersion : 'نامشخص';
    }
}
