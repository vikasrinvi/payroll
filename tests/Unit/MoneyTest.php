<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_amounts_use_indian_grouping_without_currency_prefix(): void
    {
        $this->assertSame('0.00', Money::format(0));
        $this->assertSame('999.50', Money::format(999.5));
        $this->assertSame('1,000.00', Money::format(1000));
        $this->assertSame('12,34,567.89', Money::format(1234567.891));
        $this->assertSame('1,23,45,678.00', Money::format(12345678));
        $this->assertSame('-15,000.00', Money::format(-15000));
        $this->assertSame('0.00', Money::format(-0.001));
        $this->assertSame('42', Money::format(42, 0));
    }
}
