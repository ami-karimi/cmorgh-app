<?php

/*
|--------------------------------------------------------------------------
| Smart dashboard thresholds
|--------------------------------------------------------------------------
|
| Every number that decides whether a dashboard row is "normal", "warning"
| or "critical" lives here so operations can tune it without code changes.
| Values are intentionally conservative and based on the real order/ticket
| workflow of this application (see app/Services/Dashboard).
|
*/

return [
    // A reseller whose approved wallet balance drops below this amount is
    // flagged as "low balance" (Toman). Mirrors the existing reseller alert.
    'low_balance_threshold' => (int) env('DASHBOARD_LOW_BALANCE', 50000),

    // Accounts expiring within this many days are listed as "expiring soon".
    'expiring_days' => 7,

    // A ticket still waiting for support after this many hours breaches SLA.
    'support_sla_hours' => 24,

    // A paid order that has not produced an account after this many minutes is
    // considered stuck (the queue normally finishes in seconds).
    'fulfillment_stuck_minutes' => 30,

    // A receipt/bank order that is still pending after this many hours needs a
    // human decision.
    'pending_order_hours' => 12,

    // A RADIUS/accounting row is "online" only if it was refreshed recently.
    'session_online_minutes' => 10,

    // If the newest RADIUS accounting timestamp is older than this, the online
    // counters are shown as stale instead of pretending to be live.
    'session_fresh_hours' => 6,

    // Live RouterOS monitoring of NAS nodes (CPU/RAM/disk). Disabled in tests
    // and can be switched off in environments without API access.
    'server_monitoring' => (bool) env('DASHBOARD_SERVER_MONITORING', true),
    'server_monitor_timeout' => (int) env('DASHBOARD_SERVER_TIMEOUT', 3),
    'server_monitor_ttl' => (int) env('DASHBOARD_SERVER_TTL', 180),

    // Dashboard payload cache (seconds). Observers bump a version key on every
    // relevant write, so this TTL is only a safety net.
    'cache_ttl' => 60,

    // Minimum seconds between two cache version bumps in one process. Keeps a
    // bulk import from writing the cache once per row.
    'cache_bump_throttle' => (float) env('DASHBOARD_CACHE_THROTTLE', 2),

    // How many rows each compact dashboard list renders.
    'list_limit' => 6,
    'activity_limit' => 12,
];
