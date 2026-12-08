<?php

namespace App\Services;

use App\Models\Nas;
use App\Models\WireGuardUsers;
use Illuminate\Support\Facades\Log;

class WireguardService
{
    protected $server;
    protected $api;

    /**
     * تزریق مدل سرور (Nas) و راه‌اندازی API میکروتیک
     */
    public function __construct(Nas $server)
    {
        $this->server = $server;
        $this->api = new MikrotikApiService($server);
        $this->api->setTimeout((int) config("reconciliation.probe.timeout_seconds", 8));
    }

    /**
     * متد بررسی اتصال لایو به میکروتیک (ورودی امنیتی سرویس)
     */
    private function connect(): bool
    {
        if ($this->api->connected) {
            return true;
        }

        try {
            $connection = $this->api->connect();
            return (bool) ($connection['ok'] ?? false);
        } catch (\Exception $e) {

            Log::error("خطای اتصال به میکروتیک سرور {$this->server->name}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * تولید و ثبت یک اکانت کامل وایرگارد روی سرور
     */
    /**
     * تولید و ثبت یک اکانت کامل وایرگارد روی سرور با سرعت داینامیک
     */
    public function createClient(string $username, ?string $speedLimit = null): array
    {
        // ۱. بررسی لایو بودن و صحت اتصال سرور میکروتیک
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'امکان برقراری ارتباط با سرور میکروتیک وجود ندارد. لطفاً وضعیت سرور را بررسی کنید.'];
        }

        // ۲. دریافت مشخصات اینترفیس وایرگارد
        $interface = $this->getInterfaceInfo();
        if (!$interface['status']) {
            return $interface;
        }

        // ۳. پیدا کردن آی‌پی آزاد در ساب‌نت
        $ipAddress = $this->findAvailableIp();
        if (!$ipAddress) {
            return ['status' => false, 'message' => 'هیچ آی‌پی آزادی در رنج سرور یافت نشد.'];
        }

        // ۴. اعتبارسنجی نام کاربری قبل از هر عملیات فایل/شل
        $username = trim((string) $username);
        if (! preg_match('/^[A-Za-z0-9_-]{1,20}$/', $username)) {
            return ['status' => false, 'message' => 'نام کاربری وارد شده معتبر نیست.'];
        }

        $keys = $this->generateKeys();
        $configFile = $username . rand(10, 99);

        // ۵. ثبت Peer در میکروتیک
        $peerResponse = $this->api->bs_mkt_rest_api_add('/interface/wireguard/peers', [
            'interface' => 'ROS_WG_USERS',
            'allowed-address' => "{$ipAddress}/32",
            'public-key' => $keys['public'],
        ]);

        if (!$peerResponse['ok']) {
            return ['status' => false, 'message' => 'خطا در ثبت کاربر در میکروتیک: ' . $peerResponse['error']];
        }

        // 🟢 تعیین سرعت Queue از روی پارامتر ورودی (اگر فرستاده نشد، پیش‌فرض ۸۰ مگابیت قرار می‌گیرد)
        $limit = $speedLimit ?: "80M/10M";

        // ۶. ثبت محدودیت سرعت (Queue) به صورت داینامیک
        $queueResponse = $this->api->bs_mkt_rest_api_add('/queue/simple', [
            'name' => $configFile,
            'target' => "{$ipAddress}/32",
            'max-limit' => $limit, // مقدار داینامیک شد!
        ]);

        if (! ($queueResponse['ok'] ?? false)) {
            // Do not leave a peer without its speed queue behind.
            try {
                $this->removeClient($keys['public']);
            } catch (\Throwable) {
            }

            return ['status' => false, 'message' => 'خطا در ثبت محدودیت سرعت کاربر: ' . ($queueResponse['error'] ?? 'خطای نامشخص')];
        }

        // ۷. تولید فایل کانفیگ و QR Code
        $this->generateConfigFile($keys['private'], $interface['public_key'], $ipAddress, $interface['listen_port'], $configFile);

        return [
            'status' => true,
            'message' => 'کاربر وایرگارد با موفقیت ساخته شد.',
            'data' => [
                'config_file' => $configFile,
                'client_private_key' => $keys['private'],
                'client_public_key' => $keys['public'],
                'server_pub_key' => $interface['public_key'],
                'ip_address' => $ipAddress,
                'server_name' => $this->server->name,
            ]
        ];
    }

    /**
     * بازسازی کانفیگ روی همان سرور با همان کلیدها و IP.
     * اگر Peer روی روتر وجود نداشته باشد، با همان Public Key دوباره ساخته می‌شود.
     */
    public function rebuildClient(WireGuardUsers $client): array
    {
        if ((int) $client->server_id !== (int) $this->server->id) {
            return ['status' => false, 'message' => 'این کانفیگ متعلق به سرور انتخاب‌شده نیست.'];
        }
        if (!$client->profile_name) {
            return ['status' => false, 'message' => 'نام کانفیگ ثبت نشده است؛ ابتدا یک کانفیگ جدید بسازید.'];
        }

        // اطلاعات قدیمی ممکن است در رکورد DB ناقص باشد، اما در فایل کانفیگ موجود است.
        $config = $this->readExistingConfig($client->profile_name);
        $privateKey = $client->client_private_key ?: ($config['private_key'] ?? null);
        $ipAddress = $client->user_ip ?: ($config['ip_address'] ?? null);
        if (!$privateKey || !$ipAddress) {
            return ['status' => false, 'message' => 'کلید خصوصی یا IP در رکورد و فایل کانفیگ پیدا نشد؛ ابتدا کانفیگ جدید بسازید.'];
        }
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'سرور MikroTik/WireGuard در دسترس نیست.'];
        }

        $interface = $this->getInterfaceInfo();
        if (!$interface['status']) return $interface;

        $peerResponse = $this->api->bs_mkt_rest_api_get('/interface/wireguard/peers');
        $peer = null;
        if ($client->public_key) {
            $peer = collect($peerResponse['data'] ?? [])->first(fn ($item) => hash_equals((string) ($item['public-key'] ?? ''), (string) $client->public_key));
        }
        if (!$peer) {
            $peer = collect($peerResponse['data'] ?? [])->first(fn ($item) => trim((string) ($item['allowed-address'] ?? '')) === trim($ipAddress . '/32'));
            if ($peer && !empty($peer['public-key'])) {
                $client->public_key = $peer['public-key'];
                $client->user_ip = $ipAddress;
                $client->client_private_key = $privateKey;
                $client->save();
            }
        }
        $publicKey = $client->public_key ?: ($peer['public-key'] ?? null);
        if (!$publicKey) {
            return ['status' => false, 'message' => 'Public Key این کانفیگ روی سرور پیدا نشد؛ کانفیگ جدید نسازید تا ابتدا وضعیت سرور بررسی شود.'];
        }

        if (!$peer) {
            $created = $this->api->bs_mkt_rest_api_add('/interface/wireguard/peers', [
                'interface' => 'ROS_WG_USERS',
                'allowed-address' => $ipAddress . '/32',
                'public-key' => $publicKey,
                'disabled' => $client->is_enabled ? 'no' : 'yes',
            ]);
            if (!($created['ok'] ?? false)) {
                return ['status' => false, 'message' => 'ساخت مجدد Peer با همان Public Key ناموفق بود: ' . ($created['error'] ?? 'خطای RouterOS')];
            }
        }

        $queue = $this->api->bs_mkt_rest_api_get('/queue/simple?target=' . rawurlencode($ipAddress . '/32'));
        if (!($queue['ok'] ?? false) || empty($queue['data'])) {
            $limit = $client->config_limit ?: '80M/10M';
            $queueResult = $this->api->bs_mkt_rest_api_add('/queue/simple', [
                'name' => $client->profile_name,
                'target' => $ipAddress . '/32',
                'max-limit' => $limit,
            ]);
            if (!($queueResult['ok'] ?? false)) {
                return ['status' => false, 'message' => 'Peer ساخته شد، اما Queue سرعت ساخته نشد: ' . ($queueResult['error'] ?? 'خطای RouterOS')];
            }
        }

        $this->generateConfigFile(
            $privateKey,
            $interface['public_key'],
            $ipAddress,
            $interface['listen_port'],
            $client->profile_name
        );

        return ['status' => true, 'message' => $peer ? 'کانفیگ با همان Peer بازسازی شد.' : 'Peer با همان Public Key ساخته و کانفیگ بازسازی شد.', 'peer_recreated' => !$peer];
    }

    /**
     * تغییر دستی لیمیت سرعت (Queue) در میکروتیک
     */
    public function updateClientSpeed(string $ipAddress, string $profileName, string $newSpeed): array
    {
        // بررسی وضعیت لایو بودن سرور
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'سرور میکروتیک در دسترس نیست.'];
        }

        // پیدا کردن Queue در میکروتیک بر اساس آی‌پی کلاینت
        $queues = $this->api->bs_mkt_rest_api_get('/queue/simple?target=' . rawurlencode($ipAddress . '/32'));

        if ($queues['ok'] && !empty($queues['data'])) {
            $queueId = $queues['data'][0]['.id'];

            // آپدیت صف موجود
            $updateResponse = $this->api->bs_mkt_rest_api_upd("/queue/simple/{$queueId}", [
                'max-limit' => $newSpeed
            ]);

            if (!$updateResponse['ok']) {
                return ['status' => false, 'message' => 'خطا در آپدیت روتر: ' . $updateResponse['error']];
            }
        } else {
            // اگر صف به هر دلیلی وجود نداشت، آن را می‌سازیم
            $addResponse = $this->api->bs_mkt_rest_api_add('/queue/simple', [
                'name' => $profileName,
                'target' => "{$ipAddress}/32",
                'max-limit' => $newSpeed,
            ]);

            if (!$addResponse['ok']) {
                return ['status' => false, 'message' => 'خطا در ساخت صف جدید: ' . $addResponse['error']];
            }
        }

        return ['status' => true, 'message' => 'محدودیت سرعت مستقیماً در روتر اعمال شد.'];
    }
    /**
     * تغییر وضعیت فعال / غیرفعال بودن کاربر (Toggle)
     */
    public function toggleClientStatus(string $publicKey, bool $enable): array
    {
        // بررسی لایو بودن و صحت اتصال سرور میکروتیک
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'سرور میکروتیک در دسترس نیست.'];
        }

        $peer = $this->api->bs_mkt_rest_api_get('/interface/wireguard/peers?interface=ROS_WG_USERS&public-key=' . rawurlencode($publicKey));

        if (empty($peer['data'])) {
            return ['status' => false, 'message' => 'کاربر در سرور یافت نشد.'];
        }

        $peerId = $peer['data'][0]['.id'];
        $response = $this->api->bs_mkt_rest_api_upd("/interface/wireguard/peers/{$peerId}", [
            'disabled' => $enable ? 'no' : 'yes'
        ]);

        return [
            'status' => (bool) $response['ok'],
            'message' => $response['ok'] ? 'وضعیت با موفقیت تغییر کرد.' : ($response['error'] ?? 'خطای نامشخص'),
        ];
    }


    public function cleanupOrphanQueuesByIssues(array $orphanUsernames): array
    {
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'سرور میکروتیک در دسترس نیست.'];
        }

        if (empty($orphanUsernames)) {
            return ['status' => true, 'message' => 'هیچ اورفانی برای پاکسازی وجود ندارد.', 'deleted' => 0];
        }

        $deleted = 0;
        $errors = [];

        // ۱. دریافت همه Queueهای Simple (یک بار درخواست)
        $queues = $this->api->bs_mkt_rest_api_get("/queue/simple");
        if (!$queues['ok'] || empty($queues['data'])) {
            return ['status' => true, 'message' => 'هیچ Queueای روی سرور یافت نشد.', 'deleted' => 0];
        }

        // ۲. برای هر Queue، اگر نام آن در لیست اورفان‌ها باشد، حذف کن
        foreach ($queues['data'] as $queue) {
            $queueName = $queue['name'] ?? '';
            if (empty($queueName)) {
                continue;
            }

            // بررسی اینکه آیا این نام در لیست اورفان‌ها وجود دارد؟
            if (in_array($queueName, $orphanUsernames)) {
                $result = $this->api->bs_mkt_rest_api_del("/queue/simple/{$queue['.id']}");
                if ($result['ok']) {
                    $deleted++;
                    \Illuminate\Support\Facades\Log::info("Queue اورفان {$queueName} از سرور حذف شد.");
                } else {
                    $errorMsg = $result['error'] ?? 'نامشخص';
                    $errors[] = "خطا در حذف Queue {$queueName}: {$errorMsg}";
                    \Illuminate\Support\Facades\Log::error("خطا در حذف Queue {$queueName}: {$errorMsg}");
                }
            }
        }

        return [
            'status' => true,
            'message' => "{$deleted} Queue اورفان از سرور حذف شد.",
            'deleted' => $deleted,
            'errors' => $errors,
        ];
    }


    /**
     * حذف کامل کاربر و Queue از سرور
     */
    public function removeClient(string $publicKey): array
    {
        // بررسی لایو بودن و صحت اتصال سرور میکروتیک
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'سرور میکروتیک در دسترس نیست. امکان حذف Peer وجود ندارد.'];
        }

        $peer = $this->api->bs_mkt_rest_api_get('/interface/wireguard/peers?interface=ROS_WG_USERS&public-key=' . rawurlencode($publicKey));

        if ($peer['ok'] && !empty($peer['data'])) {
            $peerData = $peer['data'][0];

            // ۱. حذف Peer
            $this->api->bs_mkt_rest_api_del("/interface/wireguard/peers/{$peerData['.id']}");

            // ۲. حذف Queue متصل به این کاربر
            $queues = $this->api->bs_mkt_rest_api_get('/queue/simple?target=' . rawurlencode((string) $peerData['allowed-address']));
            if ($queues['ok'] && !empty($queues['data'])) {
                foreach ($queues['data'] as $queue) {
                    $this->api->bs_mkt_rest_api_del("/queue/simple/{$queue['.id']}");
                }
            }

            return ['status' => true, 'message' => 'کاربر و محدودیت سرعت با موفقیت حذف شدند.'];
        }

        return ['status' => true, 'message' => 'کاربر در سرور وجود نداشت (احتمالاً قبلاً پاک شده است).'];
    }

    /**
     * Delete a peer and verify it is really gone. Used by service migration so
     * the old protocol cannot stay active on the router.
     */
    public function removeClientVerified(string $publicKey): array
    {
        if (! $this->connect()) {
            return ['status' => false, 'message' => 'سرور میکروتیک در دسترس نیست.'];
        }

        $peer = $this->api->bs_mkt_rest_api_get('/interface/wireguard/peers?interface=ROS_WG_USERS&public-key=' . rawurlencode($publicKey));

        if (! ($peer['ok'] ?? false)) {
            return ['status' => false, 'message' => 'خواندن وضعیت Peer از سرور ناموفق بود.'];
        }

        $rows = $peer['data'] ?? [];
        if (empty($rows)) {
            return ['status' => true, 'message' => 'کاربر از قبل روی سرور وجود ندارد.', 'deleted' => false];
        }

        $row = collect($rows)->firstWhere('public-key', $publicKey) ?? $rows[0];
        $peerId = (string) ($row['.id'] ?? '');
        if ($peerId === '') {
            return ['status' => false, 'message' => 'شناسه Peer روی سرور یافت نشد.'];
        }

        $deleted = $this->api->bs_mkt_rest_api_del('/interface/wireguard/peers/' . $peerId);
        if (! ($deleted['ok'] ?? false)) {
            return ['status' => false, 'message' => 'حذف Peer از سرور ناموفق بود: ' . ($deleted['error'] ?? 'خطای نامشخص')];
        }

        $target = (string) ($row['allowed-address'] ?? '');
        if ($target !== '') {
            $queues = $this->api->bs_mkt_rest_api_get('/queue/simple?target=' . rawurlencode($target));
            if ($queues['ok'] ?? false) {
                foreach ($queues['data'] ?? [] as $queue) {
                    if (! empty($queue['.id'])) {
                        $this->api->bs_mkt_rest_api_del('/queue/simple/' . (string) $queue['.id']);
                    }
                }
            }
        }

        $verify = $this->api->bs_mkt_rest_api_get('/interface/wireguard/peers');
        if (! ($verify['ok'] ?? false)) {
            return ['status' => false, 'message' => 'پس از حذف، وضعیت Peerها قابل تأیید نبود.'];
        }

        $stillThere = collect($verify['data'] ?? [])->contains(fn ($item) => (string) ($item['public-key'] ?? '') === $publicKey);

        if ($stillThere) {
            return ['status' => false, 'message' => 'سرور حذف Peer را تأیید نکرد.'];
        }

        return ['status' => true, 'message' => 'کاربر از سرور حذف و تأیید شد.', 'deleted' => true];
    }

    /**
     * دریافت میزان آپلود و دانلود کاربر از طریق Queue میکروتیک
     */
    public function getClientUsage(string $ipAddress): array
    {
        // بررسی لایو بودن و صحت اتصال سرور میکروتیک
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'سرور میکروتیک جهت خواندن حجم مصرفی در دسترس نیست.'];
        }

        // جستجوی Queue بر اساس آی‌پی تارگت
        $response = $this->api->bs_mkt_rest_api_get('/queue/simple?target=' . rawurlencode($ipAddress . '/32'));

        if ($response['ok'] && !empty($response['data'])) {
            $queue = $response['data'][0];

            // میکروتیک بایت‌ها را به صورت "آپلود/دانلود" می‌دهد
            $bytes = $queue['bytes'] ?? '0/0';
            $parts = explode('/', $bytes);

            $uploadBytes = isset($parts[0]) ? (int)$parts[0] : 0;
            $downloadBytes = isset($parts[1]) ? (int)$parts[1] : 0;

            return [
                'status' => true,
                'data' => [
                    'upload' => $uploadBytes,
                    'download' => $downloadBytes,
                    'total' => $uploadBytes + $downloadBytes
                ]
            ];
        }

        return [
            'status' => false,
            'message' => 'محدودیت سرعت (Queue) این کاربر در سرور یافت نشد.'
        ];
    }


    public function getAllPeers(): array
    {
        if (!$this->connect()) {
            return [];
        }

        $response = $this->api->bs_mkt_rest_api_get("/interface/wireguard/peers");
        if ($response['ok'] && !empty($response['data'])) {
            return $response['data'];
        }

        return [];
    }


    public function cleanupOrphanQueues(): array
    {
        if (!$this->connect()) {
            return ['status' => false, 'message' => 'سرور میکروتیک در دسترس نیست.'];
        }

        $deleted = 0;
        $errors = [];

        // ۱. دریافت همه Queueها
        $queues = $this->api->bs_mkt_rest_api_get("/queue/simple");
        if (!$queues['ok'] || empty($queues['data'])) {
            return ['status' => true, 'message' => 'هیچ Queueای یافت نشد.', 'deleted' => 0];
        }

        // ۲. دریافت همه Peerهای فعال (برای مقایسه)
        $peers = $this->api->bs_mkt_rest_api_get("/interface/wireguard/peers");
        $activeIps = [];
        $activeNames = [];
        if ($peers['ok'] && !empty($peers['data'])) {
            foreach ($peers['data'] as $peer) {
                if (isset($peer['allowed-address'])) {
                    $activeIps[] = $peer['allowed-address'];
                }
                if (isset($peer['comment']) && !empty($peer['comment'])) {
                    $activeNames[] = $peer['comment'];
                }
            }
        }

        // ۳. بررسی هر Queue
        foreach ($queues['data'] as $queue) {
            $target = $queue['target'] ?? '';
            $name = $queue['name'] ?? '';
            $isOrphan = true;

            // بررسی بر اساس IP (target)
            if ($target && in_array($target, $activeIps)) {
                $isOrphan = false;
            }

            // بررسی بر اساس نام (اگر Queue با نام کاربری ساخته شده باشد)
            if (!$isOrphan && $name && in_array($name, $activeNames)) {
                $isOrphan = false;
            }

            if ($isOrphan) {
                $result = $this->api->bs_mkt_rest_api_del("/queue/simple/{$queue['.id']}");
                if ($result['ok']) {
                    $deleted++;
                } else {
                    $errors[] = "خطا در حذف Queue {$name}: " . ($result['error'] ?? 'نامشخص');
                }
            }
        }

        return [
            'status' => true,
            'message' => "{$deleted} Queue اورفان حذف شد.",
            'deleted' => $deleted,
            'errors' => $errors,
        ];
    }

    // ==========================================
    // متدهای کمکی (Private Helpers)
    // ==========================================

    /**
     * Public accessor used by the mobile WireGuard endpoint.
     *
     * @return array{public_key: string, listen_port: int}
     */
    public function interfaceInfo(): array
    {
        $info = $this->getInterfaceInfo();

        if (! ($info['status'] ?? false)) {
            throw new \RuntimeException($info['message'] ?? 'WireGuard interface is unavailable.');
        }

        return [
            'public_key' => (string) $info['public_key'],
            'listen_port' => (int) $info['listen_port'],
        ];
    }

    private function getInterfaceInfo(): array
    {
        // متد GetInterfaceInfo به این دلیل که به صورت داخلی فقط داخل createClient صدا زده می‌شود،
        // نیازی به چک کردن مجدد متد connect() ندارد چون یک بار در متد والد بررسی شده است.
        $interface = $this->api->bs_mkt_rest_api_get('/interface/wireguard?name=ROS_WG_USERS');

        if ($interface['ok'] && !empty($interface['data'])) {
            $data = $interface['data'][0];
            return [
                'status' => true,
                'public_key' => $data['public-key'],
                'listen_port' => $data['listen-port'],
            ];
        }

        return ['status' => false, 'message' => 'اینترفیس ROS_WG_USERS در سرور میکروتیک یافت نشد.'];
    }

    private function findAvailableIp(): string|false
    {
        for ($i = 2; $i <= 254; $i++) {
            $ip = "12.11.10.{$i}";
            $exists = WireGuardUsers::where('server_id', $this->server->id)->where('user_ip', $ip)->exists();
            if (!$exists) return $ip;
        }
        return false;
    }

    private function generateKeys(): array
    {
        $keypair = sodium_crypto_kx_keypair();
        return [
            'private' => base64_encode(sodium_crypto_kx_secretkey($keypair)),
            'public' => base64_encode(sodium_crypto_kx_publickey($keypair)),
        ];
    }

    private function readExistingConfig(string $profileName): array
    {
        $path = public_path('configs/' . basename($profileName) . '.conf');
        if (!is_file($path) || !is_readable($path)) return [];
        $content = file_get_contents($path) ?: '';
        preg_match('/^PrivateKey\s*=\s*(.+)$/mi', $content, $private);
        preg_match('/^Address\s*=\s*([^\/\s]+)(?:\/\d+)?$/mi', $content, $address);
        return ['private_key' => trim($private[1] ?? ''), 'ip_address' => trim($address[1] ?? '')];
    }

    private function generateConfigFile($clientPrivKey, $serverPubKey, $ipAddress, $serverPort, $fileName): void
    {
        $fileName = basename((string) $fileName);
        if (! preg_match('/^[A-Za-z0-9_-]{1,80}$/', $fileName)) {
            throw new \InvalidArgumentException('نام فایل کانفیگ معتبر نیست.');
        }

        $dir = public_path("configs");
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $confPath = "{$dir}/{$fileName}.conf";
        $pngPath = "{$dir}/{$fileName}.png";
        $serverIp = $this->server->l2tp_address;

        // One template for downloadable files and the mobile endpoint.
        $config = app(\App\Services\WireGuard\WireGuardConfigBuilder::class)->render([
            'private_key' => $clientPrivKey,
            'address' => $ipAddress . '/32',
            'dns' => '8.8.8.8',
            'server_public_key' => $serverPubKey,
            'endpoint_host' => $serverIp,
            'endpoint_port' => (int) $serverPort,
            'allowed_ips' => '0.0.0.0/0',
            'keepalive' => 10,
        ]);

        file_put_contents($confPath, $config);
        // Never build a shell string from user-controlled values.
        @exec('qrencode -t png -o ' . escapeshellarg($pngPath) . ' -r ' . escapeshellarg($confPath) . ' 2>/dev/null');
    }

    /* ------------------------------------------------------------------ */
    /* Reconciliation primitives: read carefully, mutate with verification. */
    /* ------------------------------------------------------------------ */

    /**
     * Read-only snapshot used by the reconciliation engine. A failed probe is
     * never reported as an empty server.
     *
     * @return array{ok: bool, peers: array, queues: array, error?: string, queue_error?: ?string, duration_ms: int}
     */
    public function probeInventory(): array
    {
        $started = microtime(true);
        $elapsed = fn () => (int) round((microtime(true) - $started) * 1000);

        if (! $this->connect()) {
            return [
                "ok" => false,
                "peers" => [],
                "queues" => [],
                "error" => "امکان برقراری ارتباط با سرور میکروتیک وجود ندارد.",
                "duration_ms" => $elapsed(),
            ];
        }

        $peers = $this->api->bs_mkt_rest_api_get("/interface/wireguard/peers");
        if (! ($peers["ok"] ?? false)) {
            return [
                "ok" => false,
                "peers" => [],
                "queues" => [],
                "error" => "دریافت Peerهای WireGuard ناموفق بود: " . ($peers["error"] ?? "پاسخ نامعتبر"),
                "duration_ms" => $elapsed(),
            ];
        }

        $managed = (string) config("reconciliation.wireguard.interface", "ROS_WG_USERS");
        $peerRows = array_values(array_filter($peers["data"] ?? [], function ($peer) use ($managed) {
            $interface = (string) ($peer["interface"] ?? "");
            return $interface === "" || $interface === $managed;
        }));

        $queues = $this->api->bs_mkt_rest_api_get("/queue/simple");
        $queueRows = ($queues["ok"] ?? false) ? ($queues["data"] ?? []) : [];
        $queueError = ($queues["ok"] ?? false) ? null : (string) ($queues["error"] ?? "دریافت Queueها ناموفق بود.");

        return [
            "ok" => true,
            "peers" => $peerRows,
            "queues" => $queueRows,
            "queue_error" => $queueError,
            "duration_ms" => $elapsed(),
        ];
    }

    /**
     * Delete a peer by RouterOS .id after re-reading and matching its key.
     * Returns success when the peer is already absent (idempotent).
     */
    public function deletePeerVerified(string $peerId, ?string $expectedPublicKey = null): array
    {
        if (! $this->connect()) {
            return ["status" => false, "message" => "سرور میکروتیک در دسترس نیست. حذف Peer انجام نشد."];
        }

        $peers = $this->api->bs_mkt_rest_api_get("/interface/wireguard/peers");
        if (! ($peers["ok"] ?? false)) {
            return ["status" => false, "message" => "وضعیت فعلی Peerها قابل خواندن نیست: " . ($peers["error"] ?? "نامشخص")];
        }

        $peer = collect($peers["data"] ?? [])->first(fn ($row) => (string) ($row[".id"] ?? "") === $peerId);
        if (! $peer) {
            return ["status" => true, "message" => "Peer از قبل روی سرور وجود ندارد.", "deleted" => false];
        }

        $currentKey = (string) ($peer["public-key"] ?? "");
        if ($expectedPublicKey !== null && $expectedPublicKey !== "" && ! hash_equals($expectedPublicKey, $currentKey)) {
            return ["status" => false, "message" => "Public Key روی سرور تغییر کرده است؛ برای جلوگیری از حذف اشتباه عملیات متوقف شد."];
        }

        $allowedAddress = trim((string) ($peer["allowed-address"] ?? ""));
        $primaryIp = trim(explode("/", explode(",", $allowedAddress)[0] ?? "")[0] ?? "");

        $deleted = $this->api->bs_mkt_rest_api_del("/interface/wireguard/peers/{$peerId}");
        if (! ($deleted["ok"] ?? false)) {
            return ["status" => false, "message" => "حذف Peer ناموفق بود: " . ($deleted["error"] ?? "نامشخص")];
        }

        // Remove the matching simple queues so accounting does not keep an orphan.
        $queues = $this->api->bs_mkt_rest_api_get("/queue/simple");
        if ($queues["ok"] ?? false) {
            foreach ($queues["data"] ?? [] as $queue) {
                $target = trim((string) ($queue["target"] ?? ""));
                if ($target === "") {
                    continue;
                }
                $queueIp = trim(explode("/", $target)[0] ?? "");
                if ($allowedAddress !== "" && ($target === $allowedAddress || ($primaryIp !== "" && $queueIp === $primaryIp))) {
                    $this->api->bs_mkt_rest_api_del("/queue/simple/{$queue[".id"]}");
                }
            }
        }

        $verify = $this->api->bs_mkt_rest_api_get("/interface/wireguard/peers");
        $stillThere = ($verify["ok"] ?? false) && collect($verify["data"] ?? [])->contains(fn ($row) => (string) ($row[".id"] ?? "") === $peerId);
        if ($stillThere) {
            return ["status" => false, "message" => "حذف Peer توسط سرور تأیید نشد."];
        }

        return ["status" => true, "message" => "Peer از سرور حذف و حذف آن تأیید شد.", "deleted" => true];
    }

    /** Enable/disable a peer by .id after verifying its key, then re-read it. */
    public function setPeerEnabledVerified(string $peerId, bool $enabled, ?string $expectedPublicKey = null): array
    {
        if (! $this->connect()) {
            return ["status" => false, "message" => "سرور میکروتیک در دسترس نیست."];
        }

        $peers = $this->api->bs_mkt_rest_api_get("/interface/wireguard/peers");
        if (! ($peers["ok"] ?? false)) {
            return ["status" => false, "message" => "وضعیت فعلی Peerها قابل خواندن نیست."];
        }

        $peer = collect($peers["data"] ?? [])->first(fn ($row) => (string) ($row[".id"] ?? "") === $peerId);
        if (! $peer) {
            return ["status" => false, "message" => "Peer روی سرور پیدا نشد؛ وضعیت تغییر کرده است."];
        }

        $currentKey = (string) ($peer["public-key"] ?? "");
        if ($expectedPublicKey !== null && $expectedPublicKey !== "" && ! hash_equals($expectedPublicKey, $currentKey)) {
            return ["status" => false, "message" => "Public Key روی سرور تغییر کرده است؛ عملیات متوقف شد."];
        }

        $currentlyDisabled = in_array(strtolower((string) ($peer["disabled"] ?? "false")), ["1", "true", "yes"], true);
        if ($currentlyDisabled === ! $enabled) {
            return ["status" => true, "message" => "وضعیت Peer از قبل مطابق درخواست بود.", "changed" => false];
        }

        $response = $this->api->bs_mkt_rest_api_upd("/interface/wireguard/peers/{$peerId}", [
            "disabled" => $enabled ? "no" : "yes",
        ]);

        $verify = $this->api->bs_mkt_rest_api_get("/interface/wireguard/peers");
        $fresh = ($verify["ok"] ?? false)
            ? collect($verify["data"] ?? [])->first(fn ($row) => (string) ($row[".id"] ?? "") === $peerId)
            : null;
        $freshDisabled = $fresh ? in_array(strtolower((string) ($fresh["disabled"] ?? "false")), ["1", "true", "yes"], true) : null;

        if ($freshDisabled !== ! $enabled) {
            return ["status" => false, "message" => "تغییر وضعیت Peer تأیید نشد: " . ($response["error"] ?? "پاسخ نامعتبر")];
        }

        return ["status" => true, "message" => "وضعیت Peer تغییر کرد و تأیید شد.", "changed" => true];
    }
}
