<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_formats_integer_cents_without_floats(): void
    {
        $this->assertSame('MYR 0.00', Money::format(0, 'MYR'));
        $this->assertSame('MYR 0.05', Money::format(5, 'MYR'));
        $this->assertSame('MYR 45.00', Money::format(4500, 'MYR'));
        $this->assertSame('MYR 1,234.56', Money::format(123456, 'MYR'));
        $this->assertSame('-MYR 13.50', Money::format(-1350, 'MYR'));
        $this->assertSame('—', Money::format(null, 'MYR'));
    }

    public function test_parses_decimal_strings_to_exact_integer_cents(): void
    {
        $this->assertSame(0, Money::decimalToCents('0'));
        $this->assertSame(4500, Money::decimalToCents('45'));
        $this->assertSame(4550, Money::decimalToCents('45.5'));
        $this->assertSame(4550, Money::decimalToCents('45.50'));
        $this->assertSame(123456, Money::decimalToCents('1,234.56'));
        $this->assertSame(-350, Money::decimalToCents('-3.50'));
    }

    public function test_rejects_invalid_decimal_strings(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::decimalToCents('12.345');
    }

    public function test_formats_basis_points(): void
    {
        $this->assertSame('0.00%', Money::formatBps(0));
        $this->assertSame('6.00%', Money::formatBps(600));
        $this->assertSame('8.25%', Money::formatBps(825));
        $this->assertSame('Default', Money::formatBps(null));
    }
}
