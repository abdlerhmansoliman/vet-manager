<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DiscountType;
use App\Enums\TaxType;
use App\Services\Billing\InvoiceCalculator;
use PHPUnit\Framework\TestCase;

class InvoiceCalculatorEdgeCasesTest extends TestCase
{
    private InvoiceCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new InvoiceCalculator;
    }

    public function test_mixed_percentage_fixed_and_zero_taxes_with_percentage_discount(): void
    {
        // Line 0: 2 * 100 = 200 -> 10% discount = 20 -> net = 180 -> 14% tax = 25.20 -> line_total = 205.20
        // Line 1: 3 * 50  = 150 -> 10% discount = 15 -> net = 135 -> fixed 5/unit * 3 = 15.00 -> line_total = 150.00
        // Line 2: 1 * 50  =  50 -> 10% discount =  5 -> net =  45 -> 0% tax = 0.00 -> line_total = 45.00
        $result = $this->calculator->calculate(
            [
                ['quantity' => '2', 'unit_price' => '100', 'tax_type' => TaxType::Percentage, 'tax_rate' => '14'],
                ['quantity' => '3', 'unit_price' => '50', 'tax_type' => TaxType::Fixed, 'tax_rate' => '5'],
                ['quantity' => '1', 'unit_price' => '50', 'tax_type' => TaxType::Percentage, 'tax_rate' => '0'],
            ],
            DiscountType::Percentage,
            '10',
        );

        $this->assertSame('400.0000', $result['subtotal']);
        $this->assertSame('40.0000', $result['discount_amount']);
        $this->assertSame('40.2000', $result['tax_amount']);
        $this->assertSame('400.2000', $result['total_amount']);

        $this->assertSame('205.2000', $result['items'][0]['line_total']);
        $this->assertSame('150.0000', $result['items'][1]['line_total']);
        $this->assertSame('45.0000', $result['items'][2]['line_total']);
    }

    public function test_non_divisible_fixed_discount_distributes_without_penny_drift(): void
    {
        // 3 equal lines of 10.00 (subtotal 30.00), fixed discount 10.00 -> last line absorbs rounding remainder
        $result = $this->calculator->calculate(
            [
                ['quantity' => '1', 'unit_price' => '10', 'tax_type' => TaxType::Percentage, 'tax_rate' => '10'],
                ['quantity' => '1', 'unit_price' => '10', 'tax_type' => TaxType::Percentage, 'tax_rate' => '10'],
                ['quantity' => '1', 'unit_price' => '10', 'tax_type' => TaxType::Percentage, 'tax_rate' => '10'],
            ],
            DiscountType::Fixed,
            '10',
        );

        $this->assertSame('30.0000', $result['subtotal']);
        $this->assertSame('10.0000', $result['discount_amount']);
        $this->assertSame('1.9998', $result['tax_amount']);
        $this->assertSame('21.9998', $result['total_amount']);

        $lineTotalSum = array_reduce(
            $result['items'],
            fn (string $carry, array $item): string => bcadd($carry, $item['line_total'], 4),
            '0.0000',
        );
        $this->assertSame($result['total_amount'], $lineTotalSum);
    }

    public function test_fixed_discount_exceeding_subtotal_clamps_to_subtotal_and_never_goes_negative(): void
    {
        $result = $this->calculator->calculate(
            [
                ['quantity' => '2', 'unit_price' => '25', 'tax_type' => TaxType::Percentage, 'tax_rate' => '14'],
            ],
            DiscountType::Fixed,
            '120',
        );

        $this->assertSame('50.0000', $result['subtotal']);
        $this->assertSame('50.0000', $result['discount_amount']);
        $this->assertSame('0.0000', $result['tax_amount']);
        $this->assertSame('0.0000', $result['total_amount']);
    }

    public function test_hundred_percent_discount_zeroes_percentage_tax_but_preserves_fixed_per_unit_tax(): void
    {
        $result = $this->calculator->calculate(
            [
                ['quantity' => '1', 'unit_price' => '100', 'tax_type' => TaxType::Percentage, 'tax_rate' => '15'],
                ['quantity' => '2', 'unit_price' => '50', 'tax_type' => TaxType::Fixed, 'tax_rate' => '3'],
            ],
            DiscountType::Percentage,
            '100',
        );

        $this->assertSame('200.0000', $result['subtotal']);
        $this->assertSame('200.0000', $result['discount_amount']);
        $this->assertSame('0.0000', $result['items'][0]['tax_amount']);
        $this->assertSame('6.0000', $result['items'][1]['tax_amount']);
        $this->assertSame('6.0000', $result['total_amount']);
    }

    public function test_fractional_clinical_quantities_and_zero_price_and_empty_items(): void
    {
        // 0.1250 * 33.3333 = 4.1666 (bcmath truncates to 4 decimals)
        $fractional = $this->calculator->calculate([
            ['quantity' => '0.1250', 'unit_price' => '33.3333', 'tax_type' => TaxType::Percentage, 'tax_rate' => '0'],
            ['quantity' => '5', 'unit_price' => '0', 'tax_type' => TaxType::Percentage, 'tax_rate' => '14'],
        ]);

        $this->assertSame('4.1666', $fractional['subtotal']);
        $this->assertSame('0.0000', $fractional['items'][1]['line_total']);
        $this->assertSame('4.1666', $fractional['total_amount']);

        $empty = $this->calculator->calculate([]);
        $this->assertSame('0.0000', $empty['subtotal']);
        $this->assertSame('0.0000', $empty['discount_amount']);
        $this->assertSame('0.0000', $empty['tax_amount']);
        $this->assertSame('0.0000', $empty['total_amount']);
        $this->assertSame([], $empty['items']);
    }
}
