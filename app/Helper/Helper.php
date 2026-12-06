<?php

use App\Models\Setting;

if (! function_exists('setting')) {

    function setting($key, $default = null) {
        return Setting::get($key, $default);
    }
}
if (! function_exists("recon_bytes")) {
    function recon_bytes($bytes, int $precision = 1): string
    {
        $bytes = (int) $bytes;
        if ($bytes <= 0) {
            return "0 B";
        }
        $units = ["B", "KB", "MB", "GB", "TB"];
        $power = (int) min(count($units) - 1, floor(log($bytes, 1024)));
        $value = $bytes / (1024 ** $power);

        return round($value, $precision) . " " . $units[$power];
    }
}

if (! function_exists("recon_jalali")) {
    function recon_jalali($date, string $format = "Y/m/d H:i"): string
    {
        if (! $date) {
            return "—";
        }
        try {
            return \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($date))->format($format);
        } catch (\Throwable) {
            return "—";
        }
    }
}
