<?php

namespace App\Services\Reconciliation;

use App\Models\Nas;
use App\Models\WireGuardUsers;
use App\Services\Reconciliation\Contracts\PeerOperator;
use App\Services\WireguardService;
use App\Support\Reconciliation\DatabasePeer;
use App\Support\Reconciliation\OperationResult;
use App\Support\Reconciliation\ServerPeer;
use Illuminate\Support\Facades\DB;

class WireGuardPeerOperator implements PeerOperator
{
    public function protocol(): string
    {
        return "wireguard";
    }

    public function deletePeer(Nas $server, ServerPeer $peer): OperationResult
    {
        $service = new WireguardService($server);
        $result = $service->deletePeerVerified($peer->id, $peer->publicKey);

        if (! ($result["status"] ?? false)) {
            return OperationResult::failure((string) ($result["message"] ?? "حذف Peer ناموفق بود."));
        }

        return OperationResult::ok((string) ($result["message"] ?? "Peer حذف شد."), $result);
    }

    public function setPeerEnabled(Nas $server, ServerPeer $peer, bool $enabled): OperationResult
    {
        $service = new WireguardService($server);
        $result = $service->setPeerEnabledVerified($peer->id, $enabled, $peer->publicKey);

        if (! ($result["status"] ?? false)) {
            return OperationResult::failure((string) ($result["message"] ?? "تغییر وضعیت Peer ناموفق بود."));
        }

        return OperationResult::ok((string) ($result["message"] ?? "وضعیت Peer تغییر کرد."), $result);
    }

    public function recreatePeer(Nas $server, DatabasePeer $dbPeer): OperationResult
    {
        $model = WireGuardUsers::find($dbPeer->wgId);
        if (! $model) {
            return OperationResult::failure("رکورد WireGuard در دیتابیس یافت نشد.");
        }

        $service = new WireguardService($server);
        $result = $service->rebuildClient($model);

        if (! ($result["status"] ?? false)) {
            return OperationResult::failure((string) ($result["message"] ?? "ایجاد مجدد Peer ناموفق بود."));
        }

        return OperationResult::ok((string) ($result["message"] ?? "Peer ایجاد شد."), $result);
    }

    public function syncDatabaseMetadata(Nas $server, DatabasePeer $dbPeer, ServerPeer $peer, ?string $speedLimit = null): OperationResult
    {
        $model = WireGuardUsers::find($dbPeer->wgId);
        if (! $model) {
            return OperationResult::failure("رکورد WireGuard در دیتابیس یافت نشد.");
        }

        $ip = $peer->primaryIp();
        if (! $ip) {
            return OperationResult::failure("Peer روی سرور هیچ IP معتبری ندارد.");
        }

        $conflict = WireGuardUsers::where("server_id", $dbPeer->serverId)
            ->where("id", "!=", $dbPeer->wgId)
            ->where(function ($query) use ($ip) {
                $query->where("user_ip", $ip);
            })
            ->exists();

        if ($conflict) {
            return OperationResult::failure("IP {$ip} در دیتابیس به Peer دیگری تخصیص یافته است.");
        }

        DB::transaction(function () use ($model, $ip, $speedLimit) {
            $model->user_ip = $ip;
            if ($speedLimit !== null && $speedLimit !== "") {
                $model->config_limit = $speedLimit;
            }
            $model->save();
        });

        return OperationResult::ok("اطلاعات دیتابیس با سرور همگام شد.", ["ip" => $ip]);
    }

    public function updateSpeedLimit(Nas $server, DatabasePeer $dbPeer, string $limit): OperationResult
    {
        if (trim($limit) === "") {
            return OperationResult::failure("محدودیت سرعت هدف مشخص نیست.");
        }

        $service = new WireguardService($server);
        $result = $service->updateClientSpeed((string) $dbPeer->ip, $dbPeer->profileName, $limit);

        if (! ($result["status"] ?? false)) {
            return OperationResult::failure((string) ($result["message"] ?? "اصلاح محدودیت سرعت ناموفق بود."));
        }

        WireGuardUsers::whereKey($dbPeer->wgId)->update(["config_limit" => $limit]);

        return OperationResult::ok((string) ($result["message"] ?? "محدودیت سرعت اصلاح شد."), ["limit" => $limit]);
    }
}

