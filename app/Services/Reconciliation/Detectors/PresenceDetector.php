<?php

namespace App\Services\Reconciliation\Detectors;

use App\Enums\Reconciliation\IssueType;
use App\Services\Reconciliation\PeerMatcher;
use App\Support\Reconciliation\DetectedIssue;
use App\Support\Reconciliation\DetectionContext;
use App\Support\Reconciliation\ServerPeer;

class PresenceDetector implements Detector
{
    public function __construct(private readonly PeerMatcher $matcher) {}

    public function detect(DetectionContext $context): array
    {
        $issues = [];
        $pairing = $this->matcher->pair($context);

        foreach ($pairing["pairs"] as $pair) {
            $db = $pair["db"];
            $peer = $pair["server"];

            $dbEnabled = $db->enabled && ($db->accountEnabled ?? true);

            if ($dbEnabled && $peer->disabled) {
                $issues[] = new DetectedIssue(
                    type: IssueType::DatabaseActiveServerDisabled,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "سرویس فعال است اما Peer روی سرور غیرفعال شده",
                    summary: "اکانت " . ($db->profileName ?: "#{$db->wgId}") . " در دیتابیس فعال است ولی Peer روی سرور غیرفعال است.",
                    dbState: "ACTIVE",
                    serverState: "DISABLED",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    serverPeerId: $peer->id,
                    interface: $peer->interface,
                    serverDisabled: true,
                    evidence: $this->evidence($db, $peer, $pair["matched_by"]),
                );
            }

            if (! $dbEnabled && $peer->isActive()) {
                $issues[] = new DetectedIssue(
                    type: IssueType::DatabaseDisabledServerActive,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "سرویس غیرفعال است اما Peer روی سرور فعال است",
                    summary: "اکانت " . ($db->profileName ?: "#{$db->wgId}") . " در دیتابیس غیرفعال است ولی Peer روی سرور فعال مانده است.",
                    dbState: "DISABLED",
                    serverState: "ACTIVE",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    serverPeerId: $peer->id,
                    interface: $peer->interface,
                    lastHandshakeAt: $peer->lastHandshakeAt($context->probe->scannedAt)?->toDateTimeString(),
                    lastHandshakeSeconds: $peer->lastHandshakeSeconds(),
                    serverRx: $peer->rx,
                    serverTx: $peer->tx,
                    serverDisabled: false,
                    evidence: $this->evidence($db, $peer, $pair["matched_by"]),
                    recommendedAction: null,
                );
            }
        }

        foreach ($pairing["unmatched_db"] as $db) {
            if ($db->accountArchived) {
                continue;
            }

            // A disabled service without a peer is already in the desired state.
            if (! $db->enabled && ! ($db->accountEnabled ?? false)) {
                continue;
            }

            $issues[] = new DetectedIssue(
                type: IssueType::DatabaseOnlyPeer,
                serverId: $context->server->id,
                identity: $db->identity(),
                title: "سرویس در دیتابیس ثبت شده اما Peer روی سرور وجود ندارد",
                summary: "اکانت " . ($db->profileName ?: "#{$db->wgId}") . " روی سرور " . $context->server->name . " پیدا نشد.",
                dbState: $db->dbState(),
                serverState: "MISSING",
                accountId: $db->accountId,
                wireguardUserId: $db->wgId,
                ownerId: $db->ownerId,
                publicKey: $db->publicKey,
                ip: $db->ip,
                evidence: ["db" => $this->safeDb($db), "matched_by" => "none"],
            );
        }

        foreach ($pairing["unmatched_server"] as $peer) {
            $globalOwners = $peer->publicKey ? ($context->globalByKey[$peer->publicKey] ?? []) : [];
            $ipOwners = $peer->primaryIp() ? ($context->globalByIp[$peer->primaryIp()] ?? []) : [];

            $otherServerOwner = collect($globalOwners)->first(fn ($db) => (int) $db->serverId !== (int) $context->server->id);
            if (! $otherServerOwner && $ipOwners) {
                $otherServerOwner = collect($ipOwners)->first(fn ($db) => (int) $db->serverId !== (int) $context->server->id);
            }

            if ($otherServerOwner) {
                $issues[] = new DetectedIssue(
                    type: IssueType::PeerOnWrongServer,
                    serverId: $context->server->id,
                    identity: $peer->identity(),
                    title: "Peer روی سرور اشتباه قرار دارد",
                    summary: "این Peer به سرویس اکانت #{$otherServerOwner->accountId} تعلق دارد که در دیتابیس به سرور دیگری اختصاص یافته است.",
                    dbState: "ASSIGNED_TO_OTHER_SERVER",
                    serverState: $peer->disabled ? "DISABLED" : "ACTIVE",
                    accountId: $otherServerOwner->accountId,
                    wireguardUserId: $otherServerOwner->wgId,
                    ownerId: $otherServerOwner->ownerId,
                    publicKey: $peer->publicKey,
                    ip: $peer->primaryIp(),
                    serverPeerId: $peer->id,
                    interface: $peer->interface,
                    lastHandshakeAt: $peer->lastHandshakeAt($context->probe->scannedAt)?->toDateTimeString(),
                    lastHandshakeSeconds: $peer->lastHandshakeSeconds(),
                    serverRx: $peer->rx,
                    serverTx: $peer->tx,
                    serverDisabled: $peer->disabled,
                    evidence: ["server_peer" => $peer->safe, "db_owner_server_id" => $otherServerOwner->serverId, "expected_server_id" => $context->server->id],
                );
                continue;
            }

            $issues[] = new DetectedIssue(
                type: IssueType::ServerOnlyPeer,
                serverId: $context->server->id,
                identity: $peer->identity(),
                title: "Peer روی سرور وجود دارد اما رکوردی در دیتابیس ندارد",
                summary: "Peer با IP " . ($peer->primaryIp() ?? "نامشخص") . " روی سرور " . $context->server->name . " بدون سرویس متناظر است.",
                dbState: "MISSING",
                serverState: $peer->disabled ? "DISABLED" : "ACTIVE",
                publicKey: $peer->publicKey,
                ip: $peer->primaryIp(),
                serverPeerId: $peer->id,
                interface: $peer->interface,
                lastHandshakeAt: $peer->lastHandshakeAt($context->probe->scannedAt)?->toDateTimeString(),
                lastHandshakeSeconds: $peer->lastHandshakeSeconds(),
                serverRx: $peer->rx,
                serverTx: $peer->tx,
                serverDisabled: $peer->disabled,
                evidence: ["server_peer" => $peer->safe, "matched_by" => "none"],
            );
        }

        return $issues;
    }

    private function evidence($db, ServerPeer $peer, string $matchedBy): array
    {
        return [
            "db" => $this->safeDb($db),
            "server_peer" => $peer->safe,
            "matched_by" => $matchedBy,
        ];
    }

    private function safeDb($db): array
    {
        return [
            "wireguard_user_id" => $db->wgId,
            "account_id" => $db->accountId,
            "owner_id" => $db->ownerId,
            "profile_name" => $db->profileName,
            "public_key" => $db->publicKey,
            "ip" => $db->ip,
            "peer_enabled" => $db->enabled,
            "account_enabled" => $db->accountEnabled,
            "archived" => $db->accountArchived,
            "usage" => $db->usage,
            "max_usage" => $db->maxUsage,
            "expire_date" => $db->expireDate?->toDateTimeString(),
        ];
    }
}

