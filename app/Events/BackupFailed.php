<?php

namespace App\Events;

use App\Models\Backup;

class BackupFailed
{
    public function __construct(
        public readonly Backup $backup,
        public readonly ?string $error = null,
    ) {}
}
