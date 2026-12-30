<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_rupiah_uses_dots_and_puts_the_minus_first(): void
    {
        $this->assertSame('Rp 0', Money::rupiah(null));
        $this->assertSame('Rp 1.234.567', Money::rupiah(1234567));
        $this->assertSame('- Rp 2.500', Money::rupiah(-2500));
    }
}
