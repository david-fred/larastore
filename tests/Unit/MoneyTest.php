<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_dollars_become_exact_cents(): void
    {
        $this->assertSame(28894, Money::toCents('288.94'));
        $this->assertSame(28894, Money::toCents(288.94));
        $this->assertSame(0, Money::toCents(null));
    }

    public function test_cents_become_exact_display_strings(): void
    {
        $this->assertSame('288.94', Money::toDecimal(28894));
        $this->assertSame('0.05', Money::toDecimal(5));
        $this->assertSame('-1.00', Money::toDecimal(-100));
        $this->assertSame('$288.94', Money::format(28894));
    }

    public function test_totals_stay_exact_where_floats_drift(): void
    {
        // Floats: 19.99 * 3 can be 59.970000000000006. Cents give exactly 5997.
        $this->assertSame(5997, Money::toCents(19.99) * 3);
    }
}
