<?php

namespace App\Dashboard;

use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * The dashboard payload is built with CarbonImmutable (safe date math), but the
 * existing view helpers (morilog/jalali, Jdate, ->ago()) expect mutable
 * Carbon. This converts dates once, at the boundary, instead of sprinkling
 * conversions through every Blade file.
 */
final class PresentDates
{
    public static function apply(mixed $value): mixed
    {
        if ($value instanceof CarbonImmutable) {
            return Carbon::instance($value);
        }

        if ($value instanceof \Illuminate\Support\Collection) {
            return self::apply($value->all());
        }

        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = self::apply($item);
            }
        }

        return $value;
    }
}
