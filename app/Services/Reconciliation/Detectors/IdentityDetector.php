<?php

namespace App\Services\Reconciliation\Detectors;

use App\Enums\Reconciliation\IssueType;
use App\Services\Reconciliation\PeerMatcher;
use App\Support\Reconciliation\DetectedIssue;
use App\Support\Reconciliation\DetectionContext;

class IdentityDetector implements Detector
{
    private const KEY_PATTERN = "/^[A-Za-z0-9+\/]{42}[AEIMQUYcgkosw048]=$/";

    public function __construct(private readonly PeerMatcher $matcher) {}

    public function detect(DetectionContext $context): array
    {
        $issues = [];
        $pairing = $this->matcher->pair($context);

        foreach ($pairing["pairs"] as $pair) {
            $db = $pair["db"];
            $peer = $pair["server"];

            if ($db->publicKey && $peer->publicKey && ! hash_equals($db->publicKey, $peer->publicKey)) {
                $issues[] = new DetectedIssue(
                    type: IssueType::PublicKeyMismatch,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "Public Key دیتابیس با سرور متفاوت است",
                    summary: "Peer با IP " . ($peer->primaryIp() ?? "نامشخص") . " به کلید متفاوتی اشاره می‌کند؛ کلید خصوصی مشتری را حذف یا بازنویسی نکنید.",
                    dbState: $db->dbState(),
                    serverState: $peer->disabled ? "DISABLED" : "ACTIVE",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    serverPeerId: $peer->id,
                    interface: $peer->interface,
                    serverDisabled: $peer->disabled,
                    evidence: [
                        "db_public_key" => $db->publicKey,
                        "server_public_key" => $peer->publicKey,
                        "db_ip" => $db->ip,
                        "server_allowed_address" => $peer->allowedAddress,
                        "matched_by" => $pair["matched_by"],
                    ],
                );
            }

            if ($db->ip && ! in_array($db->ip, $peer->allowedIps, true)) {
                $issues[] = new DetectedIssue(
                    type: IssueType::IpMismatch,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "IP دیتابیس با Allowed Address سرور متفاوت است",
                    summary: "IP ثبت‌شده " . $db->ip . " است اما سرور " . ($peer->allowedAddress ?: "بدون آدرس") . " را برای این Peer دارد.",
                    dbState: $db->dbState(),
                    serverState: $peer->disabled ? "DISABLED" : "ACTIVE",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    serverPeerId: $peer->id,
                    interface: $peer->interface,
                    serverDisabled: $peer->disabled,
                    evidence: ["db_ip" => $db->ip, "server_allowed_address" => $peer->allowedAddress, "server_allowed_ips" => $peer->allowedIps, "matched_by" => $pair["matched_by"]],
                );
            } elseif ($db->ip && count($peer->allowedIps) > 1) {
                $issues[] = new DetectedIssue(
                    type: IssueType::AllowedIpsMismatch,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "Allowed IPs سرور بیش از یک آدرس دارد",
                    summary: "برای این Peer باید تنها " . $db->ip . "/32 مجاز باشد اما سرور " . implode(", ", $peer->allowedIps) . " را مجاز کرده است.",
                    dbState: $db->dbState(),
                    serverState: $peer->disabled ? "DISABLED" : "ACTIVE",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    serverPeerId: $peer->id,
                    interface: $peer->interface,
                    serverDisabled: $peer->disabled,
                    evidence: ["expected_allowed_ips" => [$db->ip . "/32"], "actual_allowed_ips" => $peer->allowedIps],
                );
            }
        }

        foreach ($context->dbPeers as $db) {
            if (! $db->publicKey) {
                $issues[] = new DetectedIssue(
                    type: IssueType::MissingPeerMetadata,
                    serverId: $context->server->id,
                    identity: $db->identity() . ":key",
                    title: "Public Key برای ساخت Peer ثبت نشده است",
                    summary: "رکورد WireGuard #{$db->wgId} کلید عمومی ندارد و اگر Peer حذف شود قابل بازسازی مطمئن نیست.",
                    dbState: $db->dbState(),
                    serverState: "UNKNOWN",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    ip: $db->ip,
                    evidence: ["wireguard_user_id" => $db->wgId],
                );
            } elseif (! preg_match(self::KEY_PATTERN, $db->publicKey)) {
                $issues[] = new DetectedIssue(
                    type: IssueType::InvalidPeerData,
                    serverId: $context->server->id,
                    identity: $db->identity() . ":invalid-key",
                    title: "فرمت Public Key ذخیره‌شده معتبر نیست",
                    summary: "کلید عمومی رکورد WireGuard #{$db->wgId} فرمت معتبر WireGuard ندارد.",
                    dbState: $db->dbState(),
                    serverState: "UNKNOWN",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    evidence: ["wireguard_user_id" => $db->wgId],
                );
            }

            if (! $db->ip) {
                $issues[] = new DetectedIssue(
                    type: IssueType::MissingPeerMetadata,
                    serverId: $context->server->id,
                    identity: $db->identity() . ":ip",
                    title: "IP برای ساخت Peer ثبت نشده است",
                    summary: "رکورد WireGuard #{$db->wgId} آدرس IP اختصاص‌یافته ندارد.",
                    dbState: $db->dbState(),
                    serverState: "UNKNOWN",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    evidence: ["wireguard_user_id" => $db->wgId],
                );
            } elseif (! filter_var($db->ip, FILTER_VALIDATE_IP)) {
                $issues[] = new DetectedIssue(
                    type: IssueType::InvalidPeerData,
                    serverId: $context->server->id,
                    identity: $db->identity() . ":invalid-ip",
                    title: "آدرس IP ذخیره‌شده معتبر نیست",
                    summary: "IP " . $db->ip . " برای رکورد WireGuard #{$db->wgId} معتبر نیست.",
                    dbState: $db->dbState(),
                    serverState: "UNKNOWN",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    evidence: ["wireguard_user_id" => $db->wgId],
                );
            }
        }

        return $issues;
    }
}

