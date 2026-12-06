<?php

namespace App\Services\Reconciliation;

use App\Enums\Reconciliation\ActionStatus;
use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\RemediationAction;
use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\Nas;
use App\Models\ReconciliationAction;
use App\Models\ReconciliationIssue;
use App\Models\StoreOrder;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\ActivityLogger;
use App\Services\Reconciliation\Contracts\PeerOperator;
use App\Support\Reconciliation\DatabasePeer;
use App\Support\Reconciliation\OperationResult;
use App\Support\Reconciliation\ServerPeer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ReconciliationActionService
{
    public function __construct(
        private readonly InventoryProviderRegistry $providers,
        private readonly PeerOperatorRegistry $operators,
        private readonly ReconciliationLock $lock,
        private readonly ReconciliationVerifier $verifier,
        private readonly ServerAccessPolicy $access,
    ) {}

    /**
     * Execute one remediation action. Destructive actions re-read the server,
     * verify identity and refuse to run when the observed state has changed.
     *
     * @return array<string, mixed>
     */
    public function perform(
        ReconciliationIssue $issue,
        RemediationAction $action,
        User $actor,
        bool $dryRun = false,
        ?string $requestKey = null,
    ): array {
        $issue->refresh();
        $this->access->authorize($actor, (int) $issue->server_id);

        if ($action === RemediationAction::ChangeServer) {
            return [
                "ok" => false,
                "status" => ActionStatus::Skipped->value,
                "message" => "برای تغییر سرور، سرور مقصد را انتخاب کنید.",
            ];
        }

        if (! $issue->canRun($action) && $action !== RemediationAction::RestoreIssue) {
            return [
                "ok" => false,
                "status" => ActionStatus::Skipped->value,
                "message" => "این عملیات برای نوع مغایرت «" . $issue->issue_type->label() . "» مجاز نیست.",
            ];
        }

        if ($issue->status === IssueStatus::Resolved && $action !== RemediationAction::RestoreIssue) {
            return [
                "ok" => false,
                "status" => ActionStatus::Skipped->value,
                "message" => "این مغایرت قبلاً رفع شده است.",
            ];
        }

        if ($requestKey) {
            $duplicate = ReconciliationAction::query()
                ->where("issue_id", $issue->id)
                ->where("action", $action->value)
                ->where("request_key", $requestKey)
                ->whereIn("status", [ActionStatus::Success->value, ActionStatus::DryRun->value])
                ->first();

            if ($duplicate) {
                return [
                    "ok" => true,
                    "status" => ActionStatus::Skipped->value,
                    "message" => "این درخواست قبلاً اجرا شده است و عملیات تکراری انجام نشد.",
                    "action_id" => $duplicate->id,
                ];
            }
        }

        $before = $this->issueSnapshot($issue);
        $row = ReconciliationAction::create([
            "issue_id" => $issue->id,
            "actor_id" => $actor->id,
            "action" => $action,
            "target_type" => "reconciliation_issue",
            "target_id" => $issue->id,
            "status" => ActionStatus::Pending,
            "dry_run" => $dryRun,
            "request_key" => $requestKey,
            "before_state" => $before,
            "ip" => $this->requestIp(),
        ]);

        try {
            return $this->lock->attempt($this->lock->issueKey($issue->id), 30, function () use ($issue, $action, $actor, $dryRun, $row) {
                if ($this->isLocalAction($action)) {
                    return $this->performLocal($issue, $action, $actor, $dryRun, $row);
                }

                return $this->lock->attempt(
                    $this->lock->serverMutationKey((int) $issue->server_id),
                    (int) config("reconciliation.action.lock_seconds", 90),
                    fn () => $this->performServerAction($issue, $action, $actor, $dryRun, $row),
                    "عملیات دیگری روی این سرور در حال اجراست. لطفاً دوباره تلاش کنید."
                );
            });
        } catch (ReconciliationLockException $e) {
            $row->update(["status" => ActionStatus::Skipped, "error_message" => $e->getMessage()]);

            return ["ok" => false, "status" => ActionStatus::Skipped->value, "message" => $e->getMessage(), "action_id" => $row->id];
        } catch (Throwable $e) {
            Log::error("Reconciliation action failed for issue {$issue->id}: " . $e->getMessage());
            $row->update(["status" => ActionStatus::Failed, "error_message" => $e->getMessage()]);
            $this->writeAudit($issue, $action, $actor, $before, ["error" => $e->getMessage()], false);

            return ["ok" => false, "status" => ActionStatus::Failed->value, "message" => "خطای غیرمنتظره: " . $e->getMessage(), "action_id" => $row->id];
        }
    }

/** Move a missing service to another allowed WireGuard server (rotates keys). */
    public function changeServer(
        ReconciliationIssue $issue,
        User $actor,
        int $targetServerId,
        bool $dryRun = false,
        ?string $requestKey = null,
    ): array {
        $issue->refresh();

        if ($requestKey) {
            $duplicate = ReconciliationAction::query()
                ->where("issue_id", $issue->id)
                ->where("action", RemediationAction::ChangeServer->value)
                ->where("request_key", $requestKey)
                ->whereIn("status", [ActionStatus::Success->value, ActionStatus::DryRun->value])
                ->first();
            if ($duplicate) {
                return ["ok" => true, "status" => ActionStatus::Skipped->value, "message" => "این درخواست قبلاً اجرا شده است.", "action_id" => $duplicate->id];
            }
        }

        if ($issue->issue_type !== \App\Enums\Reconciliation\IssueType::DatabaseOnlyPeer) {
            return ["ok" => false, "status" => ActionStatus::Skipped->value, "message" => "تغییر سرور فقط برای سرویس بدون Peer مجاز است."];
        }

        $target = Nas::query()
            ->whereKey($targetServerId)
            ->where("is_enabled", true)
            ->supportsProtocol("wireguard")
            ->first();

        if (! $target) {
            return ["ok" => false, "status" => ActionStatus::Skipped->value, "message" => "سرور مقصد فعال و وایرگارد نیست."];
        }

        if ((int) $target->id === (int) $issue->server_id) {
            return ["ok" => false, "status" => ActionStatus::Skipped->value, "message" => "سرور مقصد با سرور فعلی یکسان است."];
        }

        try {
            $this->access->authorize($actor, (int) $issue->server_id);
            $this->access->authorize($actor, (int) $target->id);
        } catch (Throwable $e) {
            return ["ok" => false, "status" => ActionStatus::Skipped->value, "message" => $e->getMessage()];
        }

        $account = Accounts::find($issue->account_id);
        $wg = $issue->wireguard_user_id ? WireGuardUsers::find($issue->wireguard_user_id) : null;
        if (! $account || ! $wg) {
            return ["ok" => false, "status" => ActionStatus::Skipped->value, "message" => "سرویس یا رکورد WireGuard یافت نشد."];
        }

        $before = $this->issueSnapshot($issue);
        $row = ReconciliationAction::create([
            "issue_id" => $issue->id,
            "actor_id" => $actor->id,
            "action" => RemediationAction::ChangeServer,
            "target_type" => "reconciliation_issue",
            "target_id" => $issue->id,
            "status" => ActionStatus::Pending,
            "dry_run" => $dryRun,
            "request_key" => $requestKey,
            "before_state" => $before + ["target_server_id" => $target->id],
            "ip" => $this->requestIp(),
        ]);

        try {
            return $this->lock->attempt($this->lock->issueKey($issue->id), 30, function () use ($issue, $actor, $target, $account, $wg, $dryRun, $row) {
                return $this->lock->attempt($this->lock->serverMutationKey((int) $issue->server_id), 90, function () use ($issue, $actor, $target, $account, $wg, $dryRun, $row) {
                    $sourceProvider = $this->providers->forServer($issue->server);
                    $targetProvider = $this->providers->forServer($target);

                    if (! $sourceProvider || ! $targetProvider) {
                        return $this->failAction($row, $issue, RemediationAction::ChangeServer, $actor, "Provider یکی از سرورها در دسترس نیست.");
                    }

                    $sourceProbe = $sourceProvider->probe($issue->server);
                    if (! $sourceProbe->ok) {
                        return $this->failAction($row, $issue, RemediationAction::ChangeServer, $actor, "وضعیت سرور فعلی قابل خواندن نیست.");
                    }

                    if ($this->locatePeer($issue, $sourceProbe->peers)) {
                        return $this->failAction($row, $issue, RemediationAction::ChangeServer, $actor, "Peer اکنون روی سرور فعلی وجود دارد؛ وضعیت تغییر کرده است.");
                    }

                    $targetProbe = $targetProvider->probe($target);
                    if (! $targetProbe->ok) {
                        return $this->failAction($row, $issue, RemediationAction::ChangeServer, $actor, "سرور مقصد در دسترس نیست.");
                    }

                    foreach ($targetProbe->peers as $peer) {
                        $sameKey = $issue->peer_public_key && $peer->publicKey && hash_equals((string) $issue->peer_public_key, (string) $peer->publicKey);
                        $sameIp = $issue->peer_ip && in_array($issue->peer_ip, $peer->allowedIps, true);
                        if ($sameKey || $sameIp) {
                            return $this->failAction($row, $issue, RemediationAction::ChangeServer, $actor, "Public Key یا IP این سرویس روی سرور مقصد اشغال شده است.");
                        }
                    }

                    if ($dryRun) {
                        $row->update(["status" => ActionStatus::DryRun, "after_state" => ["planned" => ["target_server_id" => $target->id]]]);

                        return ["ok" => true, "status" => ActionStatus::DryRun->value, "message" => "Dry Run: انتقال به سرور " . $target->name . " امکان‌پذیر است.", "action_id" => $row->id];
                    }

                    $result = app(\App\Services\WireGuardServerMigrationService::class)->migrate(
                        $account,
                        (int) $wg->id,
                        (int) $target->id,
                        $actor,
                    );
                    if (! ($result["status"] ?? false)) {
                        return $this->failAction($row, $issue, RemediationAction::ChangeServer, $actor, (string) ($result["message"] ?? "انتقال ناموفق بود."));
                    }

                    if (WireGuardUsers::where("user_id", $account->id)->count() === 1) {
                        $account->forceFill(["wg_server_id" => $target->id])->save();
                    }

                    try {
                        $this->verifier->verifyServer((int) $issue->server_id, $actor->id);
                        $this->verifier->verifyServer((int) $target->id, $actor->id);
                    } catch (Throwable $e) {
                        Log::warning("Post-change verification failed: " . $e->getMessage());
                    }

                    $issue->refresh();
                    if ($issue->status === IssueStatus::Resolved) {
                        $issue->forceFill(["resolved_by" => $actor->id, "resolution" => RemediationAction::ChangeServer->value])->save();
                    }

                    $row->update([
                        "status" => ActionStatus::Success,
                        "after_state" => ["target_server_id" => $target->id, "status" => $issue->status?->value],
                        "response_summary" => $result,
                    ]);

                    $this->writeAudit($issue, RemediationAction::ChangeServer, $actor, $row->before_state ?? [], ["target_server_id" => $target->id], true);

                    return [
                        "ok" => true,
                        "status" => ActionStatus::Success->value,
                        "message" => "سرویس به سرور " . $target->name . " منتقل شد. مشتری باید کانفیگ جدید را دریافت کند.",
                        "action_id" => $row->id,
                    ];
                });
            });
        } catch (Throwable $e) {
            $row->update(["status" => ActionStatus::Failed, "error_message" => $e->getMessage()]);

            return ["ok" => false, "status" => ActionStatus::Failed->value, "message" => $e->getMessage(), "action_id" => $row->id];
        }
    }

    public function addNote(ReconciliationIssue $issue, string $note, User $actor): array
    {
        $issue->refresh();
        $this->access->authorize($actor, (int) $issue->server_id);
        $note = trim($note);
        if ($note === "") {
            return ["ok" => false, "message" => "متن یادداشت خالی است."];
        }

        $before = $this->issueSnapshot($issue);
        $issue->forceFill([
            "admin_note" => mb_substr($note, 0, 2000),
            "note_updated_by" => $actor->id,
            "note_updated_at" => now(),
        ])->save();

        $row = ReconciliationAction::create([
            "issue_id" => $issue->id,
            "actor_id" => $actor->id,
            "action" => RemediationAction::AddNote,
            "target_type" => "reconciliation_issue",
            "target_id" => $issue->id,
            "status" => ActionStatus::Success,
            "before_state" => $before,
            "after_state" => ["admin_note" => $issue->admin_note],
            "ip" => $this->requestIp(),
        ]);

        $this->writeAudit($issue, RemediationAction::AddNote, $actor, $before, ["admin_note" => $issue->admin_note], true);

        return ["ok" => true, "status" => ActionStatus::Success->value, "message" => "یادداشت مدیریتی ثبت شد.", "action_id" => $row->id];
    }

    private function isLocalAction(RemediationAction $action): bool
    {
        return in_array($action, [
            RemediationAction::IgnoreIssue,
            RemediationAction::MarkForReview,
            RemediationAction::ResolveManually,
            RemediationAction::RestoreIssue,
        ], true);
    }

    /** @return array<string, mixed> */
    private function performLocal(ReconciliationIssue $issue, RemediationAction $action, User $actor, bool $dryRun, ReconciliationAction $row): array
    {
        if ($dryRun) {
            $row->update(["status" => ActionStatus::DryRun, "after_state" => ["planned" => $action->value]]);

            return ["ok" => true, "status" => ActionStatus::DryRun->value, "message" => "پیش‌نمایش: " . $action->label(), "action_id" => $row->id];
        }

        $after = [];
        if ($action === RemediationAction::IgnoreIssue) {
            $issue->forceFill([
                "status" => IssueStatus::Ignored,
                "ignored_at" => now(),
                "ignored_by" => $actor->id,
                "ignore_reason" => "ignored_by_operator",
            ])->save();
            $after = ["status" => IssueStatus::Ignored->value];
        } elseif ($action === RemediationAction::MarkForReview) {
            $issue->forceFill([
                "status" => IssueStatus::Acknowledged,
                "review_flag" => true,
                "ignored_at" => null,
                "ignored_by" => null,
                "ignore_reason" => null,
            ])->save();
            $after = ["status" => IssueStatus::Acknowledged->value, "review_flag" => true];
        } elseif ($action === RemediationAction::ResolveManually) {
            $issue->forceFill([
                "status" => IssueStatus::Resolved,
                "resolved_at" => now(),
                "resolved_by" => $actor->id,
                "resolution" => "manual",
                "ignored_at" => null,
                "ignored_by" => null,
                "ignore_reason" => null,
            ])->save();
            $after = ["status" => IssueStatus::Resolved->value, "resolution" => "manual"];
        } elseif ($action === RemediationAction::RestoreIssue) {
            $issue->forceFill([
                "status" => IssueStatus::Open,
                "ignored_at" => null,
                "ignored_by" => null,
                "ignore_reason" => null,
                "resolved_at" => null,
                "resolved_by" => null,
                "resolution" => null,
            ])->save();
            $after = ["status" => IssueStatus::Open->value];
        }

        $row->update(["status" => ActionStatus::Success, "after_state" => $after]);
        $this->writeAudit($issue, $action, $actor, $row->before_state ?? [], $after, true);

        return ["ok" => true, "status" => ActionStatus::Success->value, "message" => $action->label() . " انجام شد.", "action_id" => $row->id];
    }

    /** @return array<string, mixed> */
    private function performServerAction(ReconciliationIssue $issue, RemediationAction $action, User $actor, bool $dryRun, ReconciliationAction $row): array
    {
        if ($action === RemediationAction::DeleteServerPeer && ! config("reconciliation.action.allow_server_peer_delete", true)) {
            return $this->failAction($row, $issue, $action, $actor, "حذف Peer از سرور در تنظیمات غیرفعال است.");
        }

        $server = Nas::find($issue->server_id);
        if (! $server) {
            return $this->failAction($row, $issue, $action, $actor, "سرور مربوط به این مغایرت یافت نشد.");
        }

        $provider = $this->providers->forServer($server);
        if (! $provider) {
            return $this->failAction($row, $issue, $action, $actor, "Provider این پروتکل در دسترس نیست.");
        }

        $probe = $provider->probe($server);
        if (! $probe->ok) {
            return $this->failAction($row, $issue, $action, $actor, "وضعیت فعلی سرور قابل خواندن نیست؛ برای جلوگیری از تصمیم اشتباه عملیات متوقف شد: " . ($probe->error ?? "نامشخص"));
        }

        $peer = $this->locatePeer($issue, $probe->peers);

        if ($action === RemediationAction::RecreateServerPeer) {
            if ($peer) {
                return $this->failAction($row, $issue, $action, $actor, "Peer اکنون روی سرور وجود دارد؛ وضعیت تغییر کرده و ایجاد مجدد انجام نشد.");
            }
            $wg = WireGuardUsers::find($issue->wireguard_user_id);
            if (! $wg) {
                return $this->failAction($row, $issue, $action, $actor, "رکورد WireGuard برای ایجاد مجدد یافت نشد.");
            }
            $dbPeer = DatabasePeer::fromModel($wg);
            $this->assertRecreateSafe($dbPeer);
        } elseif ($action !== RemediationAction::DisableDatabaseService) {
            if (! $peer) {
                return $this->failAction($row, $issue, $action, $actor, "Peer روی سرور پیدا نشد؛ وضعیت تغییر کرده است. لطفاً بررسی را دوباره اجرا کنید.");
            }
            $this->assertPeerIdentity($issue, $peer);
        }

        if ($action === RemediationAction::DeleteServerPeer) {
            $this->assertDeletionSafe($issue);
        }

        if ($action === RemediationAction::SyncDatabaseServer) {
            $this->assertSyncSafe($issue, $server, $peer);
        }

        if ($action === RemediationAction::EnableServerPeer) {
            if (! $peer || ! $peer->disabled) {
                return $this->failAction($row, $issue, $action, $actor, "Peer از قبل فعال است یا وجود ندارد.");
            }
            if ($reason = $this->enableBlockReason($issue)) {
                return $this->failAction($row, $issue, $action, $actor, $reason);
            }
        }

        if ($action === RemediationAction::DisableServerPeer && $peer && ! $peer->disabled) {
            // expected; no extra guard
        }

        $planned = $this->plannedPayload($issue, $action, $peer);

        if ($dryRun) {
            $row->update(["status" => ActionStatus::DryRun, "after_state" => ["planned" => $planned], "response_summary" => ["dry_run" => true]]);

            return ["ok" => true, "status" => ActionStatus::DryRun->value, "message" => "Dry Run: عملیات «" . $action->label() . "» با وضعیت فعلی سرور سازگار است و در صورت اجرا انجام می‌شود.", "action_id" => $row->id, "planned" => $planned];
        }

        $result = $this->execute($issue, $action, $server, $peer, $probe->queuesByTarget());

        if (! $result->ok) {
            return $this->failAction($row, $issue, $action, $actor, $result->message);
        }

        $after = [
            "action" => $action->value,
            "server_result" => $result->message,
            "data" => $result->data,
            "state" => $this->issueSnapshot($issue->refresh()),
        ];

        $verification = null;
        try {
            $verification = $this->verifier->verifyIssue($issue, $actor);
            $after["verification"] = $verification;
        } catch (Throwable $e) {
            $after["verification"] = ["error" => $e->getMessage()];
            Log::warning("Post-action verification failed for issue {$issue->id}: " . $e->getMessage());
        }

        $issue->refresh();
        if ($issue->status === IssueStatus::Resolved) {
            $issue->forceFill(["resolved_by" => $actor->id, "resolution" => $action->value])->save();
        }

        $row->update([
            "status" => ActionStatus::Success,
            "after_state" => $after,
            "response_summary" => $result->data,
        ]);

        $this->writeAudit($issue, $action, $actor, $row->before_state ?? [], $after, true);

        $message = $issue->status === IssueStatus::Resolved
            ? "عملیات انجام شد و مغایرت پس از بررسی مجدد رفع شد."
            : "عملیات انجام شد اما مغایرت پس از بررسی مجدد همچنان وجود دارد.";

        return [
            "ok" => true,
            "status" => ActionStatus::Success->value,
            "message" => $message,
            "action_id" => $row->id,
            "resolved" => $issue->status === IssueStatus::Resolved,
            "verification" => $verification,
        ];
    }

    /** @param array<int, ServerPeer> $peers */
    private function locatePeer(ReconciliationIssue $issue, array $peers): ?ServerPeer
    {
        if ($issue->server_peer_id) {
            foreach ($peers as $peer) {
                if ($peer->id === $issue->server_peer_id) {
                    return $peer;
                }
            }
        }

        if ($issue->peer_public_key) {
            foreach ($peers as $peer) {
                if ($peer->publicKey && hash_equals($issue->peer_public_key, $peer->publicKey)) {
                    return $peer;
                }
            }
        }

        if ($issue->peer_ip) {
            foreach ($peers as $peer) {
                if (in_array($issue->peer_ip, $peer->allowedIps, true)) {
                    return $peer;
                }
            }
        }

        return null;
    }

    private function assertPeerIdentity(ReconciliationIssue $issue, ServerPeer $peer): void
    {
        if ($issue->peer_public_key && $peer->publicKey && ! hash_equals($issue->peer_public_key, $peer->publicKey)) {
            throw new RuntimeException("Public Key روی سرور تغییر کرده است؛ برای جلوگیری از عملیات اشتباه متوقف شد.");
        }

        if ($issue->peer_ip && ! in_array($issue->peer_ip, $peer->allowedIps, true)) {
            throw new RuntimeException("IP روی سرور تغییر کرده است؛ برای جلوگیری از عملیات اشتباه متوقف شد.");
        }
    }

    private function assertDeletionSafe(ReconciliationIssue $issue): void
    {
        // Public Key is globally unique; IP is only unique inside one server because
        // every WireGuard server reuses the same 12.11.10.x subnet.
        if ($issue->peer_public_key) {
            $matches = WireGuardUsers::where("public_key", $issue->peer_public_key)->get();
        } elseif ($issue->peer_ip) {
            $matches = WireGuardUsers::where("server_id", $issue->server_id)
                ->where("user_ip", $issue->peer_ip)
                ->get();
        } else {
            return;
        }

        foreach ($matches as $match) {
            if ($issue->wireguard_user_id && (int) $match->id === (int) $issue->wireguard_user_id) {
                continue;
            }

            throw new RuntimeException("این Peer اکنون به رکورد دیتابیس #" . $match->id . " متصل است؛ حذف ناشناس مجاز نیست.");
        }
    }

    private function assertRecreateSafe(DatabasePeer $dbPeer): void
    {
        if (! $dbPeer->publicKey || ! $dbPeer->ip) {
            throw new RuntimeException("برای ایجاد مجدد، Public Key و IP معتبر لازم است.");
        }

        $conflict = WireGuardUsers::query()
            ->where("server_id", $dbPeer->serverId)
            ->where("id", "!=", $dbPeer->wgId)
            ->where(function ($query) use ($dbPeer) {
                $query->where("public_key", $dbPeer->publicKey)->orWhere("user_ip", $dbPeer->ip);
            })
            ->exists();

        if ($conflict) {
            throw new RuntimeException("Public Key یا IP این رکورد با Peer دیگری در دیتابیس تداخل دارد؛ ایجاد مجدد انجام نشد.");
        }

        $model = WireGuardUsers::find($dbPeer->wgId);
        $hasConfig = $model && $model->profile_name && is_file(public_path("configs/" . basename((string) $model->profile_name) . ".conf"));
        if (! $model || (! $model->client_private_key && ! $hasConfig)) {
            throw new RuntimeException("کلید خصوصی یا فایل کانفیگ برای بازسازی وجود ندارد؛ ایجاد مجدد انجام نشد.");
        }
    }

    private function enableBlockReason(ReconciliationIssue $issue): ?string
    {
        $account = $issue->account()->with("group")->first();
        if (! $account instanceof Accounts) {
            return "اکانت مربوط به این مغایرت یافت نشد.";
        }
        if ($account->archived_at) {
            return "این سرویس آرشیو شده است و فعال‌سازی مجدد مجاز نیست.";
        }
        if (! $account->is_enabled) {
            return "سرویس در دیتابیس غیرفعال است؛ ابتدا وضعیت دیتابیس باید توسط مدیر بررسی شود.";
        }
        if ($account->expire_date && Carbon::parse($account->expire_date)->isPast()) {
            return "تاریخ انقضای سرویس گذشته است؛ فعال‌سازی Peer مجاز نیست.";
        }
        if ((int) $account->max_usage > 0 && (int) $account->usage >= (int) $account->max_usage) {
            return "حجم سرویس به پایان رسیده است؛ فعال‌سازی Peer مجاز نیست.";
        }
        if ($account->group && ! $account->group->is_enabled) {
            return "پلن سرویس غیرفعال است؛ فعال‌سازی Peer مجاز نیست.";
        }

        $pendingOrders = StoreOrder::query()
            ->where("account_id", $account->id)
            ->where("status", "pending")
            ->exists();
        if ($pendingOrders) {
            return "برای این سرویس سفارش در انتظار پرداخت وجود دارد؛ ابتدا وضعیت پرداخت بررسی شود.";
        }

        return null;
    }

    /**
     * @param array<string, \App\Support\Reconciliation\PeerQueue> $queues
     */
    private function execute(
        ReconciliationIssue $issue,
        RemediationAction $action,
        Nas $server,
        ?ServerPeer $peer,
        array $queues,
    ): OperationResult {
        $operator = $this->operators->forProtocol("wireguard");

        return match ($action) {
            RemediationAction::DeleteServerPeer => $operator->deletePeer($server, $peer),
            RemediationAction::DisableServerPeer => $operator->setPeerEnabled($server, $peer, false),
            RemediationAction::EnableServerPeer => $operator->setPeerEnabled($server, $peer, true),
            RemediationAction::RecreateServerPeer => $this->recreate($operator, $server, $issue),
            RemediationAction::SyncDatabaseMetadata => $this->syncMetadata($operator, $server, $issue, $peer, $queues),
            RemediationAction::UpdateSpeedLimit => $this->updateSpeed($operator, $server, $issue),
            RemediationAction::SyncDatabaseServer => $this->syncDatabaseServer($issue, $server, $peer),
            RemediationAction::DisableDatabaseService => $this->disableDatabaseService($issue, $server),
            default => OperationResult::failure("عملیات پشتیبانی نمی‌شود."),
        };
    }

    private function recreate(PeerOperator $operator, Nas $server, ReconciliationIssue $issue): OperationResult
    {
        $wg = WireGuardUsers::find($issue->wireguard_user_id);
        if (! $wg) {
            return OperationResult::failure("رکورد WireGuard یافت نشد.");
        }

        return $operator->recreatePeer($server, DatabasePeer::fromModel($wg));
    }

    private function assertSyncSafe(ReconciliationIssue $issue, Nas $server, ?ServerPeer $peer): void
    {
        $wg = $issue->wireguard_user_id ? WireGuardUsers::find($issue->wireguard_user_id) : null;
        if (! $wg) {
            throw new RuntimeException("رکورد WireGuard برای همگام‌سازی یافت نشد.");
        }

        if ((int) $wg->server_id === (int) $server->id) {
            return;
        }

        if ($wg->public_key && WireGuardUsers::where("public_key", $wg->public_key)->where("id", "!=", $wg->id)->exists()) {
            throw new RuntimeException("Public Key این رکورد در دیتابیس تکراری است؛ انتقال انجام نشد.");
        }

        $ip = $peer?->primaryIp() ?: $wg->user_ip;
        if ($ip && WireGuardUsers::where("server_id", $server->id)->where("user_ip", $ip)->where("id", "!=", $wg->id)->exists()) {
            throw new RuntimeException("IP {$ip} روی این سرور به رکورد دیگری تخصیص یافته است.");
        }
    }

    private function syncDatabaseServer(ReconciliationIssue $issue, Nas $server, ?ServerPeer $peer): OperationResult
    {
        if (! $issue->wireguard_user_id) {
            return OperationResult::failure("رکورد WireGuard برای همگام‌سازی یافت نشد.");
        }

        $wg = WireGuardUsers::find($issue->wireguard_user_id);
        if (! $wg) {
            return OperationResult::failure("رکورد WireGuard برای همگام‌سازی یافت نشد.");
        }

        if ((int) $wg->server_id === (int) $server->id) {
            return OperationResult::ok("رکورد دیتابیس از قبل به این سرور متصل است.", ["changed" => false], false);
        }

        if ($wg->public_key) {
            $keyConflict = WireGuardUsers::query()
                ->where("public_key", $wg->public_key)
                ->where("id", "!=", $wg->id)
                ->exists();
            if ($keyConflict) {
                return OperationResult::failure("Public Key این رکورد در دیتابیس تکراری است؛ انتقال انجام نشد.");
            }
        }

        $ip = $peer?->primaryIp() ?: $wg->user_ip;
        if ($ip) {
            $ipConflict = WireGuardUsers::query()
                ->where("server_id", $server->id)
                ->where("user_ip", $ip)
                ->where("id", "!=", $wg->id)
                ->exists();
            if ($ipConflict) {
                return OperationResult::failure("IP {$ip} روی سرور {$server->name} به رکورد دیگری تخصیص یافته است.");
            }
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($wg, $server, $peer, $ip) {
            $wg->server_id = $server->id;
            $wg->user_ip = $ip ?: $wg->user_ip;
            if ($peer) {
                $wg->is_enabled = $peer->disabled ? 0 : 1;
            }
            $wg->save();

            $account = $wg->account;
            if ($account && WireGuardUsers::where("user_id", $account->id)->count() === 1) {
                $account->forceFill(["wg_server_id" => $server->id])->save();
            }
        });

        return OperationResult::ok(
            "رکورد دیتابیس به سرور {$server->name} منتقل شد؛ Peer روی همان سرور باقی ماند.",
            ["server_id" => $server->id, "ip" => $ip, "peer_disabled" => $peer?->disabled],
        );
    }

    private function syncMetadata(PeerOperator $operator, Nas $server, ReconciliationIssue $issue, ?ServerPeer $peer, array $queues): OperationResult
    {
        $wg = WireGuardUsers::find($issue->wireguard_user_id);
        if (! $wg || ! $peer) {
            return OperationResult::failure("رکورد یا Peer برای همگام‌سازی یافت نشد.");
        }

        $queue = $peer->primaryIp() ? ($queues[$peer->primaryIp()] ?? null) : null;

        return $operator->syncDatabaseMetadata($server, DatabasePeer::fromModel($wg), $peer, $queue?->maxLimit);
    }

    private function updateSpeed(PeerOperator $operator, Nas $server, ReconciliationIssue $issue): OperationResult
    {
        $wg = WireGuardUsers::find($issue->wireguard_user_id);
        if (! $wg) {
            return OperationResult::failure("رکورد WireGuard یافت نشد.");
        }

        $dbPeer = DatabasePeer::fromModel($wg);
        $limit = $dbPeer->expectedSpeed();
        if ($limit === "") {
            return OperationResult::failure("محدودیت سرعت هدف مشخص نیست.");
        }

        return $operator->updateSpeedLimit($server, $dbPeer, $limit);
    }

    private function disableDatabaseService(ReconciliationIssue $issue, Nas $server): OperationResult
    {
        $account = Accounts::find($issue->account_id);
        if (! $account) {
            return OperationResult::failure("اکانت مربوطه یافت نشد.");
        }

        if ($issue->wireguard_user_id) {
            WireGuardUsers::whereKey($issue->wireguard_user_id)->update(["is_enabled" => 0]);
        }

        $account->is_enabled = 0;
        if (! $account->disabled_at) {
            $account->disabled_at = now();
        }
        $account->save();

        return OperationResult::ok("سرویس در دیتابیس غیرفعال شد. Peer روی سرور دست‌نخورده باقی ماند.", ["account_id" => $account->id]);
    }

    private function plannedPayload(ReconciliationIssue $issue, RemediationAction $action, ?ServerPeer $peer): array
    {
        return [
            "action" => $action->value,
            "issue_type" => $issue->issue_type->value,
            "server_id" => $issue->server_id,
            "peer_id" => $peer?->id,
            "peer_public_key" => $peer?->publicKey,
            "peer_ip" => $peer?->primaryIp(),
            "peer_disabled" => $peer?->disabled,
        ];
    }

    /** @return array<string, mixed> */
    private function issueSnapshot(ReconciliationIssue $issue): array
    {
        return [
            "issue_id" => $issue->id,
            "issue_type" => $issue->issue_type?->value,
            "status" => $issue->status?->value,
            "db_state" => $issue->db_state,
            "server_state" => $issue->server_state,
            "public_key" => $issue->peer_public_key,
            "ip" => $issue->peer_ip,
            "server_peer_id" => $issue->server_peer_id,
            "wireguard_user_id" => $issue->wireguard_user_id,
            "account_id" => $issue->account_id,
            "last_detected_at" => $issue->last_detected_at?->toDateTimeString(),
            "detection_count" => $issue->detection_count,
        ];
    }

    /** @return array<string, mixed> */
    private function failAction(ReconciliationAction $row, ReconciliationIssue $issue, RemediationAction $action, User $actor, string $message): array
    {
        $row->update(["status" => ActionStatus::Failed, "error_message" => $message]);
        $this->writeAudit($issue, $action, $actor, $row->before_state ?? [], ["error" => $message], false);

        return ["ok" => false, "status" => ActionStatus::Failed->value, "message" => $message, "action_id" => $row->id];
    }

    private function writeAudit(ReconciliationIssue $issue, RemediationAction $action, User $actor, array $before, array $after, bool $success): void
    {
        try {
            AuditLog::create([
                "user_id" => $actor->id,
                "action" => "reconciliation." . $action->value,
                "entity" => "reconciliation_issue",
                "entity_id" => $issue->id,
                "old_value" => $before,
                "new_value" => $after + ["success" => $success],
                "ip" => $this->requestIp(),
            ]);
        } catch (Throwable $e) {
            Log::warning("Could not write reconciliation audit log: " . $e->getMessage());
        }

        if ($issue->account_id) {
            try {
                ActivityLogger::log($issue->account_id, "اقدام مدیریتی «" . $action->label() . "» روی مغایرت #{$issue->id} انجام شد.", 1, 1);
            } catch (Throwable) {
                // Activity log is best-effort.
            }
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
}
