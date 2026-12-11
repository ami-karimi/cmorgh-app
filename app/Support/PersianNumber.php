<?php

namespace App\Support;

final class PersianNumber
{
    private const DIGITS = ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'];

    public static function digits(int|string|float|null $value): string
    {
        return strtr((string) $value, self::DIGITS);
    }

    public static function format(int|float|null $value, int $decimals = 0): string
    {
        return self::digits(number_format((float) ($value ?? 0), $decimals));
    }

    public static function percent(int|float|null $value): string
    {
        return self::digits(number_format((float) ($value ?? 0), 1)) . '٪';
    }
}
