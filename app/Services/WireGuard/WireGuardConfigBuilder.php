<?php

namespace App\Services\WireGuard;

/**
 * Renders a wg-quick configuration. One template for both the downloadable .conf files and the
 * mobile endpoint, so the two can never drift apart.
 */
class WireGuardConfigBuilder
{
    /**
     * @param array{
     *   private_key: string,
     *   address: string,
     *   dns?: ?string,
     *   server_public_key: string,
     *   endpoint_host: string,
     *   endpoint_port: int,
     *   allowed_ips?: string,
     *   keepalive?: int,
     *   included_apps?: array<int,string>,
     *   excluded_apps?: array<int,string>
     * } $data
     */
    public function render(array $data): string
    {
        $lines = [
            '[Interface]',
            'PrivateKey = ' . $data['private_key'],
            'Address = ' . $data['address'],
        ];

        if (! empty($data['dns'])) {
            $lines[] = 'DNS = ' . $data['dns'];
        }

        // WireGuard Android extensions for per-app routing.
        if (! empty($data['included_apps'])) {
            $lines[] = 'IncludedApplications = ' . implode(', ', $data['included_apps']);
        }
        if (! empty($data['excluded_apps'])) {
            $lines[] = 'ExcludedApplications = ' . implode(', ', $data['excluded_apps']);
        }

        $lines[] = '';
        $lines[] = '[Peer]';
        $lines[] = 'PublicKey = ' . $data['server_public_key'];
        $lines[] = 'AllowedIPs = ' . ($data['allowed_ips'] ?? '0.0.0.0/0');
        $lines[] = 'Endpoint = ' . $data['endpoint_host'] . ':' . $data['endpoint_port'];

        if (! empty($data['keepalive'])) {
            $lines[] = 'PersistentKeepalive = ' . (int) $data['keepalive'];
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

}
