<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Services\Backup\BackupEncryptionService;
use App\Services\Backup\BackupStorageService;

class BackupDownloadController extends Controller
{
    public function __invoke(Backup $backup, BackupStorageService $storage)
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'manager'], true), 403);
        abort_unless($backup->status === 'success', 404, 'این بکاپ قابل دانلود نیست.');
        abort_unless($storage->exists($backup->path), 404, 'فایل بکاپ پیدا نشد.');

        $downloadName = str_replace('.enc', '', $backup->filename);

        if (! $backup->encrypted) {
            $stream = $storage->disk()->readStream($backup->path);
            abort_if($stream === null, 404, 'خواندن فایل بکاپ ناموفق بود.');

            return response()->streamDownload(
                fn () => fpassthru($stream),
                $downloadName,
                ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']
            );
        }

        $contents = $storage->disk()->get($backup->path);

        abort_if($contents === null, 404, 'خواندن فایل بکاپ ناموفق بود.');

        $contents = app(BackupEncryptionService::class)->decrypt($contents);

        return response()->streamDownload(
            fn () => print($contents),
            $downloadName,
            ['Content-Type' => 'application/octet-stream']
        );
    }
}
