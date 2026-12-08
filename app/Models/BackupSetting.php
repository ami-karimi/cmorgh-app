<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupSetting extends Model
{
    protected $fillable = [
        'enabled',
        'mikrotik_enabled',
        'database_enabled',
        'schedule',
        'run_at',
        'retention_days',
        'encrypt_files',
        'notify_on_failure',
        'notify_on_success',

        'telegram_backup_types',
        'telegram_backup_max_size_mb',
        'telegram_backup_notify_status',

        'storage_driver',
        'storage_host',
        'storage_port',
        'storage_username',
        'storage_password',
        'storage_private_key',
        'storage_root',
        'storage_folder_root',
        'storage_timeout',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'mikrotik_enabled' => 'boolean',
        'database_enabled' => 'boolean',
        'encrypt_files' => 'boolean',
        'notify_on_failure' => 'boolean',
        'notify_on_success' => 'boolean',
        'telegram_backup_types' => 'array',
        'telegram_backup_max_size_mb' => 'integer',
        'telegram_backup_notify_status' => 'boolean',
        'storage_port' => 'integer',
        'storage_timeout' => 'integer',
        'storage_password' => 'encrypted',
        'storage_private_key' => 'encrypted',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate(
            ['id' => 1],
            [
                'enabled' => true,
                'mikrotik_enabled' => true,
                'database_enabled' => true,
                'run_at' => '03:00',
                'retention_days' => 30,
                'encrypt_files' => true,
                'telegram_backup_max_size_mb' => (int) config('telegram-notifications.backup_max_size_mb', 45),
                'telegram_backup_notify_status' => true,
                'storage_driver' => 'sftp',
                'storage_port' => 22,
                'storage_timeout' => 120,
            ]
        );
    }
}
