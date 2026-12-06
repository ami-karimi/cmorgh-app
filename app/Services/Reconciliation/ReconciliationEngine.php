<?php

namespace App\Services\Reconciliation;

use App\Enums\Reconciliation\IssueStatus;
use App\Models\Nas;
use App\Models\ReconciliationIssue;
use App\Models\ReconciliationRun;
use App\Models\ReconciliationServerScan;
use App\Models\WireGuardUsers;
use App\Support\Reconciliation\DatabasePeer;
use App\Support\Reconciliation\DetectionContext;
use App\Support\Reconciliation\ServerProbeResult;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconciliationEngine
{
    public function __construct(
        private readonly InventoryProviderRegistry $providers,
        private readonly DetectorRegistry $detectors,
        private readonly ReconciliationLock $lock,
        private readonly ReconciliationRunService $runs,
    ) {}

    /**
     * Reconcile one server inside an existing run. Expected server failures are
     * recorded; issues from earlier successful scans are never resolved by them.
     *
     * @return array<string, int|bool|string>
     */
    public function reconcileServer(int $runId, int $serverId): array
    {
        $run = ReconciliationRun::find($runId);
        if (! $run) {
            return ["ok" => false, "error" => "run_not_found"];
        }

        $this->runs->markRunning($run);
        $server = Nas::find($serverId);
        $scanStarted = microtime(true);

        if (! $server) {
            return $this->recordFailure($runId, $serverId, "سرور با شناسه {$serverId} یافت نشد.", $scanStarted);
        }

        try {
            $stats = $this->lock->attempt(
                $this->lock->serverScanKey($serverId),
                300,
                fn () => $this->doReconcile($runId, $server),
                "بررسی این سرور هم‌اکنون توسط عملیات دیگری در حال اجراست."
            );
        } catch (Throwable $e) {
            Log::warning("Reconciliation server {$serverId} failed: " . $e->getMessage());

            return $this->recordFailure($runId, $serverId, $e->getMessage(), $scanStarted);
        }

        $this->runs->completeServer($runId, true, [
            "db_peers" => $stats["db_peers"],
            "server_peers" => $stats["server_peers"],
            "issues_found" => $stats["issues_found"],
            "new_issues" => $stats["new_issues"],
            "resolved_issues" => $stats["resolved_issues"],
        ]);

        return $stats;
    }

    /** @return array<string, int> */
    private function doReconcile(int $runId, Nas $server): array
    {
        $detectedAt = now();
        $provider = $this->providers->forServer($server);

        if (! $provider) {
            throw new \RuntimeException("هیچ Provider فعالی برای پروتکل این سرور ثبت نشده است.");
        }

        if (! $server->is_enabled) {
            throw new \RuntimeException("سرور در پنل غیرفعال است و بررسی زنده انجام نشد.");
        }

        $probe = $this->probeWithRetry($server);

        if (! $probe->ok) {
            ReconciliationServerScan::updateOrCreate(
                ["run_id" => $runId, "server_id" => $server->id],
                [
                    "protocol" => $provider->protocol(),
                    "status" => "failed",
                    "error_message" => $probe->error,
                    "duration_ms" => $probe->durationMs,
                    "scanned_at" => now(),
                    "details" => ["error" => $probe->error],
                ]
            );

            throw new \RuntimeException($probe->error ?: "بررسی سرور ناموفق بود.");
        }

        $dbModels = WireGuardUsers::with(["account.users", "account.group"])
            ->where("server_id", $server->id)
            ->get();

        $dbPeers = $dbModels->map(fn (WireGuardUsers $wg) => DatabasePeer::fromModel($wg))->all();

        [$globalByKey, $globalByIp] = $this->globalIndexes($dbPeers, $probe);

        $context = new DetectionContext($server, $probe, $dbPeers, $globalByKey, $globalByIp);

        $detected = [];
        foreach ($this->detectors->all() as $detector) {
            foreach ($detector->detect($context) as $issue) {
                $detected[$issue->fingerprint()] = $issue;
            }
        }

        $newIssues = 0;
        $reopened = 0;

        $existing = ReconciliationIssue::whereIn("fingerprint", array_keys($detected))
            ->get()
            ->keyBy("fingerprint");

        foreach ($detected as $fingerprint => $issue) {
            $current = $existing->get($fingerprint);
            $status = IssueStatus::Open;

            if ($current) {
                $status = $current->status;
                if ($status === IssueStatus::Resolved) {
                    $status = IssueStatus::Open;
                    $reopened++;
                }
            } else {
                $newIssues++;
            }

            $payload = [
                "protocol" => "wireguard",
                "server_id" => $issue->serverId,
                "account_id" => $issue->accountId,
                "wireguard_user_id" => $issue->wireguardUserId,
                "owner_id" => $issue->ownerId,
                "issue_type" => $issue->type,
                "severity" => $issue->severity(),
                "status" => $status,
                "fingerprint" => $fingerprint,
                "title" => $issue->title,
                "summary" => $issue->summary,
                "db_state" => $issue->dbState,
                "server_state" => $issue->serverState,
                "peer_public_key" => $issue->publicKey,
                "peer_ip" => $issue->ip,
                "server_peer_id" => $issue->serverPeerId,
                "interface" => $issue->interface,
                "last_handshake_at" => $issue->lastHandshakeAt ? Carbon::parse($issue->lastHandshakeAt) : null,
                "last_handshake_seconds" => $issue->lastHandshakeSeconds,
                "server_rx" => $issue->serverRx,
                "server_tx" => $issue->serverTx,
                "server_disabled" => $issue->serverDisabled,
                "evidence" => $issue->evidence,
                "recommended_action" => $issue->recommendation(),
                "last_run_id" => $runId,
                "last_detected_at" => $detectedAt,
                "detection_count" => $current ? (int) $current->detection_count + 1 : 1,
            ];

            if ($current) {
                if ($status === IssueStatus::Resolved) {
                    $payload["resolved_at"] = null;
                    $payload["resolved_by"] = null;
                    $payload["resolution"] = null;
                }
                $current->fill($payload);
                $current->save();
            } else {
                $payload["first_run_id"] = $runId;
                $payload["first_detected_at"] = $detectedAt;
                ReconciliationIssue::create($payload);
            }
        }

        $resolved = $this->resolveStaleIssues((int) $server->id, $runId, array_keys($detected));

        ReconciliationServerScan::updateOrCreate(
            ["run_id" => $runId, "server_id" => $server->id],
            [
                "protocol" => $provider->protocol(),
                "status" => "ok",
                "peers_count" => count($probe->peers),
                "db_peers_count" => count($dbPeers),
                "issues_found" => count($detected),
                "new_issues" => $newIssues + $reopened,
                "resolved_issues" => $resolved,
                "duration_ms" => $probe->durationMs,
                "error_message" => $probe->error,
                "scanned_at" => now(),
                "details" => ["queue_error" => $probe->error, "detections" => count($detected)],
            ]
        );

        return [
            "ok" => true,
            "db_peers" => count($dbPeers),
            "server_peers" => count($probe->peers),
            "issues_found" => count($detected),
            "new_issues" => $newIssues + $reopened,
            "resolved_issues" => $resolved,
        ];
    }

    private function probeWithRetry(Nas $server): ServerProbeResult
    {
        $provider = $this->providers->forServer($server);
        $attempts = 1 + max(0, (int) config("reconciliation.probe.retries", 1));
        $delay = max(0, (int) config("reconciliation.probe.retry_delay_ms", 600));
        $last = ServerProbeResult::failed((int) $server->id, (string) $server->name, "wireguard", "probe not executed");

        for ($i = 0; $i < $attempts; $i++) {
            if (! $provider) {
                break;
            }
            $last = $provider->probe($server);
            if ($last->ok) {
                return $last;
            }
            if ($i < $attempts - 1 && $delay > 0) {
                usleep($delay * 1000);
            }
        }

        return $last;
    }

    /**
     * @param array<int, DatabasePeer> $dbPeers
     * @return array{0: array<string, array<int, DatabasePeer>>, 1: array<string, array<int, DatabasePeer>>}
     */
    private function globalIndexes(array $dbPeers, ServerProbeResult $probe): array
    {
        $keys = collect($dbPeers)->pluck("publicKey")->filter()->unique();
        $ips = collect($dbPeers)->pluck("ip")->filter()->unique();

        foreach ($probe->peers as $peer) {
            if ($peer->publicKey) {
                $keys->push($peer->publicKey);
            }
            foreach ($peer->allowedIps as $ip) {
                $ips->push($ip);
            }
        }

        $keys = $keys->unique()->values();
        $ips = $ips->unique()->values();

        if ($keys->isEmpty() && $ips->isEmpty()) {
            return [[], []];
        }

        $global = WireGuardUsers::with(["account.users", "account.group"])
            ->where(function ($query) use ($keys, $ips) {
                if ($keys->isNotEmpty()) {
                    $query->whereIn("public_key", $keys->all());
                }
                if ($ips->isNotEmpty()) {
                    $query->orWhereIn("user_ip", $ips->all());
                }
            })
            ->get();

        $globalByKey = [];
        $globalByIp = [];

        foreach ($global as $wg) {
            $peer = DatabasePeer::fromModel($wg);
            if ($peer->publicKey) {
                $globalByKey[$peer->publicKey][] = $peer;
            }
            if ($peer->ip) {
                $globalByIp[$peer->ip][] = $peer;
            }
        }

        return [$globalByKey, $globalByIp];
    }

    /** @param array<int, string> $fingerprints */
    private function resolveStaleIssues(int $serverId, int $runId, array $fingerprints): int
    {
        $query = ReconciliationIssue::query()
            ->where("server_id", $serverId)
            ->where("protocol", "wireguard")
            ->whereIn("status", [IssueStatus::Open->value, IssueStatus::Acknowledged->value]);

        if ($fingerprints !== []) {
            $query->whereNotIn("fingerprint", $fingerprints);
        }

        $issues = $query->get();

        foreach ($issues as $issue) {
            $issue->forceFill([
                "status" => IssueStatus::Resolved,
                "resolved_at" => now(),
                "resolved_by" => null,
                "resolution" => "auto_reconciled",
                "last_run_id" => $runId,
            ])->save();
        }

        return $issues->count();
    }

    /** @return array<string, int|bool|string> */
    private function recordFailure(int $runId, int $serverId, string $error, float $startedAt): array
    {
        try {
            ReconciliationServerScan::updateOrCreate(
                ["run_id" => $runId, "server_id" => $serverId],
                [
                    "protocol" => "wireguard",
                    "status" => "failed",
                    "error_message" => $error,
                    "duration_ms" => (int) round((microtime(true) - $startedAt) * 1000),
                    "scanned_at" => now(),
                    "details" => ["error" => $error],
                ]
            );
        } catch (Throwable $e) {
            Log::warning("Could not record reconciliation scan failure: " . $e->getMessage());
        }

        $this->runs->completeServer($runId, false, [], $error);

        return ["ok" => false, "error" => $error];
    }
}

