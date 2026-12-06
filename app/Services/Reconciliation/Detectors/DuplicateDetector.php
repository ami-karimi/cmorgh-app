<?php

namespace App\Services\Reconciliation\Detectors;

use App\Enums\Reconciliation\IssueType;
use App\Support\Reconciliation\DetectedIssue;
use App\Support\Reconciliation\DetectionContext;
use Illuminate\Support\Collection;

class DuplicateDetector implements Detector
{
    public function detect(DetectionContext $context): array
    {
        $issues = [];

        $dbByKey = collect($context->dbPeers)->filter(fn ($peer) => $peer->publicKey)->groupBy("publicKey");
        foreach ($dbByKey as $key => $group) {
            if ($group->count() < 2) {
                continue;
            }
            $first = $group->first();
            $issues[] = new DetectedIssue(
                type: IssueType::DuplicatePublicKey,
                serverId: $context->server->id,
                identity: "db-key:" . $key,
                title: "Public Key در دیتابیس تکراری است",
                summary: $group->count() . " رکورد WireGuard از یک Public Key استفاده می‌کنند؛ باید رکورد معتبر انتخاب شود.",
                dbState: "DUPLICATE",
                serverState: "UNKNOWN",
                accountId: $first->accountId,
                wireguardUserId: $first->wgId,
                ownerId: $first->ownerId,
                publicKey: $key,
                ip: $first->ip,
                evidence: ["wireguard_user_ids" => $group->pluck("wgId")->all(), "public_key" => $key],
            );
        }

        $dbByIp = collect($context->dbPeers)->filter(fn ($peer) => $peer->ip)->groupBy("ip");
        foreach ($dbByIp as $ip => $group) {
            if ($group->count() < 2) {
                continue;
            }
            $first = $group->first();
            $issues[] = new DetectedIssue(
                type: IssueType::IpConflict,
                serverId: $context->server->id,
                identity: "db-ip:" . $ip,
                title: "IP در دیتابیس به چند Peer تخصیص یافته است",
                summary: "آدرس " . $ip . " برای " . $group->count() . " رکورد WireGuard ثبت شده است.",
                dbState: "DUPLICATE",
                serverState: "UNKNOWN",
                accountId: $first->accountId,
                wireguardUserId: $first->wgId,
                ownerId: $first->ownerId,
                publicKey: $first->publicKey,
                ip: $ip,
                evidence: ["wireguard_user_ids" => $group->pluck("wgId")->all(), "ip" => $ip],
            );
        }

        $dbByAccount = collect($context->dbPeers)->filter(fn ($peer) => $peer->accountId)->groupBy("accountId");
        foreach ($dbByAccount as $accountId => $group) {
            if ($group->count() < 2) {
                continue;
            }
            $first = $group->first();
            $issues[] = new DetectedIssue(
                type: IssueType::MultiplePeersSameIdentity,
                serverId: $context->server->id,
                identity: "account:" . $accountId,
                title: "برای یک سرویس چند Peer ثبت شده است",
                summary: "اکانت #" . $accountId . " دارای " . $group->count() . " رکورد WireGuard روی این سرور است.",
                dbState: "MULTIPLE",
                serverState: "UNKNOWN",
                accountId: (int) $accountId,
                wireguardUserId: $first->wgId,
                ownerId: $first->ownerId,
                publicKey: $first->publicKey,
                ip: $first->ip,
                evidence: ["wireguard_user_ids" => $group->pluck("wgId")->all()],
            );
        }

        $serverByKey = collect($context->probe->peers)->filter(fn ($peer) => $peer->publicKey)->groupBy("publicKey");
        foreach ($serverByKey as $key => $group) {
            if ($group->count() < 2) {
                continue;
            }
            $first = $group->first();
            $issues[] = new DetectedIssue(
                type: IssueType::DuplicatePublicKey,
                serverId: $context->server->id,
                identity: "srv-key:" . $key,
                title: "Public Key روی سرور تکراری است",
                summary: $group->count() . " Peer روی سرور از یک Public Key استفاده می‌کنند.",
                dbState: "UNKNOWN",
                serverState: "DUPLICATE",
                publicKey: $key,
                ip: $first->primaryIp(),
                serverPeerId: $first->id,
                interface: $first->interface,
                serverDisabled: $first->disabled,
                evidence: ["server_peer_ids" => $group->pluck("id")->all(), "public_key" => $key],
            );
        }

        $serverByIp = collect($context->probe->peers)->flatMap(function ($peer) {
            return collect($peer->allowedIps)->map(fn ($ip) => ["ip" => $ip, "peer" => $peer]);
        })->groupBy("ip");

        foreach ($serverByIp as $ip => $group) {
            if ($group->count() < 2) {
                continue;
            }
            $firstPeer = $group->first()["peer"];
            $issues[] = new DetectedIssue(
                type: IssueType::IpConflict,
                serverId: $context->server->id,
                identity: "srv-ip:" . $ip,
                title: "IP روی سرور بین چند Peer مشترک است",
                summary: "آدرس " . $ip . " روی سرور به " . $group->count() . " Peer اختصاص یافته است.",
                dbState: "UNKNOWN",
                serverState: "CONFLICT",
                publicKey: $firstPeer->publicKey,
                ip: (string) $ip,
                serverPeerId: $firstPeer->id,
                interface: $firstPeer->interface,
                serverDisabled: $firstPeer->disabled,
                evidence: ["server_peer_ids" => $group->map(fn ($row) => $row["peer"]->id)->all(), "ip" => $ip],
            );
        }

        return $issues;
    }
}

