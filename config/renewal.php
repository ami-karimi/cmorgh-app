<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Expiration policy
    |--------------------------------------------------------------------------
    |
    | Remaining time is carried into a normal renewal up to this cap. The value
    | is deliberately a single backend constant so every panel calculates the
    | same expiration date.
    |
    */
    'rollover_minutes' => (int) env('RENEWAL_ROLLOVER_MINUTES', 3 * 24 * 60),

    /*
    |--------------------------------------------------------------------------
    | Migration permissions
    |--------------------------------------------------------------------------
    |
    | Service-type changes are never bundled into a normal renewal. An actor
    | must be allowed to migrate and must explicitly confirm the operation.
    |
    */
    'allow_customer_migration' => (bool) env('RENEWAL_ALLOW_CUSTOMER_MIGRATION', true),
    'allow_reseller_migration' => (bool) env('RENEWAL_ALLOW_RESELLER_MIGRATION', true),

    'migration_fee' => (int) env('RENEWAL_MIGRATION_FEE', 0),

    'protocols' => [
        'wireguard' => 'WireGuard',
        'l2tp_cisco' => 'L2TP',
        'openvpn' => 'OpenVPN',
        'v2ray' => 'V2Ray',
    ],
];
