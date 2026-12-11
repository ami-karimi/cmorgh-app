<?php

namespace App\Services\Announcements;

use App\Models\AnnouncementMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Stores announcement images as compressed WebP (with a JPEG fallback) and
 * generates a small thumbnail for list/card surfaces. No external image
 * package is required: GD is available on the production PHP build.
 */
final class AnnouncementImageService
{
    public function storeUploadedFile(UploadedFile $file, ?int $userId, ?string $alt = null): AnnouncementMedia
    {
        $config = (array) config('announcements.media', []);
        $maxBytes = (int) ($config['max_bytes'] ?? 6 * 1024 * 1024);

        if (! $file->isValid() || $file->getSize() > $maxBytes) {
            throw new RuntimeException('حجم تصویر بیش از حد مجاز است.');
        }

        $mime = (string) $file->getMimeType();
        if (! in_array($mime, (array) ($config['mimes'] ?? []), true)) {
            throw new RuntimeException('فقط تصویر JPG، PNG یا WebP مجاز است.');
        }

        $bytes = (string) file_get_contents($file->getRealPath());

        return $this->storeBinary($bytes, $file->getClientOriginalName(), $userId, $alt);
    }

    public function storeBase64(string $dataUrl, ?int $userId, ?string $alt = null): AnnouncementMedia
    {
        if (! preg_match('#^data:image/(png|jpeg|jpg|webp);base64,([A-Za-z0-9+/=\s]+)$#', trim($dataUrl), $matches)) {
            throw new RuntimeException('داده تصویر معتبر نیست.');
        }

        $bytes = base64_decode(preg_replace('/\s+/', '', $matches[2]), true);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('داده تصویر معتبر نیست.');
        }

        if (strlen($bytes) > (int) config('announcements.media.max_bytes', 6291456)) {
            throw new RuntimeException('حجم تصویر بیش از حد مجاز است.');
        }

        return $this->storeBinary($bytes, 'cropped-' . time() . '.webp', $userId, $alt);
    }

    public function delete(?AnnouncementMedia $media): void
    {
        if (! $media) {
            return;
        }

        $disk = Storage::disk((string) config('announcements.media.disk', 'public'));

        foreach (array_filter([$media->path, $media->thumb_path]) as $path) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }

        $media->delete();
    }

    private function storeBinary(string $bytes, string $originalName, ?int $userId, ?string $alt): AnnouncementMedia
    {
        if (! extension_loaded('gd')) {
            throw new RuntimeException('پردازش تصویر روی این سرور فعال نیست.');
        }

        $info = @getimagesizefromstring($bytes);
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('فایل انتخاب‌شده یک تصویر معتبر نیست.');
        }

        $source = @imagecreatefromstring($bytes);
        if (! $source) {
            throw new RuntimeException('خواندن تصویر ممکن نشد.');
        }

        $source = $this->orient($source, $bytes);

        $width = imagesx($source);
        $height = imagesy($source);
        $maxWidth = (int) config('announcements.media.max_width', 1920);

        if ($width > $maxWidth) {
            $newWidth = $maxWidth;
            $newHeight = (int) max(1, round($height * ($maxWidth / $width)));
            $resized = $this->resize($source, $newWidth, $newHeight);
            if ($resized) {
                $source = $resized;
                $width = $newWidth;
                $height = $newHeight;
            }
        }

        [$encoded, $extension, $mime] = $this->encode($source);

        $thumbWidth = min((int) config('announcements.media.thumb_width', 520), $width);
        $thumbHeight = (int) max(1, round($height * ($thumbWidth / max(1, $width))));
        $thumb = $this->resize($source, $thumbWidth, $thumbHeight);
        [$thumbEncoded] = $thumb ? $this->encode($thumb) : [$encoded, $extension, $mime];

        $directory = trim((string) config('announcements.media.directory', 'announcements'), '/') . '/' . now()->format('Y/m');
        $name = Str::uuid()->toString();
        $path = $directory . '/' . $name . '.' . $extension;
        $thumbPath = $directory . '/' . $name . '_thumb.' . $extension;
        $disk = Storage::disk((string) config('announcements.media.disk', 'public'));

        if (! $disk->put($path, $encoded) || ! $disk->put($thumbPath, $thumbEncoded)) {
            throw new RuntimeException('ذخیره تصویر ممکن نشد.');
        }

        return AnnouncementMedia::create([
            'path' => $path,
            'thumb_path' => $thumbPath,
            'original_name' => mb_substr($originalName, 0, 250),
            'mime' => $mime,
            'size_bytes' => strlen($encoded),
            'width' => $width,
            'height' => $height,
            'alt' => $alt ? mb_substr($alt, 0, 250) : null,
            'created_by' => $userId,
        ]);
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function encode(\GdImage $image): array
    {
        $quality = (int) config('announcements.media.quality', 82);

        ob_start();
        $ok = function_exists('imagewebp') && imagewebp($image, null, $quality);
        $encoded = (string) ob_get_clean();

        if ($ok && $encoded !== '') {
            return [$encoded, 'webp', 'image/webp'];
        }

        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagealphablending($canvas, true);
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($canvas, null, max(60, $quality));
        $encoded = (string) ob_get_clean();
        imagedestroy($canvas);

        return [$encoded, 'jpg', 'image/jpeg'];
    }

    private function resize(\GdImage $source, int $width, int $height): ?\GdImage
    {
        $target = imagecreatetruecolor(max(1, $width), max(1, $height));
        imagealphablending($target, false);
        imagesavealpha($target, true);
        $transparent = imagecolorallocatealpha($target, 0, 0, 0, 127);
        imagefill($target, 0, 0, $transparent);
        imagealphablending($target, true);

        if (! imagecopyresampled($target, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source))) {
            imagedestroy($target);
            return null;
        }

        return $target;
    }

    private function orient(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
        $orientation = (int) ($exif['Orientation'] ?? 1);

        return match ($orientation) {
            3 => imagerotate($image, 180, 0) ?: $image,
            6 => imagerotate($image, -90, 0) ?: $image,
            8 => imagerotate($image, 90, 0) ?: $image,
            default => $image,
        };
    }
}
