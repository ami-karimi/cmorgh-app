<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Additive schema for the reconciliation and cleanup centers.
 *
 * Everything is guarded so the migration is a safe no-op on a database that
 * already contains part of the schema, and no existing row is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createRuns();
        $this->createServerScans();
        $this->createIssues();
        $this->createActions();
        $this->createCleanupCandidates();
        $this->createLifecycleEvents();
        $this->createServerAccess();
        $this->addAccountLifecycleColumns();
    }

    public function down(): void
    {
        // Audit and cleanup history are intentionally kept on rollback.
    }

    private function createRuns(): void
    {
        if (Schema::hasTable("reconciliation_runs")) {
            return;
        }

        Schema::create("reconciliation_runs", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->string("type", 40)->index();
            $table->string("status", 20)->default("pending")->index();
            $table->string("trigger", 20)->default("manual");
            $table->json("server_ids")->nullable();
            $table->unsignedBigInteger("initiated_by")->nullable()->index();
            $table->timestamp("started_at")->nullable();
            $table->timestamp("finished_at")->nullable();
            $table->unsignedInteger("duration_ms")->nullable();
            $table->unsignedTinyInteger("progress")->default(0);
            $table->unsignedInteger("total_servers")->default(0);
            $table->unsignedInteger("processed_servers")->default(0);
            $table->unsignedInteger("total_items")->default(0);
            $table->unsignedInteger("processed_items")->default(0);
            $table->json("stats")->nullable();
            $table->json("errors")->nullable();
            $table->timestamps();
            $table->index(["type", "status"]);
            $table->index("created_at");
        });
    }

    private function createServerScans(): void
    {
        if (Schema::hasTable("reconciliation_server_scans")) {
            return;
        }

        Schema::create("reconciliation_server_scans", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->unsignedBigInteger("run_id")->index();
            $table->unsignedBigInteger("server_id")->index();
            $table->string("protocol", 30)->default("wireguard");
            $table->string("status", 20)->default("ok")->index();
            $table->unsignedInteger("peers_count")->default(0);
            $table->unsignedInteger("db_peers_count")->default(0);
            $table->unsignedInteger("issues_found")->default(0);
            $table->unsignedInteger("new_issues")->default(0);
            $table->unsignedInteger("resolved_issues")->default(0);
            $table->unsignedInteger("duration_ms")->default(0);
            $table->text("error_message")->nullable();
            $table->json("details")->nullable();
            $table->timestamp("scanned_at")->nullable();
            $table->timestamps();
            $table->unique(["run_id", "server_id"], "reconciliation_scans_run_server_unique");
        });
    }

    private function createIssues(): void
    {
        if (Schema::hasTable("reconciliation_issues")) {
            return;
        }

        Schema::create("reconciliation_issues", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->string("protocol", 30)->default("wireguard");
            $table->unsignedBigInteger("server_id")->index();
            $table->unsignedBigInteger("account_id")->nullable()->index();
            $table->unsignedBigInteger("wireguard_user_id")->nullable()->index();
            $table->unsignedBigInteger("owner_id")->nullable()->index();
            $table->string("issue_type", 60)->index();
            $table->string("severity", 20)->index();
            $table->string("status", 20)->default("open")->index();
            $table->string("fingerprint", 64)->unique();
            $table->string("title");
            $table->text("summary")->nullable();
            $table->string("db_state", 30)->nullable();
            $table->string("server_state", 30)->nullable();
            $table->string("peer_public_key", 120)->nullable();
            $table->string("peer_ip", 45)->nullable();
            $table->string("server_peer_id", 50)->nullable();
            $table->string("interface", 50)->nullable();
            $table->timestamp("last_handshake_at")->nullable();
            $table->unsignedInteger("last_handshake_seconds")->nullable();
            $table->bigInteger("server_rx")->nullable();
            $table->bigInteger("server_tx")->nullable();
            $table->boolean("server_disabled")->nullable();
            $table->json("evidence")->nullable();
            $table->string("recommended_action", 50)->nullable();
            $table->unsignedBigInteger("first_run_id")->nullable();
            $table->unsignedBigInteger("last_run_id")->nullable();
            $table->timestamp("first_detected_at")->nullable();
            $table->timestamp("last_detected_at")->nullable()->index();
            $table->unsignedInteger("detection_count")->default(1);
            $table->timestamp("resolved_at")->nullable();
            $table->unsignedBigInteger("resolved_by")->nullable();
            $table->string("resolution", 50)->nullable();
            $table->timestamp("ignored_at")->nullable();
            $table->unsignedBigInteger("ignored_by")->nullable();
            $table->string("ignore_reason", 120)->nullable();
            $table->text("admin_note")->nullable();
            $table->boolean("review_flag")->default(false);
            $table->unsignedBigInteger("note_updated_by")->nullable();
            $table->timestamp("note_updated_at")->nullable();
            $table->timestamps();
            $table->index(["server_id", "status"]);
            $table->index(["issue_type", "status"]);
            $table->index(["status", "severity"]);
        });
    }

    private function createActions(): void
    {
        if (Schema::hasTable("reconciliation_actions")) {
            return;
        }

        Schema::create("reconciliation_actions", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->unsignedBigInteger("issue_id")->nullable()->index();
            $table->unsignedBigInteger("cleanup_candidate_id")->nullable()->index();
            $table->unsignedBigInteger("run_id")->nullable()->index();
            $table->unsignedBigInteger("actor_id")->nullable()->index();
            $table->string("action", 50)->index();
            $table->string("target_type", 50);
            $table->unsignedBigInteger("target_id")->nullable();
            $table->string("status", 20)->index();
            $table->boolean("dry_run")->default(false);
            $table->string("request_key", 64)->nullable()->index();
            $table->json("before_state")->nullable();
            $table->json("after_state")->nullable();
            $table->json("response_summary")->nullable();
            $table->text("error_message")->nullable();
            $table->string("ip", 45)->nullable();
            $table->timestamps();
            $table->index(["issue_id", "action", "request_key"], "reconciliation_actions_idempotency");
        });
    }

    private function createCleanupCandidates(): void
    {
        if (Schema::hasTable("cleanup_candidates")) {
            return;
        }

        Schema::create("cleanup_candidates", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->unsignedBigInteger("account_id")->index();
            $table->unsignedBigInteger("user_id")->nullable()->index();
            $table->unsignedBigInteger("server_id")->nullable()->index();
            $table->unsignedBigInteger("wireguard_user_id")->nullable();
            $table->string("service_type", 30)->default("wireguard");
            $table->string("reason", 50)->index();
            $table->string("status", 20)->default("PENDING")->index();
            $table->string("confidence", 10)->default("high");
            $table->boolean("requires_review")->default(false);
            $table->json("eligibility")->nullable();
            $table->json("evidence")->nullable();
            $table->timestamp("expire_date")->nullable();
            $table->timestamp("exhausted_at")->nullable();
            $table->timestamp("disabled_at")->nullable();
            $table->timestamp("anchor_at")->nullable();
            $table->unsignedInteger("days_past")->default(0);
            $table->timestamp("last_renewal_at")->nullable();
            $table->string("last_renewal_source", 50)->nullable();
            $table->string("peer_status", 20)->default("UNKNOWN");
            $table->string("peer_public_key", 120)->nullable();
            $table->string("peer_ip", 45)->nullable();
            $table->timestamp("detected_at")->nullable();
            $table->timestamp("last_checked_at")->nullable();
            $table->unsignedBigInteger("detected_run_id")->nullable();
            $table->unsignedBigInteger("last_run_id")->nullable();
            $table->unsignedBigInteger("approved_by")->nullable();
            $table->timestamp("approved_at")->nullable();
            $table->timestamp("processed_at")->nullable();
            $table->unsignedBigInteger("processed_by")->nullable();
            $table->json("cleanup_result")->nullable();
            $table->text("error_message")->nullable();
            $table->timestamp("ignored_at")->nullable();
            $table->unsignedBigInteger("ignored_by")->nullable();
            $table->string("ignore_reason", 120)->nullable();
            $table->text("admin_note")->nullable();
            $table->timestamps();
            $table->unique(["account_id", "reason"], "cleanup_candidates_account_reason_unique");
            $table->index(["status", "reason"]);
            $table->index("days_past");
        });
    }

    private function createLifecycleEvents(): void
    {
        if (Schema::hasTable("service_lifecycle_events")) {
            return;
        }

        Schema::create("service_lifecycle_events", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->unsignedBigInteger("account_id")->index();
            $table->unsignedBigInteger("user_id")->nullable()->index();
            $table->unsignedBigInteger("wireguard_user_id")->nullable();
            $table->unsignedBigInteger("server_id")->nullable();
            $table->string("event", 30)->index();
            $table->string("source", 40)->nullable();
            $table->json("metadata")->nullable();
            $table->timestamp("occurred_at")->index();
            $table->timestamps();
            $table->index(["account_id", "event", "occurred_at"], "lifecycle_account_event_time");
        });
    }

    private function createServerAccess(): void
    {
        if (Schema::hasTable("reconciliation_server_access")) {
            return;
        }

        Schema::create("reconciliation_server_access", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->unsignedBigInteger("user_id")->index();
            $table->unsignedBigInteger("server_id")->index();
            $table->timestamps();
            $table->unique(["user_id", "server_id"], "reconciliation_server_access_unique");
        });
    }

    private function addAccountLifecycleColumns(): void
    {
        if (! Schema::hasTable("accounts")) {
            return;
        }

        $columns = [
            "disabled_at" => fn (Blueprint $table) => $table->timestamp("disabled_at")->nullable(),
            "quota_exhausted_at" => fn (Blueprint $table) => $table->timestamp("quota_exhausted_at")->nullable(),
            "archived_at" => fn (Blueprint $table) => $table->timestamp("archived_at")->nullable(),
            "archived_by" => fn (Blueprint $table) => $table->unsignedBigInteger("archived_by")->nullable(),
            "archive_reason" => fn (Blueprint $table) => $table->string("archive_reason", 60)->nullable(),
        ];

        foreach ($columns as $name => $definition) {
            if (Schema::hasColumn("accounts", $name)) {
                continue;
            }

            try {
                Schema::table("accounts", fn (Blueprint $table) => $definition($table));
            } catch (\Throwable $e) {
                Log::warning("Reconciliation migration: could not add accounts.{$name}: " . $e->getMessage());
            }
        }

        $this->addIndexIfMissing("accounts", ["archived_at"], "accounts_archived_at_index");
        $this->addIndexIfMissing("accounts", ["quota_exhausted_at"], "accounts_quota_exhausted_at_index");
    }

    private function addIndexIfMissing(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach (Schema::getIndexes($table) as $index) {
            if (($index["name"] ?? "") === $name) {
                return;
            }
        }

        try {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
        } catch (\Throwable $e) {
            Log::warning("Reconciliation migration: could not add index {$name}: " . $e->getMessage());
        }
    }
};

