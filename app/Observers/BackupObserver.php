<?php

namespace App\Observers;

use App\Events\BackupFailed;
use App\Models\Backup;

class BackupObserver
{
    public function updated(Backup $backup): void
    {
        if (! $backup->wasChanged('status') || $backup->status !== 'failed') {
            return;
        }

        event(new BackupFailed($backup, $backup->error_message));
    }
}
