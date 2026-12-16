<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_converts_to_minor_units_with_rounding(): void
    {
        $this->assertSame(1234500, Money::toMinor('1,234.5'));
        $this->assertSame(1235, Money::toMinor('1.2345'));
        $this->assertSame(-75250, Money::toMinor('-75.25'));
        $this->assertSame(12500, Money::toMinor('١٢٫٥'));
        $this->assertSame(0, Money::toMinor(''));
    }

    public function test_sum_has_no_float_drift(): void
    {
        $total = Money::toMinor('0.1') + Money::toMinor('0.2');
        $this->assertSame(Money::toMinor('0.3'), $total);
    }

    public function test_multiplies_by_exchange_rate(): void
    {
        $this->assertSame('732.000', Money::multiply('100', '7.32'));
        $this->assertSame('7255.073', Money::multiply('1000.01', '7.2550')); // 7255.07255 → 7255.073
    }

    public function test_formats_by_currency(): void
    {
        $this->assertSame('1,250.500 د.ل', Money::format('1250.5'));
        $this->assertSame('7,000.00 $', Money::format('7000', 'USD'));
    }
}
