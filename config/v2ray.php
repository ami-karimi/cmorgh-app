<?php

return [
    // Timeouts (seconds). The panel is a control plane, not a hot path.
    'connect_timeout' => env('XUI_CONNECT_TIMEOUT', 3),
    'timeout' => env('XUI_TIMEOUT', 8),

    // GET retries only: POSTs are never retried automatically (idempotency is
    // handled by the caller through request tokens / email+subId).
    'get_retries' => env('XUI_GET_RETRIES', 2),
    'retry_sleep_ms' => env('XUI_RETRY_SLEEP_MS', 250),

    'session_cache_ttl' => env('XUI_SESSION_TTL', 1500),
    'log_channel' => env('XUI_LOG_CHANNEL', 'stack'),

    // Polling intervals in minutes.
    'poll_minutes' => env('XUI_POLL_MINUTES', 2),
    'sync_minutes' => env('XUI_SYNC_MINUTES', 5),

    // Absolute public base URL, e.g. https://panel.example.com. When empty, production
    // subscription links are generated with the https scheme.
    'public_base_url' => env('XUI_PUBLIC_BASE_URL', ''),

    // Public subscription endpoint.
    'subscription_path' => env('XUI_SUBSCRIPTION_PATH', 'sub'),
    'subscription_cache_seconds' => env('XUI_SUB_CACHE_SECONDS', 60),
    // How often a subscription refresh may hit the panel for fresh counters.
    'subscription_refresh_seconds' => env('XUI_SUB_REFRESH_SECONDS', 30),
    'profile_update_interval' => env('XUI_PROFILE_UPDATE_INTERVAL', 12),

    // Telegram bot / V2Ray sales add-ons.
    'extra_traffic_price_per_gb' => (int) env('V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB', 0),
    'near_expiry_days' => (int) env('V2RAY_NEAR_EXPIRY_DAYS', 3),
    'low_volume_ratio' => (float) env('V2RAY_LOW_VOLUME_RATIO', 0.1),
    'bot_per_page' => (int) env('V2RAY_BOT_PER_PAGE', 6),
];