<?php

namespace App\Http\Controllers\Admin;

use App\Services\Reconciliation\Cleanup\CleanupQuery;
use App\Services\Reconciliation\ReconciliationQuery;
use App\Services\Reconciliation\ServerAccessPolicy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReconciliationExportController
{
    public function issues(Request $request, ReconciliationQuery $query, ServerAccessPolicy $policy): StreamedResponse
    {
        $filters = $request->only(["server_id", "issue_type", "severity", "status", "user", "from", "to", "fixable_only"]);
        $filters["allowed_server_ids"] = $this->allowedServerIds($request, $policy);
        $filename = "reconciliation-issues-" . now()->format("Ymd-His") . ".csv";

        return response()->streamDownload(function () use ($filters, $query) {
            $out = fopen("php://output", "w");
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                "نوع سرویس", "سرور", "کاربر", "نام کاربری سرویس", "نوع مغایرت", "کد مغایرت",
                "وضعیت دیتابیس", "وضعیت سرور", "شدت", "وضعیت بررسی", "زمان شناسایی",
                "آخرین Handshake", "Public Key", "IP", "توضیح",
            ]);

            $query->issueQuery($filters)
                ->with(["server", "account", "owner"])
                ->orderBy("id")
                ->chunk(500, function ($issues) use ($out) {
                    foreach ($issues as $issue) {
                        fputcsv($out, [
                            "WireGuard",
                            $this->safe($issue->server?->name),
                            $this->safe($issue->owner?->name),
                            $this->safe($issue->account?->username),
                            $this->safe($issue->issue_type?->label()),
                            $this->safe($issue->issue_type?->value),
                            $this->safe($issue->db_state),
                            $this->safe($issue->server_state),
                            $this->safe($issue->severity?->label()),
                            $this->safe($issue->status?->label()),
                            $this->safe($issue->last_detected_at?->toDateTimeString()),
                            $this->safe($issue->last_handshake_at?->toDateTimeString()),
                            $this->safe($issue->peer_public_key),
                            $this->safe($issue->peer_ip),
                            $this->safe($issue->admin_note),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ["Content-Type" => "text/csv; charset=UTF-8"]);
    }

    public function cleanup(Request $request, CleanupQuery $query, ServerAccessPolicy $policy): StreamedResponse
    {
        $filters = $request->only(["server_id", "reason", "status", "service_type", "user", "days_min", "days_max", "from", "to"]);
        $filters["allowed_server_ids"] = $this->allowedServerIds($request, $policy);
        $filename = "cleanup-candidates-" . now()->format("Ymd-His") . ".csv";

        return response()->streamDownload(function () use ($filters, $query) {
            $out = fopen("php://output", "w");
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                "کاربر", "شناسه سرویس", "سرور", "نوع سرویس", "دلیل", "کد دلیل", "وضعیت",
                "تاریخ انقضا", "تعداد روز گذشته", "آخرین تمدید", "وضعیت Peer", "یادداشت",
            ]);

            $query->candidateQuery($filters)
                ->with(["account", "user", "server"])
                ->orderBy("id")
                ->chunk(500, function ($candidates) use ($out) {
                    foreach ($candidates as $candidate) {
                        fputcsv($out, [
                            $this->safe($candidate->user?->name),
                            $this->safe($candidate->account_id),
                            $this->safe($candidate->server?->name),
                            $this->safe($candidate->service_type),
                            $this->safe($candidate->reason?->label()),
                            $this->safe($candidate->reason?->value),
                            $this->safe($candidate->status?->label()),
                            $this->safe($candidate->expire_date?->toDateTimeString()),
                            $this->safe($candidate->days_past),
                            $this->safe($candidate->last_renewal_at?->toDateTimeString()),
                            $this->safe($candidate->peer_status),
                            $this->safe($candidate->admin_note),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, ["Content-Type" => "text/csv; charset=UTF-8"]);
    }

    private function allowedServerIds(Request $request, ServerAccessPolicy $policy): ?array
    {
        $user = $request->user();
        if (! $policy->isRestricted($user)) {
            return null;
        }

        $allowed = $policy->allowedServerIds($user);
        if ($request->filled("server_id")) {
            abort_unless(in_array((int) $request->input("server_id"), $allowed, true), 403);
        }

        return $allowed;
    }

    private function safe(mixed $value): string
    {
        $text = (string) ($value ?? "");
        if ($text !== "" && in_array($text[0], ["=", "+", "-", "@"], true)) {
            return "'" . $text;
        }

        return $text;
    }
}

