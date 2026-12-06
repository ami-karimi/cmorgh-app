<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class AttachmentPath
{
    /**
     * Resolve a DB attachment value to an absolute path on the public disk.
     * Supports both web uploads ("attachments/financial/x.jpg") and
     * legacy bot uploads ("/financial/x.jpg").
     */
    public static function diskPath(?string $path): ?string
    {
        $path = ltrim((string) $path, '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        if (! str_starts_with($path, 'attachments/')) {
            $path = 'attachments/' . $path;
        }

        return Storage::disk('public')->path($path);
    }
}
