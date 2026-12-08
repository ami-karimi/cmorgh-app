<?php

namespace App\Services\Radius;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Server-side only client for the Go RADIUS admin API. The token is read from
 * config and is never sent to the browser.
 */
class RadiusAdminClient
{
    public function status(): array
    {
        return $this->request('GET', '/admin/status');
    }

    public function invalidate(array $payload): array
    {
        return $this->request('POST', '/admin/invalidate', $payload);
    }

    public function reload(): array
    {
        return $this->request('POST', '/admin/reload', []);
    }

    public function clearCache(string $scope): array
    {
        return $this->request('POST', '/admin/cache', ['scope' => $scope]);
    }

    /**
     * Close the open radacct rows and Redis entries of one account. This does
     * not disconnect a live NAS tunnel; it clears the accounting state so a
     * zombie session stops holding a multi-login slot.
     */
    public function clearSessions(string $username): array
    {
        return $this->request('POST', '/admin/sessions/clear', ['username' => $username]);
    }

    /** Terminate one live session on its NAS with an RFC 5176 Disconnect-Request. */
    public function killSession(string $username, string $nasip, string $sessionid): array
    {
        return $this->request('POST', '/admin/sessions/kill', [
            'username' => $username,
            'nasip' => $nasip,
            'sessionid' => $sessionid,
        ]);
    }

    /** Terminate every open session of one account. */
    public function killUserSessions(string $username): array
    {
        return $this->request('POST', '/admin/sessions/kill', ['username' => $username]);
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.radius.admin_url', 'http://127.0.0.1:8081'), '/');
    }

    protected function request(string $method, string $path, array $payload = []): array
    {
        $token = (string) config('services.radius.admin_token', '');
        if ($token === '') {
            throw new RuntimeException('RADIUS_ADMIN_TOKEN is not configured.');
        }

        $client = Http::withToken($token)
            ->acceptJson()
            ->timeout((int) config('services.radius.timeout', 3));

        $response = $method === 'GET'
            ? $client->get($this->baseUrl().$path)
            : $client->post($this->baseUrl().$path, $payload);

        if (! $response->successful()) {
            throw new RuntimeException('RADIUS admin API returned HTTP '.$response->status());
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('RADIUS admin API returned invalid JSON.');
        }

        return $json;
    }
}
