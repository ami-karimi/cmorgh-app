<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Bulk operation execution
    |--------------------------------------------------------------------------
    |
    | Batches up to this size run inside the request so a "delete one account"
    | or a small enable/disable is immediate even when no queue worker is
    | running. Larger batches are pushed to the queue (database driver in this
    | deployment) and processed by `php artisan queue:work`.
    |
    | Set it to 0 to always queue (useful in tests or on busy panels).
    |
    */
    'bulk_sync_limit' => (int) env('ACCOUNT_BULK_SYNC_LIMIT', 25),
];
