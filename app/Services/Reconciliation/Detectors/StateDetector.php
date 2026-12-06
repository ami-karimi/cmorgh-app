<?php

namespace App\Services\Reconciliation\Detectors;

use App\Enums\Reconciliation\IssueType;
use App\Services\Reconciliation\PeerMatcher;
use App\Support\Reconciliation\DetectedIssue;
use App\Support\Reconciliation\DetectionContext;

class StateDetector implements Detector
{
    public function __construct(private readonly PeerMatcher $matcher) {}

    public function detect(DetectionContext $context): array
    {
        $issues = [];
        $pairing = $this->matcher->pair($context);
        $toleranceBytes = (int) config("reconciliation.usage.tolerance_bytes", 10 * 1024 * 1024);
        $tolerancePercent = (float) config("reconciliation.usage.tolerance_percent", 2);

        foreach ($pairing["pairs"] as $pair) {
            $db = $pair["db"];
            $peer = $pair["server"];
            $queue = $context->queueForIp($db->ip);

            if ($peer->isActive() && $db->isExpired()) {
                $issues[] = new DetectedIssue(
                    type: IssueType::ExpiredServicePeerActive,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "سرویس منقضی شده اما Peer هنوز فعال است",
                    summary: "تاریخ انقضای اکانت " . ($db->profileName ?: "#{$db->wgId}") . " گذشته است اما Peer روی سرور فعال است.",
                    dbState: "EXPIRED",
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
                    evidence: ["expire_date" => $db->expireDate?->toDateTimeString(), "peer" => $peer->safe],
                );
            }

            if ($peer->isActive() && $db->isQuotaExhausted()) {
                $issues[] = new DetectedIssue(
                    type: IssueType::QuotaExhaustedPeerActive,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "حجم سرویس تمام شده اما Peer هنوز فعال است",
                    summary: "مصرف " . $db->usage . " از سقف " . $db->maxUsage . " بایت گذشته اما Peer روی سرور فعال است.",
                    dbState: "QUOTA_EXHAUSTED",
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
                    evidence: ["usage" => $db->usage, "max_usage" => $db->maxUsage, "peer" => $peer->safe],
                );
            }

            if ($peer->disabled && $db->enabled && ($db->accountEnabled ?? false) && ! $db->isExpired() && $db->hasUsableQuota() && $db->maxUsage > 0) {
                $issues[] = new DetectedIssue(
                    type: IssueType::QuotaAvailablePeerDisabled,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "سرویس معتبر است اما Peer روی سرور غیرفعال شده",
                    summary: "اکانت هنوز حجم و اعتبار دارد اما Peer غیرفعال است؛ پیش از فعال‌سازی، پرداخت و انقضا باید دوباره بررسی شود.",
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
                    evidence: ["usage" => $db->usage, "max_usage" => $db->maxUsage, "expire_date" => $db->expireDate?->toDateTimeString(), "peer" => $peer->safe],
                );
            }

            if ($db->usage < 0 || $db->maxUsage < 0 || $db->uploadUsage < 0 || $db->downloadUsage < 0) {
                $issues[] = new DetectedIssue(
                    type: IssueType::InvalidUsageValue,
                    serverId: $context->server->id,
                    identity: $db->identity(),
                    title: "مقدار مصرف یا سقف حجم نامعتبر است",
                    summary: "مقادیر مصرف/سقف برای این سرویس منفی هستند و محاسبات حجم را نامعتبر می‌کنند.",
                    dbState: "INVALID_USAGE",
                    serverState: $peer->disabled ? "DISABLED" : "ACTIVE",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    ownerId: $db->ownerId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    serverPeerId: $peer->id,
                    interface: $peer->interface,
                    evidence: ["usage" => $db->usage, "upload" => $db->uploadUsage, "download" => $db->downloadUsage, "max_usage" => $db->maxUsage],
                );
            }

            if ($queue) {
                $serverUp = $db->rx + max(0, $queue->bytesUp - $db->lastRx);
                $serverDown = $db->tx + max(0, $queue->bytesDown - $db->lastTx);
                $serverTotal = $serverUp + $serverDown;
                $tolerance = max($toleranceBytes, (int) ceil($db->usage * $tolerancePercent / 100));

                if (abs($serverTotal - $db->usage) > $tolerance) {
                    $issues[] = new DetectedIssue(
                        type: IssueType::UsageMismatch,
                        serverId: $context->server->id,
                        identity: $db->identity(),
                        title: "آمار مصرف دیتابیس با شمارنده سرور هم‌خوان نیست",
                        summary: "مصرف دیتابیس " . $db->usage . " بایت و مصرف محاسبه‌شده سرور " . $serverTotal . " بایت است (اختلاف بیش از حد مجاز).",
                        dbState: "USAGE=" . $db->usage,
                        serverState: "USAGE=" . $serverTotal,
                        accountId: $db->accountId,
                        wireguardUserId: $db->wgId,
                        ownerId: $db->ownerId,
                        publicKey: $db->publicKey,
                        ip: $db->ip,
                        serverPeerId: $peer->id,
                        interface: $peer->interface,
                        serverRx: $peer->rx,
                        serverTx: $peer->tx,
                        serverDisabled: $peer->disabled,
                        evidence: [
                            "source" => "mikrotik_queue_simple_bytes",
                            "db_usage" => $db->usage,
                            "db_rx" => $db->rx,
                            "db_tx" => $db->tx,
                            "last_rx" => $db->lastRx,
                            "last_tx" => $db->lastTx,
                            "queue_bytes_up" => $queue->bytesUp,
                            "queue_bytes_down" => $queue->bytesDown,
                            "server_total" => $serverTotal,
                            "tolerance_bytes" => $tolerance,
                        ],
                    );
                }

                $expected = $this->normaliseLimit($db->expectedSpeed());
                $actual = $this->normaliseLimit((string) ($queue->maxLimit ?? ""));
                $expectedBps = $this->limitToBps($db->expectedSpeed());
                $actualBps = $this->limitToBps((string) ($queue->maxLimit ?? ""));
                $speedMismatch = $expectedBps !== null && $actualBps !== null
                    ? $expectedBps !== $actualBps
                    : ($expected !== "" && $actual !== "" && $expected !== $actual);

                if ($speedMismatch) {
                    $issues[] = new DetectedIssue(
                        type: IssueType::SpeedLimitMismatch,
                        serverId: $context->server->id,
                        identity: $db->identity(),
                        title: "محدودیت سرعت سرور با پلن فعلی هم‌خوان نیست",
                        summary: "محدودیت سرور " . $queue->maxLimit . " است اما مقدار مورد انتظار " . $db->expectedSpeed() . " است.",
                        dbState: "EXPECTED=" . $db->expectedSpeed(),
                        serverState: "ACTUAL=" . $queue->maxLimit,
                        accountId: $db->accountId,
                        wireguardUserId: $db->wgId,
                        ownerId: $db->ownerId,
                        publicKey: $db->publicKey,
                        ip: $db->ip,
                        serverPeerId: $peer->id,
                        interface: $peer->interface,
                        serverDisabled: $peer->disabled,
                        evidence: [
                            "queue_name" => $queue->name,
                            "queue_target" => $queue->target,
                            "expected" => $db->expectedSpeed(),
                            "actual" => $queue->maxLimit,
                            "expected_bps" => $expectedBps,
                            "actual_bps" => $actualBps,
                        ],
                    );
                }
            }
        }

        return $issues;
    }

    private function normaliseLimit(string $value): string
    {
        return strtoupper(preg_replace("/\s+/", "", $value) ?? "");
    }

    /** RouterOS may return "3M/3M" or plain bits/sec ("2000000/2000000"). */
    private function limitToBps(string $value): ?array
    {
        $value = strtoupper(trim($value));
        if ($value === "") {
            return null;
        }

        $parts = explode("/", $value);
        if (count($parts) === 1) {
            $parts = [$parts[0], $parts[0]];
        }
        if (count($parts) !== 2) {
            return null;
        }

        $parse = function (string $part): ?int {
            if (! preg_match("/^([0-9]+(?:\.[0-9]+)?)([KMG]?)$/", trim($part), $match)) {
                return null;
            }
            $multiplier = match ($match[2]) {
                "G" => 1_000_000_000,
                "M" => 1_000_000,
                "K" => 1_000,
                default => 1,
            };

            return (int) round((float) $match[1] * $multiplier);
        };

        $up = $parse($parts[0]);
        $down = $parse($parts[1]);

        return $up === null || $down === null ? null : [$up, $down];
    }
}

