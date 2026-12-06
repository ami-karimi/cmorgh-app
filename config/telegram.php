<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Public panel URL
    |--------------------------------------------------------------------------
    | Telegram one-click links must point at a host reachable from the
    | administrator's phone. APP_URL is often http://localhost on a dev
    | machine, so production should set TELEGRAM_PANEL_URL explicitly.
    */
    'panel_url' => env('TELEGRAM_PANEL_URL') ?: env('APP_URL', 'http://localhost'),

];
