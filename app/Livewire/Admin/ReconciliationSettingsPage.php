<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Services\Reconciliation\ReconciliationSettings;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title("تنظیمات مرکز مغایرت‌ها | Reconciliation Settings")]
#[Layout("layouts.admin")]
class ReconciliationSettingsPage extends Component
{
    public $enabled = true;
    public $queue = "default";
    public $concurrency = 3;
    public $probeTimeout = 8;
    public $probeRetries = 1;
    public $allowPeerDelete = true;
    public $cleanupEnabled = true;
    public $expiredDays = 30;
    public $quotaDays = 30;
    public $inactiveDays = 30;
    public $peerAction = "delete";

    public ?string $message = null;
    public string $messageType = "success";
    public array $overridden = [];

    public function mount(): void
    {
        $this->loadValues();
    }

    public function save(): void
    {
        $this->validate([
            "enabled" => "boolean",
            "queue" => ["required", "string", "max:50", "regex:/^[A-Za-z0-9_.-]+$/"],
            "concurrency" => "required|integer|min:1|max:20",
            "probeTimeout" => "required|integer|min:1|max:60",
            "probeRetries" => "required|integer|min:0|max:5",
            "allowPeerDelete" => "boolean",
            "cleanupEnabled" => "boolean",
            "expiredDays" => "required|integer|min:1|max:365",
            "quotaDays" => "required|integer|min:1|max:365",
            "inactiveDays" => "required|integer|min:1|max:365",
            "peerAction" => "required|in:delete,disable",
        ], [], [
            "queue" => "نام صف",
            "concurrency" => "حداکثر بررسی هم‌زمان",
            "probeTimeout" => "Timeout اتصال",
            "probeRetries" => "تعداد Retry",
            "expiredDays" => "آستانه انقضا",
            "quotaDays" => "آستانه اتمام حجم",
            "inactiveDays" => "آستانه غیرفعال‌بودن",
            "peerAction" => "رفتار Peer در پاکسازی",
        ]);

        $settings = app(ReconciliationSettings::class);
        $before = $settings->current();
        $after = [
            "RECONCILIATION_ENABLED" => (bool) $this->enabled,
            "RECONCILIATION_QUEUE" => trim((string) $this->queue),
            "RECONCILIATION_SERVER_CONCURRENCY" => (int) $this->concurrency,
            "RECONCILIATION_PROBE_TIMEOUT" => (int) $this->probeTimeout,
            "RECONCILIATION_PROBE_RETRIES" => (int) $this->probeRetries,
            "RECONCILIATION_ALLOW_PEER_DELETE" => (bool) $this->allowPeerDelete,
            "CLEANUP_ENABLED" => (bool) $this->cleanupEnabled,
            "CLEANUP_EXPIRED_DAYS" => (int) $this->expiredDays,
            "CLEANUP_QUOTA_DAYS" => (int) $this->quotaDays,
            "CLEANUP_INACTIVE_DAYS" => (int) $this->inactiveDays,
            "CLEANUP_PEER_ACTION" => (string) $this->peerAction,
        ];

        try {
            $settings->save($after);
            $settings->applyToConfig();
            $this->loadValues();
            $this->audit("reconciliation.settings.update", $before, $after);
            $this->flash("success", "تنظیمات ذخیره و بلافاصله اعمال شد.");
        } catch (Throwable $e) {
            $this->flash("error", "ذخیره تنظیمات ناموفق بود: " . $e->getMessage());
        }
    }

    public function resetToEnv(): void
    {
        $settings = app(ReconciliationSettings::class);
        $before = $settings->current();

        try {
            $settings->reset();
            $this->loadValues();
            $this->audit("reconciliation.settings.reset", $before, $settings->current());
            $this->flash("success", "تنظیمات پنل حذف شد؛ مقادیر .env دوباره فعال شدند.");
        } catch (Throwable $e) {
            $this->flash("error", "بازگردانی تنظیمات ناموفق بود: " . $e->getMessage());
        }
    }

    public function clearMessage(): void
    {
        $this->message = null;
    }

    public function render()
    {
        return view("livewire.admin.reconciliation-settings", [
            "hasPanelOverrides" => $this->overridden !== [],
        ]);
    }

    private function loadValues(): void
    {
        $settings = app(ReconciliationSettings::class);
        $values = $settings->current();

        $this->enabled = (bool) $values["RECONCILIATION_ENABLED"];
        $this->queue = (string) $values["RECONCILIATION_QUEUE"];
        $this->concurrency = (int) $values["RECONCILIATION_SERVER_CONCURRENCY"];
        $this->probeTimeout = (int) $values["RECONCILIATION_PROBE_TIMEOUT"];
        $this->probeRetries = (int) $values["RECONCILIATION_PROBE_RETRIES"];
        $this->allowPeerDelete = (bool) $values["RECONCILIATION_ALLOW_PEER_DELETE"];
        $this->cleanupEnabled = (bool) $values["CLEANUP_ENABLED"];
        $this->expiredDays = (int) $values["CLEANUP_EXPIRED_DAYS"];
        $this->quotaDays = (int) $values["CLEANUP_QUOTA_DAYS"];
        $this->inactiveDays = (int) $values["CLEANUP_INACTIVE_DAYS"];
        $this->peerAction = (string) $values["CLEANUP_PEER_ACTION"];
        $this->overridden = $settings->overriddenKeys();
    }

    private function flash(string $type, string $message): void
    {
        $this->messageType = $type;
        $this->message = $message;
    }

    private function audit(string $action, array $before, array $after): void
    {
        try {
            AuditLog::create([
                "user_id" => auth()->id(),
                "action" => $action,
                "entity" => "reconciliation_settings",
                "entity_id" => null,
                "old_value" => $before,
                "new_value" => $after,
                "ip" => request()->ip(),
            ]);
        } catch (Throwable) {
            // Settings must still save if audit storage is unavailable.
        }
    }
}

