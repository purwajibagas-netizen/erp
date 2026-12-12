<?php

namespace Tests\Unit;

use App\Services\Purchasing\PurchaseInvoiceMatchingService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class PurchaseInvoiceMatchingDecimalTest extends TestCase
{
    private function invokePrivate(string $method, array $arguments): mixed
    {
        $service = new PurchaseInvoiceMatchingService();
        $reflection = new ReflectionMethod($service, $method);

        return $reflection->invokeArgs($service, $arguments);
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('bcmath')) {
            $this->markTestSkipped('BCMath is required for exact ERP decimal arithmetic.');
        }
    }

    public function test_decimal_comparison_preserves_six_decimal_quantity_precision(): void
    {
        self::assertSame(0, $this->invokePrivate('decimalCompare', ['1.000001', '1.0000010', 6]));
        self::assertSame(1, $this->invokePrivate('decimalCompare', ['1.000001', '1.000000', 6]));
        self::assertSame(-1, $this->invokePrivate('decimalCompare', ['0.999999', '1.000000', 6]));
    }

    public function test_decimal_subtraction_preserves_six_decimal_quantity_precision(): void
    {
        self::assertSame('0.000001', $this->invokePrivate('decimalSubtract', ['1.000000', '0.999999', 6]));
    }

    public function test_allocated_quantity_aggregation_does_not_use_binary_float_sum(): void
    {
        self::assertSame(
            '1.000002',
            $this->invokePrivate('sumAllocatedQuantity', ['0.333334', '0.333334', '0.333334']),
        );
    }


    public function test_amount_decimal_input_rejects_precision_beyond_four_places(): void
    {
        $this->expectException(\\Illuminate\\Validation\\ValidationException::class);

        $this->invokePrivate('assertDecimalFormat', ['10.00001', 'amount', 4]);
    }

    public function test_decimal_input_rejects_excess_precision(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->invokePrivate('assertDecimalFormat', ['1.0000001', 'quantity', 6]);
    }
}
