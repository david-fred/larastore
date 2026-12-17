<?php

namespace Tests\Unit;

use App\Domains\Payments\Support\SplitPayout;
use PHPUnit\Framework\TestCase;

class SplitPayoutTest extends TestCase
{
    public function test_commission_rounds_half_up_in_cents(): void
    {
        $this->assertSame(2889, SplitPayout::commission(28894, 1000));
        $this->assertSame(101, SplitPayout::commission(1005, 1000));
        $this->assertSame(0, SplitPayout::commission(0, 1000));
    }

    public function test_reversal_share_is_proportional_and_exact_at_the_end(): void
    {
        $this->assertSame(3000, SplitPayout::share(9000, 5000, 15000));
        $this->assertSame(9000, SplitPayout::share(9000, 15000, 15000));
        $this->assertSame(0, SplitPayout::share(9000, 0, 15000));
        $this->assertSame(0, SplitPayout::share(9000, 100, 0));
    }
}
