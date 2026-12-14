<?php

namespace Tests\Unit;

use App\Support\DecimalAmount;
use PHPUnit\Framework\TestCase;

class DecimalAmountConversionTest extends TestCase
{
    public function test_it_converts_foreign_currency_to_idr_using_decimal_arithmetic(): void
    {
        $this->assertSame('156250.0000', DecimalAmount::convertAmount('10.0000', '15625.00000000'));
    }

    public function test_it_rounds_converted_amount_half_up_to_four_decimal_places(): void
    {
        $this->assertSame('1.2346', DecimalAmount::convertAmount('1.0000', '1.23455000'));
    }
}
