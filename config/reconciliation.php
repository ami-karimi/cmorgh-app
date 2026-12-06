<?php

return [
    /* Master switch for scheduled detection. Manual runs stay available. */
    "enabled" => env("RECONCILIATION_ENABLED", true),

    /* Protocols that expose an inventory provider. Add new providers here. */
    "protocols" => ["wireguard"],

    "wireguard" => [
        "interface" => env("RECONCILIATION_WG_INTERFACE", "ROS_WG_USERS"),
    ],

    "queue" => env("RECONCILIATION_QUEUE", "default"),

    /* Per-server probe limits. Keep these low to protect RouterOS. */
    "probe" => [
        "timeout_seconds" => (int) env("RECONCILIATION_PROBE_TIMEOUT", 8),
        "retries" => (int) env("RECONCILIATION_PROBE_RETRIES", 1),
        "retry_delay_ms" => (int) env("RECONCILIATION_PROBE_RETRY_DELAY", 600),
    ],

    /* At most this many server jobs run in parallel on the queue. */
    "concurrency" => [
        "servers" => (int) env("RECONCILIATION_SERVER_CONCURRENCY", 3),
    ],

    "job" => [
        "timeout" => (int) env("RECONCILIATION_JOB_TIMEOUT", 900),
        "tries" => 1,
    ],

    /* A run stuck this long can be marked failed by the operator. */
    "stale_run_minutes" => 30,

    "usage" => [
        "tolerance_bytes" => 10 * 1024 * 1024,
        "tolerance_percent" => 2.0,
    ],

    "cleanup" => [
        "enabled" => env("RECONCILIATION_CLEANUP_ENABLED", true),
        "thresholds" => [
            "expired_days" => (int) env("CLEANUP_EXPIRED_DAYS", 30),
            "quota_days" => (int) env("CLEANUP_QUOTA_DAYS", 30),
            "inactive_days" => (int) env("CLEANUP_INACTIVE_DAYS", 30),
        ],
        /* WireGuard only in v1; the evaluator is protocol-aware. */
        "protocols" => ["wireguard"],
        "peer_action" => env("CLEANUP_PEER_ACTION", "delete"), // delete|disable
        "archive_records" => true,
        "allow_physical_delete" => false,
        "chunk_size" => 200,
    ],

    "action" => [
        "lock_seconds" => 90,
        "allow_server_peer_delete" => env("RECONCILIATION_ALLOW_PEER_DELETE", true),
        "require_typed_confirmation" => env("RECONCILIATION_TYPED_CONFIRM", false),
    ],

    /* Empty mapping for a manager means "all servers" (current role model). */
    "server_access" => [
        "manager_restricted_when_mapped" => true,
    ],
];

