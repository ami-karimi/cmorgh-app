<?php

namespace App\Modules\V2ray\Integration;

use App\Modules\V2ray\Models\XuiOperation;
use App\Modules\V2ray\Models\XuiServer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The only class that speaks HTTP to a 3x-ui panel.
 *
 * Verified against 3x-ui v3.12.0. Two auth modes are supported:
 *  - token:   Authorization: Bearer <api token> (no CSRF, preferred in v3+)
 *  - session: /csrf-token -> /login -> /csrf-token (works on every version)
 *
 * Every call returns XuiResult and never throws for expected failures.
 * See docs/v2ray/03-3xui-api.md for the endpoint contract.
 */
class XuiPanelClient
{
    private ?string $cookie = null;

    private ?string $csrf = null;

    private bool $sessionLoaded = false;

    public function __construct(private readonly XuiServer $server)
    {
    }

    public function server(): XuiServer
    {
        return $this->server;
    }

    // ------------------------------------------------------------------
    // High level operations
    // ------------------------------------------------------------------

    /** Login (or token check), read status/settings and persist the panel version. */
    public function test(): XuiResult
    {
        $status = $this->status();
        if (! $status->ok) {
            $this->server->markError($status->message);

            return $status;
        }

        $version = (string) ($status->data('panelVersion') ?? '');
        $capabilities = $this->detectCapabilities();

        $this->server->forceFill([
            'version' => $version !== '' ? $version : $this->server->version,
            'capabilities' => $capabilities->toArray(),
        ])->saveQuietly();
        $this->server->markOk($version);

        return XuiResult::ok([
            'version' => $version,
            'capabilities' => $capabilities->toArray(),
            'status' => $status->data,
        ], 'اتصال به پنل 3x-ui برقرار شد.');
    }

    /** Probe the real capabilities instead of assuming a version. */
    public function detectCapabilities(): XuiCapabilities
    {
        $status = $this->status();
        $panelVersion = (string) ($status->data('panelVersion') ?? '');

        $clientsApi = $this->request('GET', '/panel/api/clients/list')->http === 200;
        $lastOnline = $this->request('POST', '/panel/api/clients/lastOnline', ['emails' => []])->http === 200;
        $apiTokens = $this->request('GET', '/panel/api/setting/apiTokens')->http === 200;

        $settings = $this->request('POST', '/panel/api/setting/defaultSettings')->data;
        if (! is_array($settings)) {
            $settings = $this->request('POST', '/panel/api/setting/all')->data;
        }
        $settings = is_array($settings) ? $settings : [];

        return new XuiCapabilities(
            panelVersion: $panelVersion,
            clientsApi: $clientsApi,
            lastOnline: $lastOnline,
            apiTokens: $apiTokens,
            usageHistory: $clientsApi,
            subUri: isset($settings['subURI']) && (string) $settings['subURI'] !== '' ? (string) $settings['subURI'] : null,
            subEnabled: (bool) ($settings['subEnable'] ?? false),
            subJsonEnabled: (bool) ($settings['subJsonEnable'] ?? false),
        );
    }

    public function status(): XuiResult
    {
        return $this->request('GET', '/panel/api/server/status');
    }

    public function inbounds(): XuiResult
    {
        $result = $this->request('GET', '/panel/api/inbounds/list');
        if ($result->ok && is_array($result->data)) {
            $result = XuiResult::ok(array_map(fn ($inbound) => $this->normalizeInbound($inbound), $result->data));
        }

        return $result;
    }

    public function inbound(int $id): XuiResult
    {
        return $this->request('GET', '/panel/api/inbounds/get/' . $id);
    }

    public function setInboundEnable(int $id, bool $enable): XuiResult
    {
        return $this->request('POST', '/panel/api/inbounds/setEnable/' . $id, ['enable' => $enable]);
    }

    public function clients(): XuiResult
    {
        return $this->request('GET', '/panel/api/clients/list');
    }

    /**
     * Every client of the panel regardless of version. v3 exposes
     * /clients/list; v2 keeps clients inside the inbound settings JSON.
     */
    public function allClients(): XuiResult
    {
        $knownLegacy = array_key_exists('clients_api', (array) ($this->server->capabilities ?? []))
            && ! (bool) $this->server->capabilities['clients_api'];

        if (! $knownLegacy) {
            $modern = $this->clients();
            if ($modern->ok && is_array($modern->data)) {
                return $modern;
            }
        }

        $inbounds = $this->inbounds();
        if (! $inbounds->ok || ! is_array($inbounds->data)) {
            return $inbounds;
        }

        $clients = [];
        foreach ($inbounds->data as $inbound) {
            foreach ((array) ($inbound['settings']['clients'] ?? []) as $client) {
                if (! is_array($client)) {
                    continue;
                }
                $client['inboundId'] = $inbound['id'] ?? null;
                $client['protocol'] = $inbound['protocol'] ?? null;
                $clients[] = $client;
            }
        }

        return XuiResult::ok($clients);
    }

    public function client(string $email): XuiResult
    {
        $result = $this->request('GET', '/panel/api/clients/get/' . rawurlencode($email));
        if ($result->ok && is_array($result->data)) {
            $data = $result->data;
            if (isset($data['client']) && is_array($data['client'])) {
                $data['client'] = $this->normalizeClient($data['client']);
            }
            $result = XuiResult::ok($data);
        }

        return $result;
    }

    /**
     * Create a client and attach it to one or more inbounds on this panel.
     * The call is idempotent when the same email+subId is re-sent after a
     * timeout: 3x-ui then reuses the stored credentials.
     */
    public function createClient(int|array $inboundIds, array $client): XuiResult
    {
        $inboundIds = is_array($inboundIds) ? array_values($inboundIds) : [$inboundIds];

        return $this->request('POST', '/panel/api/clients/add', [
            'client' => $this->normalizeClient($client, forWrite: true),
            'inboundIds' => $inboundIds,
        ], ['type' => 'client.create']);
    }

    /** Partial update: omitted keys keep their stored value (v3 PATCH semantics). */
    public function updateClient(string $email, array $changes): XuiResult
    {
        return $this->request('POST', '/panel/api/clients/update/' . rawurlencode($email), $this->normalizeClient($changes, forWrite: true), ['type' => 'client.update']);
    }

    public function deleteClient(string $email, bool $keepTraffic = false): XuiResult
    {
        $path = '/panel/api/clients/del/' . rawurlencode($email) . ($keepTraffic ? '?keepTraffic=1' : '');

        return $this->request('POST', $path, null, ['type' => 'client.delete']);
    }

    public function resetTraffic(string $email): XuiResult
    {
        return $this->request('POST', '/panel/api/clients/resetTraffic/' . rawurlencode($email), null, ['type' => 'client.reset']);
    }

    public function traffic(string $email): XuiResult
    {
        return $this->request('GET', '/panel/api/clients/traffic/' . rawurlencode($email));
    }

    public function links(string $email): XuiResult
    {
        return $this->request('GET', '/panel/api/clients/links/' . rawurlencode($email));
    }

    public function onlines(): XuiResult
    {
        return $this->request('POST', '/panel/api/clients/onlines', []);
    }

    public function lastOnline(array $emails): XuiResult
    {
        return $this->request('POST', '/panel/api/clients/lastOnline', ['emails' => array_values($emails)]);
    }

    public function createApiToken(string $name, string $scope = 'admin', int $expiresAt = 0): XuiResult
    {
        return $this->request('POST', '/panel/api/setting/apiTokens/create', [
            'name' => $name,
            'scope' => $scope,
            'expiresAt' => $expiresAt,
        ], ['type' => 'token.create']);
    }

    // ------------------------------------------------------------------
    // Transport
    // ------------------------------------------------------------------

    /**
     * Low level request with auth, CSRF, cookie rotation and GET retries.
     *
     * @param  array{type?:string, auth?:bool, csrf?:bool}  $options
     */
    public function request(string $method, string $path, ?array $body = null, array $options = []): XuiResult
    {
        $method = strtoupper($method);
        $type = $options['type'] ?? $this->operationType($method, $path);
        $attempts = $method === 'GET' ? max(1, (int) config('v2ray.get_retries', 2)) : 1;
        $started = microtime(true);
        $last = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $auth = $this->ensureAuth();
            if ($auth !== null) {
                $last = $auth;
                break;
            }

            $last = $this->send($method, $path, $body);

            if ($this->shouldRelogin($last)) {
                $this->forgetSession();
                $this->sessionLoaded = false;
                $auth = $this->ensureAuth();
                if ($auth === null) {
                    $last = $this->send($method, $path, $body);
                } else {
                    $last = $auth;
                }
            }

            if ($last->ok || $method !== 'GET' || ($last->http !== null && $last->http < 500)) {
                break;
            }
            usleep((int) config('v2ray.retry_sleep_ms', 250) * 1000 * $attempt);
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $last = $last->withDuration($duration);

        if ($this->shouldLog($type, $last)) {
            $this->recordOperation($type, $method, $path, $body, $last);
        }
        if (! $last->ok) {
            Log::channel(config('v2ray.log_channel', 'stack'))
                ->warning('XUI call failed', [
                    'server' => $this->server->id,
                    'type' => $type,
                    'path' => $path,
                    'http' => $last->http,
                    'message' => $last->message,
                ]);
        }

        return $last;
    }

    /** One raw HTTP round-trip; cookie/CSRF headers are attached when known. */
    private function send(string $method, string $path, ?array $body = null): XuiResult
    {
        $url = $this->server->apiBaseUrl() . '/' . ltrim($path, '/');
        $headers = [
            'Accept' => 'application/json',
            'X-Requested-With' => 'XMLHttpRequest',
        ];

        if ($this->server->isTokenMode()) {
            $headers['Authorization'] = 'Bearer ' . $this->server->api_token;
        } else {
            if ($this->cookie !== null) {
                $headers['Cookie'] = $this->cookie;
            }
            if ($this->csrf !== null && ! in_array($method, ['GET', 'HEAD'], true)) {
                $headers['X-CSRF-Token'] = $this->csrf;
            }
        }

        try {
            $response = Http::withHeaders($headers)
                ->withOptions([
                    'verify' => (bool) $this->server->verify_tls,
                    'allow_redirects' => false,
                ])
                ->connectTimeout((int) config('v2ray.connect_timeout', 3))
                ->timeout(max(2, (int) ($this->server->timeout ?: config('v2ray.timeout', 8))))
                ->send($method, $url, $body === null ? [] : ['json' => $body]);
        } catch (ConnectionException $e) {
            return XuiResult::fail('عدم دسترسی به پنل: ' . $e->getMessage(), null, null, 'connection');
        } catch (\Throwable $e) {
            return XuiResult::fail('خطای ارتباط با پنل: ' . $e->getMessage(), null, null, 'transport');
        }

        $this->captureCookie($response->headers());

        $status = $response->status();
        $raw = $response->body();
        $decoded = $raw === '' ? null : json_decode($raw, true);

        if (! is_array($decoded)) {
            return XuiResult::fail('پاسخ نامعتبر از پنل (HTTP ' . $status . ')', $status, null, 'bad_json');
        }

        $success = (bool) ($decoded['success'] ?? false);
        $message = (string) ($decoded['msg'] ?? '');
        $obj = $decoded['obj'] ?? null;

        if ($success) {
            return new XuiResult(true, $message, $obj, $status);
        }

        $code = match ($status) {
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            429 => 'rate_limited',
            default => 'panel_error',
        };

        return XuiResult::fail($message !== '' ? $this->translate($message) : 'پنل درخواست را رد کرد.', $status, $obj, $code);
    }

    private function ensureAuth(): ?XuiResult
    {
        if ($this->server->isTokenMode()) {
            return null;
        }

        if (! $this->sessionLoaded) {
            $this->loadSession();
        }

        if ($this->cookie !== null && $this->csrf !== null) {
            return null;
        }

        return $this->login();
    }

    /** Full session handshake. The CSRF token is re-minted after login. */
    private function login(): ?XuiResult
    {
        $this->cookie = null;
        $this->csrf = null;

        $user = (string) $this->server->username;
        $pass = (string) $this->server->password;
        if ($user === '' || $pass === '') {
            return XuiResult::fail('نام کاربری یا رمز پنل تنظیم نشده است.', null, null, 'no_credentials');
        }

        $csrf = $this->send('GET', '/csrf-token');
        if (! $csrf->ok) {
            return XuiResult::fail('دریافت توکن امنیتی پنل ناموفق بود: ' . $csrf->message, $csrf->http, null, 'csrf');
        }
        $this->csrf = (string) $csrf->data;

        $login = $this->send('POST', '/login', ['username' => $user, 'password' => $pass]);
        if (! $login->ok) {
            $this->forgetSession();

            return XuiResult::fail('ورود به پنل ناموفق بود: ' . $login->message, $login->http, null, 'login');
        }

        // SetLoginUser clears the session, which invalidates the CSRF token.
        $fresh = $this->send('GET', '/csrf-token');
        if (! $fresh->ok || ! is_string($fresh->data)) {
            $this->forgetSession();

            return XuiResult::fail('نشست پنل پس از ورود معتبر نشد.', $fresh->http, null, 'csrf');
        }
        $this->csrf = (string) $fresh->data;

        if ($this->cookie === null) {
            return XuiResult::fail('کوکی نشست پنل دریافت نشد.', null, null, 'no_cookie');
        }

        $this->storeSession();

        return null;
    }

    private function shouldRelogin(XuiResult $result): bool
    {
        return ! $this->server->isTokenMode()
            && in_array($result->http, [401, 403], true)
            && $result->errorCode !== 'forbidden';
    }

    private function sessionKey(): string
    {
        return 'xui:session:' . $this->server->id;
    }

    private function loadSession(): void
    {
        $this->sessionLoaded = true;
        $cached = Cache::get($this->sessionKey());
        if (is_array($cached) && ! empty($cached['cookie']) && ! empty($cached['csrf'])) {
            $this->cookie = (string) $cached['cookie'];
            $this->csrf = (string) $cached['csrf'];
        }
    }

    private function storeSession(): void
    {
        Cache::put($this->sessionKey(), ['cookie' => $this->cookie, 'csrf' => $this->csrf], (int) config('v2ray.session_cache_ttl', 1500));
    }

    public function forgetSession(): void
    {
        Cache::forget($this->sessionKey());
        $this->cookie = null;
        $this->csrf = null;
    }

    /** The panel rotates its client-side session cookie on every save. */
    private function captureCookie(array $headers): void
    {
        $setCookie = $headers['Set-Cookie'] ?? $headers['set-cookie'] ?? [];
        $setCookie = is_array($setCookie) ? $setCookie : [$setCookie];

        foreach ($setCookie as $line) {
            if (preg_match('/3x-ui=([^;]+)/', (string) $line, $m)) {
                $this->cookie = '3x-ui=' . $m[1];
            }
        }
    }

    // ------------------------------------------------------------------
    // Normalisation, logging, helpers
    // ------------------------------------------------------------------

    private function normalizeInbound(mixed $inbound): mixed
    {
        if (! is_array($inbound)) {
            return $inbound;
        }

        foreach (['settings', 'streamSettings', 'sniffing'] as $key) {
            if (isset($inbound[$key]) && is_string($inbound[$key])) {
                $decoded = json_decode($inbound[$key], true);
                if (is_array($decoded)) {
                    $inbound[$key] = $decoded;
                }
            }
        }

        return $inbound;
    }

    private function normalizeClient(array $client, bool $forWrite = false): array
    {
        unset($client['totalGB_raw']);

        if ($forWrite) {
            // Never send read-only keys back to 3x-ui.
            unset($client['createdAt'], $client['updatedAt']);
        }

        return $client;
    }

    private function operationType(string $method, string $path): string
    {
        $path = preg_replace('/\d+/', '{id}', $path);
        $path = preg_replace('/\/clients\/(get|update|del|resetTraffic|traffic|links)\/\{id\}/', '/clients/$1/{email}', $path);

        return strtolower($method) . ' ' . $path;
    }

    private function shouldLog(string $type, XuiResult $result): bool
    {
        if (! $result->ok) {
            return true;
        }

        return ! str_starts_with($type, 'get ');
    }

    private function recordOperation(string $type, string $method, string $path, ?array $body, XuiResult $result): void
    {
        try {
            XuiOperation::create([
                'xui_server_id' => $this->server->id,
                'account_id' => null,
                'type' => mb_substr($type, 0, 40),
                'status' => $result->ok ? 'ok' : 'failed',
                'request_token' => null,
                'request' => $body === null ? null : $this->redact($body),
                'response' => is_array($result->data) ? $this->truncate($result->data) : null,
                'http_status' => $result->http,
                'duration_ms' => $result->durationMs,
                'error' => $result->ok ? null : mb_substr($result->message, 0, 1000),
                'actor_id' => auth()->id(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('XUI operation log failed: ' . $e->getMessage());
        }
    }

    private function redact(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->redact($value);
                continue;
            }
            if (is_string($key) && in_array(strtolower($key), ['password', 'api_token', 'token', 'secret', 'auth'], true)) {
                $payload[$key] = '***';
            }
        }

        return $payload;
    }

    private function truncate(array $data): array
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) <= 4000) {
            return $data;
        }

        return ['_truncated' => true, '_size' => strlen($json)];
    }

    /** Map the most common English panel errors to a Persian message. */
    private function translate(string $message): string
    {
        $map = [
            'Wrong username or password' => 'نام کاربری یا رمز پنل اشتباه است.',
            'email already in use' => 'این ایمیل/شناسه قبلاً در پنل استفاده شده است.',
            'this API token is not permitted' => 'توکن API این سرور دسترسی لازم را ندارد.',
            'invalid bucket' => 'بازه زمانی نامعتبر است.',
        ];

        foreach ($map as $needle => $fa) {
            if (str_contains($message, $needle)) {
                return $fa;
            }
        }

        return $message;
    }
}
