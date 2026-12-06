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

];
