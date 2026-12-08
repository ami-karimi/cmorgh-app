<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Master switch
    |--------------------------------------------------------------------------
    | Even when this is true, nothing is sent until a bot token and at least
    | one active recipient exist. The admin panel can disable individual
    | event types on top of this switch.
    */
    'enabled' => (bool) env('TELEGRAM_NOTIFICATIONS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Notification bot credentials
    |--------------------------------------------------------------------------
    | The admin panel stores an encrypted token in telegram_bot_settings.
    | When that value is empty these environment values are used as a
    | fallback, which keeps existing installations working without a
    | second bot. A dedicated bot is recommended for production.
    */
    'token' => env('TELEGRAM_NOTIFICATION_BOT_TOKEN') ?: env('TELEGRAM_TOKEN'),

    'api_url' => env('TELEGRAM_NOTIFICATION_API_URL') ?: env('TELEGRAM_API_URL') ?: 'https://tg-proxy-lime.vercel.app',

    /*
    |--------------------------------------------------------------------------
    | Queue and delivery
    |--------------------------------------------------------------------------
    | Sending is always queued. The default queue is used so an existing
    | `php artisan queue:work` process keeps delivering notifications; set
    | TELEGRAM_NOTIFICATION_QUEUE only when a dedicated worker exists.
    */
    'queue' => env('TELEGRAM_NOTIFICATION_QUEUE') ?: 'default',

    'tries' => 4,

    // Seconds to wait before retry 1, 2 and 3.
    'backoff' => [30, 120, 600],

    'timeout' => (int) env('TELEGRAM_NOTIFICATION_TIMEOUT', 10),
    'connect_timeout' => (int) env('TELEGRAM_NOTIFICATION_CONNECT_TIMEOUT', 5),

    // Telegram rejects messages longer than 4096 characters.
    'max_length' => 4000,

    // Delivery logs are kept long enough to audit retries and duplicates.
    'log_retention_days' => (int) env('TELEGRAM_NOTIFICATION_LOG_RETENTION_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Backup file delivery
    |--------------------------------------------------------------------------
    | After each backup, the generated file may be sent to the same bot as a
    | document. This is a second, independent channel: the primary upload is
    | never repeated because Telegram failed, and a failed Telegram delivery
    | never marks the backup itself as failed.
    |
    | The standard Bot API accepts documents up to 50 MB, so the default cap
    | leaves headroom for multipart overhead. When TELEGRAM_BACKUP_API is a
    | self-hosted Bot API server the cap can be raised (up to 2000 MB).
    */
    'backup_enabled' => (bool) env('TELEGRAM_BACKUP_ENABLED', true),

    // Long transfers must not block the short notification queue.
    'backup_queue' => env('TELEGRAM_BACKUP_QUEUE') ?: 'backups',

    'backup_tries' => max(1, (int) env('TELEGRAM_BACKUP_TRIES', 3)),

    // Seconds to wait before retry 1 and 2.
    'backup_backoff' => [60, 300, 900],

    // Hard cap enforced before any byte is uploaded to Telegram.
    'backup_max_size_mb' => (int) env('TELEGRAM_BACKUP_MAX_SIZE_MB', 45),

    'backup_timeout' => (int) env('TELEGRAM_BACKUP_TIMEOUT', 600),
    'backup_connect_timeout' => (int) env('TELEGRAM_BACKUP_CONNECT_TIMEOUT', 10),

    // Telegram captions are limited to 1024 characters.
    'backup_caption_length' => 1000,

    // Staged copies are deleted after the delivery; keep them this long so a
    // failed delivery can still be retried manually from the admin panel.
    'backup_staging_ttl_hours' => max(1, (int) env('TELEGRAM_BACKUP_STAGING_TTL_HOURS', 24)),

];
