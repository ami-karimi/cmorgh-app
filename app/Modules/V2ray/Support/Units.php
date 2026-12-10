<?php

namespace App\Modules\V2ray\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Unit conversions between the Arta panel (GB) and 3x-ui (bytes / unix ms).
 * Keeping them in one place avoids the three-unit confusion of the API:
 * totalGB = bytes, expiryTime = ms, Subscription-Userinfo expire = seconds.
 */
final class Units
{
    public const BYTES_PER_GB = 1073741824;

    public static function gbToBytes(int|float $gb): int
    {
        if ($gb <= 0) {
            return 0;
        }

        return (int) round($gb * self::BYTES_PER_GB);
    }

    public static function bytesToGb(int $bytes): float
    {
        return round($bytes / self::BYTES_PER_GB, 2);
    }

    /** 3x-ui expects unix milliseconds; 0 means "never". */
    public static function expiryMs(?CarbonInterface $at): int
    {
        return $at === null ? 0 : $at->getTimestamp() * 1000;
    }

    public static function expiryFromMs(int $ms): ?Carbon
    {
        return $ms > 0 ? Carbon::createFromTimestampMs($ms) : null;
    }

    public static function formatBytes(int $bytes, int $precision = 2): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = min((int) floor(log($bytes, 1024)), count($units) - 1);
        $value = $bytes / (1024 ** $pow);

        return round($value, $precision) . ' ' . $units[$pow];
    }

    public static function nonNegative(int $value): int
    {
        return max(0, $value);
    }
}
