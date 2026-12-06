<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Nas;
use App\Models\WireGuardUsers;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only audit for WireGuard key confusion.
 *
 * The server public key is trusted only when the stored private key (or the
 * private key in the generated config file) derives that server key. All other
 * rows are reported for review instead of being overwritten in bulk.
 */
class WireGuardKeyAuditService
{
    public const SAFE_PUBLIC = "SAFE_UPDATE_PUBLIC_FROM_SERVER";
    public const SAFE_KEYS_FROM_CONFIG = "SAFE_UPDATE_KEYS_FROM_CONFIG";
    public const SAFE_PRIVATE_FROM_FILE = "SAFE_UPDATE_PRIVATE_FROM_FILE";
    public const DB_VALID_SERVER_FOREIGN = "DB_KEYPAIR_VALID_SERVER_PEER_FOREIGN";
    public const NO_PRIVATE = "NO_PRIVATE_KEY";
    public const MANUAL = "MANUAL_REVIEW";
    public const OK = "OK";
    public const NO_PEER = "NO_SERVER_PEER";
    public const NO_SERVER = "NO_SERVER";
    public const SERVER_UNREACHABLE = "SERVER_UNREACHABLE";

    public function audit(?int $serverId = null): array
    {
        $probes = [];
        $rows = [];
        $stats = [];

        $query = WireGuardUsers::with("account");
        if ($serverId !== null) {
            $query->where("server_id", $serverId);
        }

        foreach ($query->cursor() as $wg) {
            $server = Nas::find($wg->server_id);
            if (! $server) {
                $rows[] = $this->row($wg, null, $stats, self::NO_SERVER);
                continue;
            }

            if (! array_key_exists($server->id, $probes)) {
                try {
                    $probes[$server->id] = (new WireguardService($server))->probeInventory();
                } catch (Throwable) {
                    $probes[$server->id] = ["ok" => false];
                }
            }

            $probe = $probes[$server->id];
            if (! ($probe["ok"] ?? false)) {
                $rows[] = $this->row($wg, $server, $stats, self::SERVER_UNREACHABLE);
                continue;
            }

            $peer = $this->findPeer($probe["peers"] ?? [], $wg);
            $serverKey = $peer ? (string) ($peer["public-key"] ?? "") : "";
            $dbDerived = $this->derive($wg->client_private_key);
            $fileDerived = $this->derive($this->configPrivate($wg->profile_name));
            $stored = (string) $wg->public_key;

            if (! $peer) {
                $category = self::NO_PEER;
            } elseif ($dbDerived && $serverKey && hash_equals($dbDerived, $serverKey)) {
                $category = $stored === $serverKey ? self::OK : self::SAFE_PUBLIC;
            } elseif ($fileDerived && $serverKey && hash_equals($fileDerived, $serverKey)) {
                $category = self::SAFE_KEYS_FROM_CONFIG;
            } elseif ($dbDerived && $stored && hash_equals($dbDerived, $stored)) {
                $category = $serverKey === $stored ? self::OK : self::DB_VALID_SERVER_FOREIGN;
            } elseif ($fileDerived && $stored && hash_equals($fileDerived, $stored)) {
                $category = self::SAFE_PRIVATE_FROM_FILE;
            } elseif (! $dbDerived && ! $fileDerived) {
                $category = self::NO_PRIVATE;
            } else {
                $category = self::MANUAL;
            }

            $storedKeyOnServer = false;
            if ($stored !== "") {
                foreach ($probe["peers"] ?? [] as $candidatePeer) {
                    if (hash_equals($stored, (string) ($candidatePeer["public-key"] ?? ""))) {
                        $storedKeyOnServer = true;
                        break;
                    }
                }
            }

            $serverKeyOwner = $serverKey !== "" ? WireGuardUsers::where("public_key", $serverKey)->value("id") : null;

            $rows[] = $this->row($wg, $server, $stats, $category, [
                "peer_id" => (string) ($peer[".id"] ?? ""),
                "peer_disabled" => (bool) ($peer["disabled"] ?? false),
                "server_key" => $serverKey,
                "db_derived" => $dbDerived,
                "file_derived" => $fileDerived,
                "stored_key" => $stored,
                "stored_key_on_server" => $storedKeyOnServer,
                "server_key_owner_wg" => $serverKeyOwner,
            ]);
        }

        return ["rows" => $rows, "stats" => $stats, "probed_at" => now()];
    }

    public function repairSafe(array $audit, ?int $actorId = null): array
    {
        $updated = 0;
        $failed = 0;
        $results = [];

        foreach ($audit["rows"] as $row) {
            if (! in_array($row["category"], [self::SAFE_PUBLIC, self::SAFE_KEYS_FROM_CONFIG, self::SAFE_PRIVATE_FROM_FILE], true)) {
                continue;
            }

            try {
                DB::transaction(function () use ($row, &$updated) {
                    $wg = WireGuardUsers::lockForUpdate()->find($row["wg_id"]);
                    if (! $wg) {
                        throw new \RuntimeException("رکورد WireGuard یافت نشد.");
                    }

                    if ($row["category"] === self::SAFE_PUBLIC) {
                        $derived = $this->derive($wg->client_private_key);
                        if (! $derived || ! hash_equals((string) $derived, (string) $row["server_key"])) {
                            throw new \RuntimeException("کلید خصوصی دیتابیس دیگر با سرور هم‌خوان نیست.");
                        }
                        $wg->public_key = $row["server_key"];
                    } elseif ($row["category"] === self::SAFE_KEYS_FROM_CONFIG) {
                        $private = $this->configPrivate($wg->profile_name);
                        $derived = $this->derive($private);
                        if (! $private || ! $derived || ! hash_equals((string) $derived, (string) $row["server_key"])) {
                            throw new \RuntimeException("فایل کانفیگ دیگر با سرور هم‌خوان نیست.");
                        }
                        $wg->client_private_key = $private;
                        $wg->public_key = $row["server_key"];
                    } elseif ($row["category"] === self::SAFE_PRIVATE_FROM_FILE) {
                        $private = $this->configPrivate($wg->profile_name);
                        $derived = $this->derive($private);
                        if (! $private || ! $derived || ! hash_equals((string) $derived, (string) $row["stored_key"])) {
                            throw new \RuntimeException("فایل کانفیگ دیگر با Public Key دیتابیس هم‌خوان نیست.");
                        }
                        $wg->client_private_key = $private;
                    }

                    $wg->save();
                    $updated++;
                });

                AuditLog::create([
                    "user_id" => $actorId,
                    "action" => "wireguard.key_audit.repair",
                    "entity" => "wireguard_users",
                    "entity_id" => $row["wg_id"],
                    "old_value" => ["category" => $row["category"], "public_key" => $row["stored_key"]],
                    "new_value" => ["category" => $row["category"], "server_key" => $row["server_key"]],
                    "ip" => $this->requestIp(),
                ]);

                $results[] = ["wg_id" => $row["wg_id"], "ok" => true, "category" => $row["category"]];
            } catch (Throwable $e) {
                $failed++;
                $results[] = ["wg_id" => $row["wg_id"], "ok" => false, "category" => $row["category"], "error" => $e->getMessage()];
            }
        }

        return ["updated" => $updated, "failed" => $failed, "results" => $results];
    }

    private function row(WireGuardUsers $wg, ?Nas $server, array &$stats, string $category, array $extra = []): array
    {
        $stats[$category] = ($stats[$category] ?? 0) + 1;

        return array_merge([
            "wg_id" => (int) $wg->id,
            "account_id" => (int) $wg->user_id,
            "username" => $wg->account?->username,
            "server_id" => (int) $wg->server_id,
            "server_name" => $server?->name,
            "profile_name" => $wg->profile_name,
            "user_ip" => $wg->user_ip,
            "category" => $category,
            "stored_key" => (string) $wg->public_key,
            "server_key" => "",
            "db_derived" => null,
            "file_derived" => null,
            "peer_id" => null,
            "peer_disabled" => null,
            "stored_key_on_server" => false,
            "server_key_owner_wg" => null,
        ], $extra);
    }

    private function findPeer(array $peers, WireGuardUsers $wg): ?array
    {
        if ($wg->user_ip) {
            foreach ($peers as $peer) {
                $allowed = (string) ($peer["allowed-address"] ?? "");
                $ip = trim(explode("/", explode(",", $allowed)[0])[0]);
                if ($ip === $wg->user_ip) {
                    return $peer;
                }
            }
        }

        if ($wg->public_key) {
            foreach ($peers as $peer) {
                if (hash_equals((string) $wg->public_key, (string) ($peer["public-key"] ?? ""))) {
                    return $peer;
                }
            }
        }

        return null;
    }

    private function derive(?string $private): ?string
    {
        $private = trim((string) $private);
        if ($private === "") {
            return null;
        }

        $raw = base64_decode($private, true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_BOX_SECRETKEYBYTES) {
            return null;
        }

        return base64_encode(sodium_crypto_scalarmult_base($raw));
    }

    private function configPrivate(?string $profile): ?string
    {
        if (! $profile) {
            return null;
        }

        $path = public_path("configs/" . basename($profile) . ".conf");
        if (! is_file($path)) {
            return null;
        }

        $content = (string) file_get_contents($path);
        if (! preg_match("/^PrivateKey\s*=\s*(.+)$/mi", $content, $match)) {
            return null;
        }

        return trim($match[1]);
    }

    private function requestIp(): ?string
    {
        try {
            return request()->ip();
        } catch (Throwable) {
            return null;
        }
    }
}

