<?php

namespace Tests\Unit;

use App\Services\Accounting\TaxCalculationService;
use App\Support\DecimalAmount;
use PHPUnit\Framework\TestCase;

class TaxCalculationServiceTest extends TestCase
{
    public function test_exclusive_percentage_tax_uses_decimal_safe_half_up_calculation(): void
    {
        $result = (new TaxCalculationService())->calculate('100.0000', '11.000000', 'exclusive');

        $this->assertSame('100.0000', $result['taxable_base']);
        $this->assertSame('11.0000', $result['tax_amount']);
        $this->assertSame('111.0000', $result['gross_amount']);
        $this->assertSame('half_up', $result['rounding_mode']);
    }

    public function test_inclusive_percentage_tax_extracts_tax_from_gross_amount(): void
    {
        $result = (new TaxCalculationService())->calculate('111.0000', '11.000000', 'inclusive');

        $this->assertSame('100.0000', $result['taxable_base']);
        $this->assertSame('11.0000', $result['tax_amount']);
        $this->assertSame('111.0000', $result['gross_amount']);
    }

    public function test_percentage_calculation_rounds_half_up_to_four_decimal_places(): void
    {
        $this->assertSame('0.0001', DecimalAmount::percentageAmount('0.0001', '50.000000'));
        $this->assertSame('0.0000', DecimalAmount::percentageAmount('0.0001', '49.000000'));
    }

    public function test_zero_rate_is_supported_without_creating_a_default_tax_rule(): void
    {
        $result = (new TaxCalculationService())->calculate('25.0000', '0.000000', 'exclusive');

        $this->assertSame('0.0000', $result['tax_amount']);
        $this->assertSame('25.0000', $result['gross_amount']);
    }

    public function test_unsupported_price_mode_is_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        (new TaxCalculationService())->calculate('100.0000', '11.000000', 'mixed');
    }
}
