<?php

namespace App\Dashboard;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Morilog\Jalali\Jalalian;
use Throwable;

/**
 * Reporting window used by every dashboard section.
 *
 * A period is always a half-open-free inclusive range of two instants plus a
 * matching previous window of identical duration. Every date dependent number
 * on the dashboard is derived from this single object so charts, KPIs and the
 * action center can never disagree about "what the filter means".
 */
final class Period
{
    public const PRESETS = [
        'today' => 'امروز',
        'yesterday' => 'دیروز',
        'last7' => '۷ روز اخیر',
        'last30' => '۳۰ روز اخیر',
        'this_month' => 'ماه جاری',
        'custom' => 'بازه دلخواه',
    ];

    /** Longest range we bucket daily before switching to weekly buckets. */
    private const MAX_DAILY_BUCKETS = 92;

    public function __construct(
        public readonly string $key,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function normalizeKey(?string $key): string
    {
        return array_key_exists((string) $key, self::PRESETS) ? (string) $key : 'today';
    }

    /**
     * Build a period from a preset key. Invalid custom dates fall back to the
     * last 7 days instead of throwing, so a bad query string can never break
     * the dashboard.
     */
    public static function resolve(?string $key, ?string $customFrom = null, ?string $customTo = null): self
    {
        $key = self::normalizeKey($key);
        $now = CarbonImmutable::now();

        if ($key === 'custom') {
            return self::custom($customFrom, $customTo) ?? self::resolve('last7');
        }

        return match ($key) {
            'yesterday' => new self('yesterday', $now->subDay()->startOfDay(), $now->subDay()->endOfDay()),
            'last7' => new self('last7', $now->subDays(6)->startOfDay(), $now),
            'last30' => new self('last30', $now->subDays(29)->startOfDay(), $now),
            'this_month' => new self('this_month', $now->startOfMonth(), $now),
            default => new self('today', $now->startOfDay(), $now),
        };
    }

    /**
     * Build a whole-day custom range from the panel's Persian calendar inputs.
     * Returns null when the input is empty, unparseable, reversed or absurdly
     * long, so the caller can show a validation message instead of silently
     * reporting different numbers than the dates the user typed.
     */
    public static function custom(?string $from, ?string $to): ?self
    {
        $fromDate = self::parseJalali($from);
        $toDate = self::parseJalali($to);

        if ($fromDate === null || $toDate === null) {
            return null;
        }

        if ($fromDate->greaterThan($toDate)) {
            [$fromDate, $toDate] = [$toDate, $fromDate];
        }

        if ($fromDate->diffInDays($toDate) > 366) {
            return null;
        }

        return new self('custom', $fromDate->startOfDay(), $toDate->endOfDay());
    }

    /** Previous window with exactly the same duration, ending right before this one. */
    public function previous(): self
    {
        $seconds = max(1, $this->from->diffInSeconds($this->to));
        $previousTo = $this->from->subSecond();
        $previousFrom = $previousTo->subSeconds($seconds);

        return new self($this->key, $previousFrom, $previousTo);
    }

    public function granularity(): string
    {
        $days = $this->from->diffInDays($this->to) + 1;

        if ($this->isSingleDay()) {
            return 'hour';
        }

        return $days > self::MAX_DAILY_BUCKETS ? 'week' : 'day';
    }

    public function isSingleDay(): bool
    {
        return $this->from->isSameDay($this->to);
    }

    /** @return array<int, array{start: CarbonImmutable, end: CarbonImmutable, label: string}> */
    public function buckets(): array
    {
        $unit = $this->granularity();
        $step = match ($unit) {
            'hour' => 'addHour',
            'week' => 'addWeek',
            default => 'addDay',
        };

        $cursor = $unit === 'week'
            ? $this->from->startOfWeek(CarbonImmutable::SATURDAY)
            : ($unit === 'hour' ? $this->from->startOfHour() : $this->from->startOfDay());

        $buckets = [];
        $guard = 0;

        while ($cursor->lessThanOrEqualTo($this->to) && $guard < 400) {
            $next = $cursor->{$step}();
            $buckets[] = [
                'start' => $cursor,
                'end' => $next->subSecond(),
                'label' => match ($unit) {
                    'hour' => self::jalali($cursor)->format('H:i'),
                    'week' => self::jalali($cursor)->format('m/d'),
                    default => self::jalali($cursor)->format('m/d'),
                },
            ];
            $cursor = $next;
            $guard++;
        }

        // A range wholly inside one bucket still needs a visible column/point.
        return $buckets ?: [[
            'start' => $this->from,
            'end' => $this->to,
            'label' => self::jalali($this->from)->format('m/d'),
        ]];
    }

    /** morilog only accepts mutable Carbon instances. */
    private static function jalali(CarbonImmutable $date): Jalalian
    {
        return Jalalian::fromCarbon(Carbon::instance($date));
    }

    public function label(): string
    {
        if ($this->key !== 'custom') {
            return self::PRESETS[$this->key] ?? 'امروز';
        }

        $from = self::jalali($this->from)->format('Y/m/d');
        $to = self::jalali($this->to)->format('Y/m/d');

        return $from === $to ? $from : $from . ' تا ' . $to;
    }

    public function previousLabel(): string
    {
        if ($this->key === 'custom') {
            return 'بازه قبل';
        }

        return match ($this->key) {
            'today' => 'دیروز تا همین ساعت',
            'yesterday' => 'دو روز پیش',
            'last7' => '۷ روز قبل از آن',
            'last30' => '۳۰ روز قبل از آن',
            'this_month' => 'بازه مشابه ماه قبل',
            default => 'بازه قبل',
        };
    }

    public function cacheKey(): string
    {
        return $this->key . ':' . $this->from->format('YmdHis') . '-' . $this->to->format('YmdHis');
    }

    public function jalaliFrom(): string
    {
        return self::jalali($this->from)->format('Y/m/d');
    }

    public function jalaliTo(): string
    {
        return self::jalali($this->to)->format('Y/m/d');
    }

    /**
     * Custom ranges are typed in the panel's Persian calendar; a plain
     * Gregorian Y-m-d value is accepted too so links remain usable.
     */
    private static function parseJalali(?string $value): ?CarbonImmutable
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        // Accept Persian and Arabic-Indic digits typed by the operator.
        $value = str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $value
        );

        $value = str_replace(['-', '.'], '/', $value);

        try {
            if (preg_match('/^\d{4}\/\d{1,2}\/\d{1,2}$/', $value)) {
                return CarbonImmutable::instance(
                    Jalalian::fromFormat('Y/m/d', $value)->toCarbon()
                );
            }
        } catch (Throwable) {
            // fall through to the Gregorian parser
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}