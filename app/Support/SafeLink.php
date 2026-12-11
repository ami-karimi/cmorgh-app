<?php

namespace App\Support;

/**
 * Normalizes links that administrators can store and render.
 * Only explicit web protocols, one-slash relative paths, mailto and tel
 * are accepted. javascript:, data:, protocol-relative and control
 * characters are rejected before they ever reach the database.
 */
final class SafeLink
{
    public static function normalize(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return null;
        }

        if (str_starts_with($url, '//') || str_starts_with($url, '\\\\')) {
            return null;
        }

        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
        }

        if (preg_match('#^/[^/]#', $url)) {
            return $url;
        }

        if (preg_match('#^(mailto:[^\s@]+@[^\s@]+|tel:\+?[0-9]{3,20})$#i', $url)) {
            return $url;
        }

        return null;
    }

    /** Only hex colors are accepted for inline campaign theming. */
    public static function color(?string $value, string $fallback): string
    {
        $value = trim((string) $value);

        return preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value) ? $value : $fallback;
    }

    /** @param array<int, mixed> $values @return array<int, string> */
    public static function colors(array $values): array
    {
        $colors = [];
        foreach ($values as $value) {
            $color = self::color(is_string($value) ? $value : null, '');
            if ($color !== '') {
                $colors[] = $color;
            }
        }

        return array_values(array_unique($colors));
    }
}
