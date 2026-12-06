<?php

namespace App\Services\Reconciliation\Cleanup;

use App\Enums\Reconciliation\ActionStatus;
use App\Enums\Reconciliation\CleanupReason;
use App\Enums\Reconciliation\CleanupStatus;
use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\IssueType;
use App\Enums\Reconciliation\LifecycleEventType;
use App\Enums\Reconciliation\RemediationAction;
use App\Enums\Reconciliation\RunStatus;
use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\CleanupCandidate;
use App\Models\Nas;
use App\Models\ReconciliationAction;
use App\Models\ServiceLifecycleEvent;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\ActivityLogger;
use App\Services\Reconciliation\InventoryProviderRegistry;
use App\Services\Reconciliation\PeerOperatorRegistry;
use App\Services\Reconciliation\ReconciliationLock;
use App\Services\Reconciliation\ReconciliationRunService;
use App\Services\Reconciliation\ServerAccessPolicy;
use App\Support\Reconciliation\ServerPeer;
use Illuminate\Support\Facades\Log;
use Throwable;

class CleanupProcessor
{
    public function __construct(
        private readonly CleanupEligibilityEvaluator $evaluator,
        private readonly InventoryProviderRegistry $providers,
        private readonly PeerOperatorRegistry $operators,
        private readonly ReconciliationLock $lock,
        private readonly ReconciliationRunService $runs,
        private readonly ServerAccessPolicy $access,
    ) {}

    /** @return array<string, mixed> */
    public function processBatch(int $runId, array $candidateIds, int $actorId, bool $dryRun = false, ?string $requestKey = null): array
    {
        $actor = User::findOrFail($actorId);
        $results = [];
        $finished = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($candidateIds as $candidateId) {
            try {
                $results[] = $this->processOne((int) $candidateId, $actor, $dryRun, $requestKey);
            } catch (Throwable $e) {
                Log::error("Cleanup candidate {$candidateId} failed: " . $e->getMessage());
                $candidate = CleanupCandidate::find($candidateId);
                if ($candidate && ! $dryRun) {
                    $candidate->forceFill(["status" => CleanupStatus::Failed, "error_message" => $e->getMessage()])->save();
                }
                $results[] = ["id" => $candidateId, "ok" => false, "status" => "failed", "message" => $e->getMessage()];
                $failed++;
            }

            $result = $results[count($results) - 1];
            if (($result["status"] ?? "") === "completed") {
                $finished++;
            } elseif (($result["status"] ?? "") === "skipped") {
                $skipped++;
            }

            $this->runs->advanceItems($runId, 1);
        }

        $status = match (true) {
            $failed > 0 && $finished === 0 => RunStatus::Failed,
            $failed > 0 => RunStatus::Partial,
            default => RunStatus::Completed,
        };

        $summary = [
            "total" => count($candidateIds),
            "completed" => $finished,
            "failed" => $failed,
            "skipped" => $skipped,
            "dry_run" => $dryRun,
        ];

        $this->runs->finishSingleRun($runId, $status, $summary);

        return ["results" => $results, "summary" => $summary, "status" => $status->value];
    }

    /** @return array<string, mixed> */
    public function processOne(int $candidateId, User $actor, bool $dryRun = false, ?string $requestKey = null): array
    {
        return $this->lock->attempt($this->lock->candidateKey($candidateId), 120, function () use ($candidateId, $actor, $dryRun, $requestKey) {
            $candidate = CleanupCandidate::find($candidateId);
            if (! $candidate) {
                return ["id" => $candidateId, "ok" => false, "status" => "skipped", "message" => "کاندید یافت نشد."];
            }

            if (in_array($candidate->status, [CleanupStatus::Completed, CleanupStatus::Ignored, CleanupStatus::Processing], true)) {
                return ["id" => $candidateId, "ok" => false, "status" => "skipped", "message" => "این کاندید در وضعیت «" . $candidate->status->label() . "» است."];
            }

            if (! $dryRun && $candidate->status !== CleanupStatus::Approved) {
                return ["id" => $candidateId, "ok" => false, "status" => "skipped", "message" => "برای پاکسازی، ابتدا باید کاندید تأیید شود."];
            }

            $account = Accounts::find($candidate->account_id);
            if (! $account) {
                $candidate->forceFill(["status" => CleanupStatus::Failed, "error_message" => "اکانت مربوط به کاندید یافت نشد."])->save();

                return ["id" => $candidateId, "ok" => false, "status" => "failed", "message" => "اکانت یافت نشد."];
            }

            if ($candidate->server_id) {
                $this->access->authorize($actor, (int) $candidate->server_id);
            }

            $eligibility = $this->evaluator->evaluate($account);
            if (! $eligibility || ! $eligibility->eligible || $eligibility->reason !== $candidate->reason) {
                if ($dryRun) {
                    return ["id" => $candidateId, "ok" => false, "status" => "skipped", "message" => "در بازبینی مجدد، این سرویس دیگر واجد شرایط پاکسازی نیست."];
                }

                $this->clearCandidate($candidate, "NO_LONGER_ELIGIBLE", "در بازبینی قبل از پاکسازی، دیگر واجد شرایط نبود.");

                return ["id" => $candidateId, "ok" => false, "status" => "skipped", "message" => "در بازبینی مجدد، این سرویس دیگر واجد شرایط پاکسازی نیست و از صف خارج شد."];
            }

            if (! $dryRun) {
                $candidate->forceFill(["status" => CleanupStatus::Processing])->save();
            }

            $peerActions = [];
            $failed = null;

            $wireguardRows = WireGuardUsers::where("user_id", $account->id)->get();

            // Archiving while the live peer is still active on another server would leave the
            // service usable. Force the operator to disable/sync it from the reconciliation page first.
            $wrongServerIssue = $wireguardRows->isNotEmpty() && \App\Models\ReconciliationIssue::query()
                ->whereIn("wireguard_user_id", $wireguardRows->pluck("id")->all())
                ->where("issue_type", IssueType::PeerOnWrongServer->value)
                ->whereIn("status", [IssueStatus::Open->value, IssueStatus::Acknowledged->value])
                ->where(function ($query) {
                    $query->where("server_disabled", false)->orWhereNull("server_disabled");
                })
                ->exists();

            if ($wrongServerIssue) {
                if (! $dryRun) {
                    $candidate->forceFill([
                        "status" => CleanupStatus::Failed,
                        "error_message" => "Peer روی سرور دیگری فعال است؛ ابتدا در مرکز مغایرت‌ها آن را غیرفعال یا رکورد دیتابیس را همگام کنید.",
                    ])->save();
                }

                return [
                    "id" => $candidateId,
                    "ok" => false,
                    "status" => "failed",
                    "message" => "Peer روی سرور دیگری فعال است؛ ابتدا مغایرت PEER_ON_WRONG_SERVER را از مرکز مغایرت‌ها اصلاح کنید.",
                ];
            }

            foreach ($wireguardRows as $wg) {
                $server = Nas::find($wg->server_id);
                if (! $server) {
                    $failed = "سرور مربوط به رکورد WireGuard #{$wg->id} یافت نشد.";
                    break;
                }

                $expectedKey = $candidate->peer_public_key ?: $wg->public_key;
                $expectedIp = $candidate->peer_ip ?: $wg->user_ip;
                if (! $expectedKey && ! $expectedIp) {
                    $failed = "برای حذف امن Peer، Public Key یا IP در دیتابیس لازم است؛ پاکسازی متوقف شد.";
                    break;
                }

                try {
                    $this->access->authorize($actor, (int) $server->id);
                } catch (Throwable $e) {
                    $failed = $e->getMessage();
                    break;
                }

                $outcome = $this->lock->attempt(
                    $this->lock->serverMutationKey((int) $server->id),
                    90,
                    function () use ($candidate, $server, $wg, $dryRun) {
                        $provider = $this->providers->forServer($server);
                        if (! $provider) {
                            return ["failed" => "Provider سرور {$server->name} در دسترس نیست.", "actions" => []];
                        }

                        $probe = $provider->probe($server);
                        if (! $probe->ok) {
                            return ["failed" => "سرور {$server->name} در دسترس نیست؛ هیچ تغییری در دیتابیس اعمال نشد.", "actions" => []];
                        }

                        $peer = $this->locatePeer($probe->peers, $candidate->peer_public_key ?: $wg->public_key, $candidate->peer_ip ?: $wg->user_ip);

                        if (! $peer) {
                            return ["failed" => null, "actions" => [[
                                "server_id" => $server->id,
                                "server_name" => $server->name,
                                "peer_id" => null,
                                "action" => "ALREADY_ABSENT",
                            ]]];
                        }

                        $expectedKey = $candidate->peer_public_key ?: $wg->public_key;
                        if ($expectedKey && $peer->publicKey && ! hash_equals($expectedKey, $peer->publicKey)) {
                            return ["failed" => "Public Key روی سرور با رکورد دیتابیس هم‌خوان نیست؛ برای جلوگیری از حذف اشتباه متوقف شد.", "actions" => []];
                        }

                        $deleteAllowed = (bool) config("reconciliation.action.allow_server_peer_delete", true);
                        $action = (string) config("reconciliation.cleanup.peer_action", "delete") === "disable" || ! $deleteAllowed
                            ? RemediationAction::DisableServerPeer
                            : RemediationAction::DeleteServerPeer;

                        $actionData = [
                            "server_id" => $server->id,
                            "server_name" => $server->name,
                            "peer_id" => $peer->id,
                            "peer_ip" => $peer->primaryIp(),
                            "peer_public_key" => $peer->publicKey,
                            "action" => $action->value,
                        ];

                        if (! $dryRun) {
                            $operator = $this->operators->forProtocol("wireguard");
                            $result = $action === RemediationAction::DeleteServerPeer
                                ? $operator->deletePeer($server, $peer)
                                : $operator->setPeerEnabled($server, $peer, false);

                            if (! $result->ok) {
                                return ["failed" => "عملیات روی سرور {$server->name} ناموفق بود: " . $result->message, "actions" => []];
                            }
                        }

                        return ["failed" => null, "actions" => [$actionData]];
                    },
                    "عملیات دیگری روی این سرور در حال اجراست."
                );

                $peerActions = array_merge($peerActions, $outcome["actions"]);
                if ($outcome["failed"]) {
                    $failed = $outcome["failed"];
                    break;
                }
            }

            if ($failed) {
                if (! $dryRun) {
                    $candidate->forceFill(["status" => CleanupStatus::Failed, "error_message" => $failed])->save();
                }

                return ["id" => $candidateId, "ok" => false, "status" => "failed", "message" => $failed];
            }

            if ($dryRun) {
                $this->logAction($candidate, $actor, $peerActions, true, $requestKey);

                return [
                    "id" => $candidateId,
                    "ok" => true,
                    "status" => "dry_run",
                    "message" => "Dry Run: " . count($peerActions) . " اقدام روی سرور برنامه‌ریزی شد؛ هیچ تغییری اعمال نشد.",
                    "planned" => $peerActions,
                ];
            }

            $before = [
                "candidate_id" => $candidate->id,
                "account_id" => $account->id,
                "status" => $candidate->status?->value,
                "reason" => $candidate->reason?->value,
                "peer_status" => $candidate->peer_status,
                "expire_date" => $account->expire_date,
                "usage" => $account->usage,
                "max_usage" => $account->max_usage,
            ];

            $account->forceFill([
                "archived_at" => now(),
                "archived_by" => $actor->id,
                "archive_reason" => $candidate->reason->value,
                "is_enabled" => 0,
                "disabled_at" => now(),
            ])->save();

            WireGuardUsers::where("user_id", $account->id)->update(["is_enabled" => 0]);

            $after = $before + [
                "archived_at" => $account->archived_at?->toDateTimeString(),
                "account_enabled" => false,
                "peer_actions" => $peerActions,
            ];

            $candidate->forceFill([
                "status" => CleanupStatus::Completed,
                "processed_at" => now(),
                "processed_by" => $actor->id,
                "cleanup_result" => ["peer_actions" => $peerActions, "archived" => true, "user_deleted" => false],
                "error_message" => null,
            ])->save();

            try {
                ServiceLifecycleEvent::record(
                    (int) $account->id,
                    LifecycleEventType::CleanedUp,
                    "cleanup",
                    ["reason" => $candidate->reason->value, "peer_actions" => $peerActions],
                    $candidate->user_id,
                    $candidate->wireguard_user_id,
                    $candidate->server_id,
                );
            } catch (Throwable) {
                // History is best effort.
            }

            $this->logAction($candidate, $actor, $peerActions, false, $requestKey, $before, $after);

            return [
                "id" => $candidateId,
                "ok" => true,
                "status" => "completed",
                "message" => "سرویس پاکسازی و آرشیو شد؛ رکورد دیتابیس حذف فیزیکی نشد.",
                "peer_actions" => $peerActions,
            ];
        });
    }

    /** @param array<int, int> $ids @return array<string, mixed> */
    public function approve(array $ids, User $actor, bool $forceReview = false): array
    {
        $results = [];

        foreach ($ids as $id) {
            $candidate = CleanupCandidate::find($id);
            if (! $candidate) {
                $results[] = ["id" => $id, "ok" => false, "message" => "کاندید یافت نشد."];
                continue;
            }

            if (! in_array($candidate->status, [CleanupStatus::Pending, CleanupStatus::RequiresReview, CleanupStatus::Failed], true)) {
                $results[] = ["id" => $id, "ok" => false, "message" => "این کاندید در وضعیت «" . $candidate->status->label() . "» قابل تأیید نیست."];
                continue;
            }

            if ($candidate->requires_review && ! $forceReview) {
                $results[] = ["id" => $id, "ok" => false, "message" => "این مورد نیازمند بررسی مدیریتی است؛ برای تأیید باید گزینه بررسی را تأیید کنید."];
                continue;
            }

            $this->authorizeCandidate($candidate, $actor);

            $account = Accounts::find($candidate->account_id);
            $eligibility = $account ? $this->evaluator->evaluate($account) : null;
            if (! $eligibility || ! $eligibility->eligible || $eligibility->reason !== $candidate->reason) {
                $this->clearCandidate($candidate, "NO_LONGER_ELIGIBLE", "در بازبینی هنگام تأیید، دیگر واجد شرایط نبود.");
                $results[] = ["id" => $id, "ok" => false, "message" => "این مورد دیگر واجد شرایط نیست و از صف خارج شد."];
                continue;
            }

            $candidate->forceFill([
                "status" => CleanupStatus::Approved,
                "approved_by" => $actor->id,
                "approved_at" => now(),
                "last_checked_at" => now(),
                "days_past" => $eligibility->daysPast,
                "evidence" => $eligibility->evidence,
            ])->save();

            $this->audit($candidate, $actor, "cleanup.approve");
            $results[] = ["id" => $id, "ok" => true, "message" => "تأیید شد."];
        }

        return ["results" => $results];
    }

    public function ignore(int $id, User $actor, string $reason = "ignored_by_operator"): array
    {
        $candidate = CleanupCandidate::findOrFail($id);
        $this->authorizeCandidate($candidate, $actor);
        if ($candidate->status === CleanupStatus::Completed) {
            return ["ok" => false, "message" => "این کاندید قبلاً تکمیل شده است."];
        }

        $candidate->forceFill([
            "status" => CleanupStatus::Ignored,
            "ignored_at" => now(),
            "ignored_by" => $actor->id,
            "ignore_reason" => $reason,
        ])->save();

        $this->audit($candidate, $actor, "cleanup.ignore");

        return ["ok" => true, "message" => "کاندید نادیده گرفته شد."];
    }

    public function restore(int $id, User $actor): array
    {
        $candidate = CleanupCandidate::findOrFail($id);
        $this->authorizeCandidate($candidate, $actor);
        if (in_array($candidate->status, [CleanupStatus::Completed, CleanupStatus::Processing], true)) {
            return ["ok" => false, "message" => "این کاندید قابل بازگردانی نیست."];
        }

        $account = Accounts::find($candidate->account_id);
        $eligibility = $account ? $this->evaluator->evaluate($account) : null;
        if (! $eligibility || ! $eligibility->eligible || $eligibility->reason !== $candidate->reason) {
            return ["ok" => false, "message" => "این سرویس دیگر واجد شرایط پاکسازی نیست."];
        }

        $candidate->forceFill([
            "status" => $eligibility->requiresReviewFlag() ? CleanupStatus::RequiresReview : CleanupStatus::Pending,
            "ignored_at" => null,
            "ignored_by" => null,
            "ignore_reason" => null,
            "last_checked_at" => now(),
            "days_past" => $eligibility->daysPast,
            "evidence" => $eligibility->evidence,
        ])->save();

        $this->audit($candidate, $actor, "cleanup.restore");

        return ["ok" => true, "message" => "کاندید به لیست بررسی بازگردانده شد."];
    }

    private function authorizeCandidate(CleanupCandidate $candidate, User $actor): void
    {
        if ($candidate->server_id) {
            $this->access->authorize($actor, (int) $candidate->server_id);
        } elseif ($this->access->isRestricted($actor)) {
            abort(403, "مدیر محدود به سرورهای مشخص، اجازه مدیریت سرویس بدون سرور را ندارد.");
        }
    }

    private function clearCandidate(CleanupCandidate $candidate, string $reason, string $note): void
    {
        $candidate->forceFill([
            "status" => CleanupStatus::Ignored,
            "ignored_at" => now(),
            "ignore_reason" => $reason,
            "admin_note" => $candidate->admin_note ?: $note,
            "last_checked_at" => now(),
        ])->save();
    }

    /** @param array<int, ServerPeer> $peers */
    private function locatePeer(array $peers, ?string $key, ?string $ip): ?ServerPeer
    {
        if ($key) {
            foreach ($peers as $peer) {
                if ($peer->publicKey && hash_equals($key, $peer->publicKey)) {
                    return $peer;
                }
            }
        }

        if ($ip) {
            foreach ($peers as $peer) {
                if (in_array($ip, $peer->allowedIps, true)) {
                    return $peer;
                }
            }
        }

        return null;
    }

    private function logAction(CleanupCandidate $candidate, User $actor, array $peerActions, bool $dryRun, ?string $requestKey, array $before = [], array $after = []): void
    {
        $action = collect($peerActions)->pluck("action")->contains("DELETE_SERVER_PEER")
            ? RemediationAction::DeleteServerPeer
            : (collect($peerActions)->pluck("action")->contains("DISABLE_SERVER_PEER")
                ? RemediationAction::DisableServerPeer
                : RemediationAction::DisableDatabaseService);

        ReconciliationAction::create([
            "cleanup_candidate_id" => $candidate->id,
            "actor_id" => $actor->id,
            "action" => $action,
            "target_type" => "cleanup_candidate",
            "target_id" => $candidate->id,
            "status" => $dryRun ? ActionStatus::DryRun : ActionStatus::Success,
            "dry_run" => $dryRun,
            "request_key" => $requestKey,
            "before_state" => $before,
            "after_state" => $after + ["peer_actions" => $peerActions],
            "response_summary" => ["peer_actions" => $peerActions],
            "ip" => $this->requestIp(),
        ]);

        $this->audit($candidate, $actor, $dryRun ? "cleanup.dry_run" : "cleanup.process");
    }

    private function audit(CleanupCandidate $candidate, User $actor, string $action): void
    {
        try {
            AuditLog::create([
                "user_id" => $actor->id,
                "action" => $action,
                "entity" => "cleanup_candidate",
                "entity_id" => $candidate->id,
                "old_value" => ["reason" => $candidate->reason?->value, "account_id" => $candidate->account_id],
                "new_value" => ["status" => $candidate->status?->value, "archived" => (bool) $candidate->account?->archived_at],
                "ip" => $this->requestIp(),
            ]);
        } catch (Throwable $e) {
            Log::warning("Cleanup audit failed: " . $e->getMessage());
        }

        try {
            ActivityLogger::log((int) $candidate->account_id, "پاکسازی سرویس (کاندید #{$candidate->id}، دلیل " . $candidate->reason->value . ")", 1, 1);
        } catch (Throwable) {
            // Best effort.
        }
    }

    private function requestIp(): ?string
    {
        try {
            return request()->ip();
        } catch (Throwable) {
            return null;
        }
    }

    public function revalidate(int $id, User $actor): array
    {
        $candidate = CleanupCandidate::findOrFail($id);
        $this->authorizeCandidate($candidate, $actor);
        $account = Accounts::find($candidate->account_id);

        if (! $account) {
            $this->clearCandidate($candidate, "ACCOUNT_MISSING", "اکانت مربوطه یافت نشد.");

            return ["ok" => false, "message" => "اکانت یافت نشد و کاندید از صف خارج شد."];
        }

        $eligibility = $this->evaluator->evaluate($account);
        if (! $eligibility || ! $eligibility->eligible || $eligibility->reason !== $candidate->reason) {
            $this->clearCandidate($candidate, "NO_LONGER_ELIGIBLE", "در بازبینی مجدد دیگر واجد شرایط نبود.");

            return ["ok" => false, "message" => "این سرویس دیگر واجد شرایط پاکسازی نیست و از صف خارج شد."];
        }

        $candidate->forceFill([
            "days_past" => $eligibility->daysPast,
            "anchor_at" => $eligibility->anchorAt,
            "evidence" => $eligibility->evidence,
            "peer_status" => $eligibility->peerStatus,
            "last_checked_at" => now(),
            "status" => in_array($candidate->status, [CleanupStatus::Completed, CleanupStatus::Processing], true)
                ? $candidate->status
                : ($eligibility->requiresReviewFlag() ? CleanupStatus::RequiresReview : CleanupStatus::Pending),
        ])->save();

        $this->audit($candidate, $actor, "cleanup.revalidate");

        return ["ok" => true, "message" => "شرایط کاندید مجدداً بررسی شد و همچنان واجد شرایط است."];
    }

    public function addNote(int $id, string $note, User $actor): array
    {
        $candidate = CleanupCandidate::findOrFail($id);
        $note = trim($note);
        if ($note === "") {
            return ["ok" => false, "message" => "متن یادداشت خالی است."];
        }

        $candidate->forceFill(["admin_note" => mb_substr($note, 0, 2000)])->save();

        ReconciliationAction::create([
            "cleanup_candidate_id" => $candidate->id,
            "actor_id" => $actor->id,
            "action" => RemediationAction::AddNote,
            "target_type" => "cleanup_candidate",
            "target_id" => $candidate->id,
            "status" => ActionStatus::Success,
            "after_state" => ["admin_note" => $candidate->admin_note],
            "ip" => $this->requestIp(),
        ]);

        $this->audit($candidate, $actor, "cleanup.note");

        return ["ok" => true, "message" => "یادداشت مدیریتی ثبت شد."];
    }
}