<?php

namespace App\Services;

use App\Enums\Reconciliation\LifecycleEventType;
use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\Nas;
use App\Models\ServiceLifecycleEvent;
use App\Models\User;
use App\Models\WireGuardKeyHistory;
use App\Models\WireGuardUsers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Safe WireGuard server migration.
 *
 * The old implementation deleted the source peer before creating the target
 * peer, never updated accounts.wg_server_id/config_limit, and could leave a
 * user with no working config. This service creates the target first, verifies
 * it, updates every DB field in one transaction, and only then removes the old
 * peer. On any failure the target peer is rolled back and the old peer/config
 * remain untouched.
 */
class WireGuardServerMigrationService
{
    public function migrate(Accounts $account, int $wgConfigId, int $targetServerId, ?User $actor = null): array
    {
        $lock = null;

        try {
            $account = Accounts::with("group")->find($account->id);
            if (! $account || $account->service_group !== "wireguard") {
                return $this->failure("این سرویس از نوع WireGuard نیست.");
            }

            $wg = WireGuardUsers::where("id", $wgConfigId)
                ->where("user_id", $account->id)
                ->first();

            if (! $wg) {
                return $this->failure("کانفیگ WireGuard یافت نشد یا به این سرویس تعلق ندارد.");
            }

            $target = Nas::whereKey($targetServerId)
                ->where("is_enabled", 1)
                ->supportsProtocol("wireguard")
                ->first();

            if (! $target) {
                return $this->failure("سرور مقصد فعال و WireGuard نیست.");
            }

            if ((int) $wg->server_id === (int) $target->id) {
                return $this->failure("این کانفیگ از قبل روی همین سرور است.");
            }

            $source = Nas::find($wg->server_id);
            if (! $source) {
                return $this->failure("سرور فعلی این کانفیگ در دیتابیس یافت نشد؛ انتقال انجام نشد.");
            }

            $lock = Cache::lock("wg-server-migration:{$wg->id}", 180);
            if (! $lock->get()) {
                return $this->failure("انتقال دیگری برای این کانفیگ در حال اجراست. لطفاً چند لحظه بعد تلاش کنید.");
            }

            // Re-read under the lock; a concurrent move must not be overwritten.
            $account->refresh();
            $wg->refresh();
            $source->refresh();
            $target->refresh();

            if ((int) $wg->server_id !== (int) $source->id) {
                return $this->failure("وضعیت این کانفیگ تغییر کرده است؛ صفحه را تازه کنید و دوباره تلاش کنید.");
            }

            $sourceService = new WireguardService($source);
            $targetService = new WireguardService($target);

            $sourceProbe = $sourceService->probeInventory();
            if (! ($sourceProbe["ok"] ?? false)) {
                return $this->failure("سرور فعلی در دسترس نیست؛ برای جلوگیری از قطعی سرویس انتقال انجام نشد.");
            }

            $oldPeer = $this->findPeer($sourceProbe["peers"] ?? [], $wg->public_key, $wg->user_ip);
            if ($wg->public_key && $oldPeer && ! empty($oldPeer["public-key"]) && ! hash_equals((string) $wg->public_key, (string) $oldPeer["public-key"])) {
                return $this->failure("وضعیت Peer روی سرور فعلی تغییر کرده است؛ انتقال انجام نشد.");
            }

            $targetProbe = $targetService->probeInventory();
            if (! ($targetProbe["ok"] ?? false)) {
                return $this->failure("سرور مقصد در دسترس نیست؛ انتقال انجام نشد.");
            }

            $speed = (string) ($account->group?->mikrotik_speed ?: ($wg->config_limit ?: "80M/10M"));
            $created = $targetService->createClient($account->username, $speed);

            if (! ($created["status"] ?? false)) {
                return $this->failure("ساخت Peer روی سرور مقصد ناموفق بود: " . ($created["message"] ?? "نامشخص"));
            }

            $newData = $created["data"] ?? [];
            $newKey = $newData["client_public_key"] ?? null;
            $newPrivateKey = $newData["client_private_key"] ?? null;
            $newProfile = $newData["config_file"] ?? null;
            $newIp = $newData["ip_address"] ?? null;

            if (! $newKey || ! $newPrivateKey || ! $newProfile || ! $newIp) {
                return $this->failure("سرور مقصد اطلاعات کامل کانفیگ را برنگرداند؛ انتقال انجام نشد.");
            }

            try {
                $afterProbe = $targetService->probeInventory();
                if (! ($afterProbe["ok"] ?? false)) {
                    throw new RuntimeException("بررسی وضعیت سرور مقصد پس از ساخت Peer ناموفق بود.");
                }

                $newPeer = $this->findPeer($afterProbe["peers"] ?? [], $newKey, $newIp);
                if (! $newPeer) {
                    throw new RuntimeException("Peer جدید روی سرور مقصد تأیید نشد.");
                }

                if ($this->hasDuplicateIp($afterProbe["peers"] ?? [], $newPeer, $newIp)) {
                    throw new RuntimeException("IP جدید روی سرور مقصد با Peer دیگری تداخل دارد.");
                }

                $enabled = $this->shouldBeEnabled($account, $wg);
                if (! $enabled) {
                    $disabled = $targetService->setPeerEnabledVerified((string) ($newPeer[".id"] ?? ""), false, $newKey);
                    if (! ($disabled["status"] ?? false)) {
                        throw new RuntimeException("Peer جدید ساخته شد اما غیرفعال‌سازی آن ناموفق بود.");
                    }
                }

                DB::transaction(function () use ($account, $wg, $source, $target, $newKey, $newPrivateKey, $newProfile, $newIp, $speed, $enabled) {
                    $fresh = WireGuardUsers::lockForUpdate()->find($wg->id);
                    if (! $fresh || (int) $fresh->server_id !== (int) $source->id) {
                        throw new RuntimeException("وضعیت کانفیگ تغییر کرده است؛ انتقال انجام نشد.");
                    }

                    if ($fresh->public_key) {
                        WireGuardKeyHistory::create([
                            "account_id" => $fresh->user_id,
                            "wireguard_user_id" => $fresh->id,
                            "server_id" => $fresh->server_id,
                            "public_key" => $fresh->public_key,
                            "profile_name" => $fresh->profile_name,
                            "user_ip" => $fresh->user_ip,
                            "replaced_by_public_key" => $newKey,
                            "replaced_by_server_id" => $target->id,
                            "replaced_at" => now(),
                            "source" => "server_migration",
                            "metadata" => [
                                "old_profile" => $fresh->profile_name,
                                "new_profile" => $newProfile,
                                "from_server_id" => $source->id,
                                "to_server_id" => $target->id,
                            ],
                        ]);
                    }

                    $fresh->server_id = $target->id;
                    $fresh->public_key = $newKey;
                    $fresh->client_private_key = $newPrivateKey;
                    $fresh->user_ip = $newIp;
                    $fresh->profile_name = $newProfile;
                    $fresh->config_limit = $speed;
                    $fresh->is_enabled = $enabled ? 1 : 0;
                    $fresh->last_rx = 0;
                    $fresh->last_tx = 0;
                    $fresh->save();

                    $freshAccount = Accounts::lockForUpdate()->find($account->id);
                    if ($freshAccount) {
                        $configCount = WireGuardUsers::where("user_id", $freshAccount->id)->count();
                        if ($configCount === 1 || (int) $freshAccount->wg_server_id === (int) $source->id) {
                            $freshAccount->forceFill(["wg_server_id" => $target->id])->save();
                        }
                    }
                });
            } catch (Throwable $e) {
                $this->cleanupCreatedPeer($targetService, $newKey, $newProfile);

                return $this->failure("انتقال انجام نشد و تغییرات سرور مقصد برگشت داده شد: " . $e->getMessage());
            }

            $warning = null;
            if ($oldPeer) {
                $oldPeerId = (string) ($oldPeer[".id"] ?? "");
                $oldPeerKey = ! empty($oldPeer["public-key"]) ? (string) $oldPeer["public-key"] : null;
                $deleted = $oldPeerId !== ""
                    ? $sourceService->deletePeerVerified($oldPeerId, $oldPeerKey)
                    : $sourceService->removeClient((string) ($oldPeerKey ?: $wg->public_key));
                if (! ($deleted["status"] ?? false)) {
                    $warning = "Peer قدیمی روی سرور مبدأ حذف نشد: " . ($deleted["message"] ?? "نامشخص");
                    Log::warning("WireGuard migration old peer deletion failed", ["wg_id" => $wg->id, "error" => $warning]);
                }
            }

            if (! $warning) {
                $this->archiveOldConfig($wg->profile_name);
            }

            $oldServerName = $source->name;
            $newServerName = $target->name;

            try {
                ServiceLifecycleEvent::record(
                    (int) $account->id,
                    LifecycleEventType::ServerChanged,
                    "wg_server_migration",
                    [
                        "from_server_id" => $source->id,
                        "to_server_id" => $target->id,
                        "old_profile" => $wg->profile_name,
                        "new_profile" => $newProfile,
                    ],
                    $actor?->id,
                    (int) $wg->id,
                    (int) $target->id,
                );
            } catch (Throwable) {
                // Historical evidence is best effort.
            }

            try {
                AuditLog::create([
                    "user_id" => $actor?->id,
                    "action" => "wireguard.server_migration",
                    "entity" => "accounts",
                    "entity_id" => $account->id,
                    "old_value" => ["server_id" => $source->id, "profile" => $wg->profile_name, "public_key" => $wg->public_key],
                    "new_value" => ["server_id" => $target->id, "profile" => $newProfile, "public_key" => $newKey, "ip" => $newIp],
                    "ip" => $this->requestIp(),
                ]);
            } catch (Throwable) {
                // Never fail the migration because audit storage failed.
            }

            $operatorName = $actor?->name ?? "سیستم";
            try {
                ActivityLogger::log(
                    (int) $account->id,
                    "سرور کانفیگ WireGuard اکانت {$account->username} توسط {$operatorName} از [{$oldServerName}] به [{$newServerName}] منتقل شد.",
                    1,
                    1,
                );
            } catch (Throwable) {
                // Best effort.
            }

            $message = "انتقال با موفقیت انجام شد. کانفیگ جدید روی سرور {$newServerName} ساخته شد؛ مشتری باید QR/فایل جدید را دریافت کند.";
            if ($warning) {
                $message .= " هشدار: " . $warning;
            }

            return [
                "status" => true,
                "message" => $message,
                "warning" => $warning,
                "data" => [
                    "server_id" => $target->id,
                    "server_name" => $newServerName,
                    "profile_name" => $newProfile,
                    "public_key" => $newKey,
                    "user_ip" => $newIp,
                    "config_limit" => $speed,
                ],
            ];
        } catch (Throwable $e) {
            Log::error("WireGuard server migration failed: " . $e->getMessage(), [
                "account_id" => $account->id ?? null,
                "wg_id" => $wgConfigId,
                "target_server_id" => $targetServerId,
            ]);

            return $this->failure("خطای سیستمی در انتقال: " . $e->getMessage());
        } finally {
            if ($lock) {
                try {
                    $lock->release();
                } catch (Throwable) {
                    // Lock may have expired.
                }
            }
        }
    }

    private function shouldBeEnabled(Accounts $account, WireGuardUsers $wg): bool
    {
        if (! (bool) $wg->is_enabled || ! (bool) $account->is_enabled) {
            return false;
        }

        if ($account->expire_date && Carbon::parse($account->expire_date)->isPast()) {
            return false;
        }

        if ((int) $account->max_usage > 0 && (int) $account->usage >= (int) $account->max_usage) {
            return false;
        }

        if ($account->group && ! $account->group->is_enabled) {
            return false;
        }

        return true;
    }

    private function findPeer(array $peers, ?string $key, ?string $ip): ?array
    {
        if ($key) {
            foreach ($peers as $peer) {
                if (! empty($peer["public-key"]) && hash_equals((string) $key, (string) $peer["public-key"])) {
                    return $peer;
                }
            }
        }

        if ($ip) {
            foreach ($peers as $peer) {
                if (in_array($ip, $this->allowedIps($peer), true)) {
                    return $peer;
                }
            }
        }

        return null;
    }

    private function allowedIps(array $peer): array
    {
        $address = (string) ($peer["allowed-address"] ?? "");
        $ips = [];
        foreach (explode(",", $address) as $part) {
            $ip = trim(explode("/", trim($part), 2)[0]);
            if ($ip !== "") {
                $ips[] = $ip;
            }
        }

        return $ips;
    }

    private function hasDuplicateIp(array $peers, array $newPeer, string $newIp): bool
    {
        foreach ($peers as $peer) {
            if (($peer[".id"] ?? null) === ($newPeer[".id"] ?? null)) {
                continue;
            }
            if (in_array($newIp, $this->allowedIps($peer), true)) {
                return true;
            }
        }

        return false;
    }

    private function cleanupCreatedPeer(WireguardService $service, string $publicKey, ?string $profile): void
    {
        try {
            $probe = $service->probeInventory();
            $peer = ($probe["ok"] ?? false) ? $this->findPeer($probe["peers"] ?? [], $publicKey, null) : null;
            if ($peer && ! empty($peer[".id"])) {
                $service->deletePeerVerified((string) $peer[".id"], $publicKey);
            } else {
                $service->removeClient($publicKey);
            }
        } catch (Throwable $e) {
            Log::error("Could not roll back target WireGuard peer: " . $e->getMessage());
        }

        if ($profile) {
            $this->deleteConfigFiles($profile);
        }
    }

    private function archiveOldConfig(?string $profile): void
    {
        if (! $profile) {
            return;
        }

        try {
            $directory = storage_path("app/archived-wg-configs");
            File::ensureDirectoryExists($directory);
            foreach (["conf", "png"] as $extension) {
                $path = public_path("configs/" . basename($profile) . "." . $extension);
                if (File::exists($path)) {
                    File::move($path, $directory . "/" . basename($profile) . "-" . now()->format("YmdHis") . "." . $extension);
                }
            }
        } catch (Throwable $e) {
            Log::warning("Could not archive old WireGuard config: " . $e->getMessage());
        }
    }

    private function deleteConfigFiles(string $profile): void
    {
        try {
            foreach (["conf", "png"] as $extension) {
                $path = public_path("configs/" . basename($profile) . "." . $extension);
                if (File::exists($path)) {
                    File::delete($path);
                }
            }
        } catch (Throwable $e) {
            Log::warning("Could not delete rolled back WireGuard config: " . $e->getMessage());
        }
    }

    private function failure(string $message): array
    {
        return ["status" => false, "message" => $message];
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

