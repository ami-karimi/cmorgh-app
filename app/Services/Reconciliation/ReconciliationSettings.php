<?php

namespace App\Services\Reconciliation;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Runtime settings for the reconciliation module.
 *
 * Values saved from the admin panel live in the existing settings table and
 * override the matching .env values. The .env values remain the fallback, so
 * an existing deployment keeps working without visiting the panel.
 */
class ReconciliationSettings
{
    public const GROUP = "reconciliation";

    private array $defaults = [];

    private const MAP = [
        "RECONCILIATION_ENABLED" => ["reconciliation.enabled", "bool"],
        "RECONCILIATION_QUEUE" => ["reconciliation.queue", "string"],
        "RECONCILIATION_SERVER_CONCURRENCY" => ["reconciliation.concurrency.servers", "int"],
        "RECONCILIATION_PROBE_TIMEOUT" => ["reconciliation.probe.timeout_seconds", "int"],
        "RECONCILIATION_PROBE_RETRIES" => ["reconciliation.probe.retries", "int"],
        "RECONCILIATION_ALLOW_PEER_DELETE" => ["reconciliation.action.allow_server_peer_delete", "bool"],
        "CLEANUP_ENABLED" => ["reconciliation.cleanup.enabled", "bool"],
        "CLEANUP_EXPIRED_DAYS" => ["reconciliation.cleanup.thresholds.expired_days", "int"],
        "CLEANUP_QUOTA_DAYS" => ["reconciliation.cleanup.thresholds.quota_days", "int"],
        "CLEANUP_INACTIVE_DAYS" => ["reconciliation.cleanup.thresholds.inactive_days", "int"],
        "CLEANUP_PEER_ACTION" => ["reconciliation.cleanup.peer_action", "string"],
    ];

    public function __construct()
    {
        foreach (self::MAP as $key => [$configKey]) {
            $this->defaults[$key] = config($configKey);
        }
    }

    public function current(): array
    {
        $out = [];
        foreach (self::MAP as $key => [$configKey, $type]) {
            $out[$key] = $this->read($key, $this->default($key));
        }

        return $out;
    }

    public function defaults(): array
    {
        $out = [];
        foreach (array_keys(self::MAP) as $key) {
            $out[$key] = $this->default($key);
        }

        return $out;
    }

    /** Apply only values explicitly saved in the panel; otherwise env/config wins. */
    public function applyToConfig(): void
    {
        if (! $this->settingsTableExists()) {
            return;
        }

        foreach (self::MAP as $key => [$configKey, $type]) {
            $raw = Setting::get($key, null);
            if ($raw === null || $raw === "") {
                continue;
            }

            config()->set($configKey, $this->cast($raw, $type, config($configKey)));
        }
    }

    /** Restore the .env/config defaults in the current process. */
    public function applyDefaultsToConfig(): void
    {
        foreach (self::MAP as $key => [$configKey, $type]) {
            config()->set($configKey, $this->default($key));
        }
    }

    public function save(array $values): void
    {
        foreach (self::MAP as $key => [$configKey, $type]) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $value = $this->stringify($values[$key], $type);
            Setting::set($key, $value, self::GROUP, "private");
        }
    }

    public function reset(): void
    {
        if ($this->settingsTableExists()) {
            Setting::where("group", self::GROUP)
                ->whereIn("key", array_keys(self::MAP))
                ->delete();
        }

        foreach (array_keys(self::MAP) as $key) {
            Cache::forget("site_setting_" . $key);
        }

        $this->applyDefaultsToConfig();
    }

    public function overriddenKeys(): array
    {
        if (! $this->settingsTableExists()) {
            return [];
        }

        return Setting::where("group", self::GROUP)
            ->whereIn("key", array_keys(self::MAP))
            ->pluck("key")
            ->all();
    }

    private function read(string $key, mixed $default): mixed
    {
        if (! $this->settingsTableExists()) {
            return $default;
        }

        $raw = Setting::get($key, null);
        if ($raw === null || $raw === "") {
            return $default;
        }

        return $this->cast($raw, self::MAP[$key][1], $default);
    }

    private function default(string $key): mixed
    {
        return $this->defaults[$key] ?? null;
    }

    private function cast(mixed $raw, string $type, mixed $fallback): mixed
    {
        return match ($type) {
            "bool" => filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $fallback,
            "int" => is_numeric($raw) ? (int) $raw : $fallback,
            default => (string) $raw,
        };
    }

    private function stringify(mixed $value, string $type): string
    {
        return match ($type) {
            "bool" => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? "1" : "0",
            "int" => (string) (int) $value,
            default => trim((string) $value),
        };
    }

    private function settingsTableExists(): bool
    {
        try {
            return Schema::hasTable("settings");
        } catch (\Throwable) {
            return false;
        }
    }
}

