<?php

namespace Tests\Unit\V2ray;

use App\Modules\V2ray\Support\Units;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class UnitsTest extends TestCase
{
    public function test_gb_to_bytes_uses_binary_gigabytes(): void
    {
        $this->assertSame(1073741824, Units::gbToBytes(1));
        $this->assertSame(5368709120, Units::gbToBytes(5));
        $this->assertSame(0, Units::gbToBytes(0));
    }

    public function test_bytes_to_gb_rounds_to_two_decimals(): void
    {
        $this->assertSame(1.5, Units::bytesToGb(1610612736));
        $this->assertSame(0.5, Units::bytesToGb(1073741824 / 2));
    }

    public function test_expiry_uses_milliseconds_and_zero_means_never(): void
    {
        $this->assertSame(0, Units::expiryMs(null));

        $at = Carbon::create(2027, 1, 1, 0, 0, 0, 'UTC');
        $this->assertSame(1798761600000, Units::expiryMs($at));
        $this->assertSame('2027-01-01 00:00:00', Units::expiryFromMs(1798761600000)?->utc()->toDateTimeString());
    }

    public function test_format_and_clamp(): void
    {
        $this->assertSame('0 B', Units::formatBytes(0));
        $this->assertSame('1 GB', Units::formatBytes(1073741824));
        $this->assertSame(0, Units::nonNegative(-5));
    }
}
