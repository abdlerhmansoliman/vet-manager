<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DiscountType;
use App\Enums\TaxType;
use App\Services\Billing\InvoiceCalculator;
use PHPUnit\Framework\TestCase;

class InvoiceCalculatorTest extends TestCase
{
    public function test_calculates_mixed_tax_and_exempt_items_without_discount(): void
    {
        $calc = new InvoiceCalculator;

        $result = $calc->calculate([
            ['quantity' => '2', 'unit_price' => '100.00', 'tax_rate' => '14.0000'],
            ['quantity' => '1', 'unit_price' => '50.00', 'tax_rate' => '0.0000'],
        ]);

        $this->assertSame('250.0000', $result['subtotal']);
        $this->assertSame('0.0000', $result['discount_amount']);
        $this->assertSame('28.0000', $result['tax_amount']);
        $this->assertSame('278.0000', $result['total_amount']);
        $this->assertSame('228.0000', $result['items'][0]['line_total']);
        $this->assertSame('50.0000', $result['items'][1]['line_total']);
    }

    public function test_distributes_percentage_discount_proportionally_before_tax(): void
    {
        $calc = new InvoiceCalculator;

        // Line 1: 1000 (14% tax); after 10% discount -> net 900 -> tax 126 -> total 1026
        // Line 2: 500 (0% tax); after 10% discount -> net 450 -> tax 0 -> total 450
        $result = $calc->calculate(
            items: [
                ['quantity' => '10', 'unit_price' => '100.00', 'tax_rate' => '14.0000'],
                ['quantity' => '5', 'unit_price' => '100.00', 'tax_rate' => '0.0000'],
            ],
            discountType: DiscountType::Percentage,
            discountValue: '10.0000',
        );

        $this->assertSame('1500.0000', $result['subtotal']);
        $this->assertSame('150.0000', $result['discount_amount']);
        $this->assertSame('126.0000', $result['tax_amount']);
        $this->assertSame('1476.0000', $result['total_amount']);
    }

    public function test_caps_fixed_discount_at_subtotal(): void
    {
        $calc = new InvoiceCalculator;

        $result = $calc->calculate(
            items: [
                ['quantity' => '1', 'unit_price' => '100.00', 'tax_rate' => '14.0000'],
            ],
            discountType: DiscountType::Fixed,
            discountValue: '500.0000',
        );

        $this->assertSame('100.0000', $result['subtotal']);
        $this->assertSame('100.0000', $result['discount_amount']);
        $this->assertSame('0.0000', $result['tax_amount']);
        $this->assertSame('0.0000', $result['total_amount']);
    }

    public function test_calculates_fixed_and_mixed_taxes(): void
    {
        $calc = new InvoiceCalculator;

        $result = $calc->calculate(
            items: [
                ['quantity' => '2', 'unit_price' => '100.00', 'tax_rate' => '25.0000', 'tax_type' => TaxType::Fixed],
                ['quantity' => '1', 'unit_price' => '200.00', 'tax_rate' => '10.0000', 'tax_type' => TaxType::Percentage],
            ],
        );

        // Line 1: 2 * 100 = 200, fixed tax = 2 * 25 = 50 -> 250
        // Line 2: 1 * 200 = 200, pct tax = 200 * 10% = 20 -> 220
        $this->assertSame('400.0000', $result['subtotal']);
        $this->assertSame('70.0000', $result['tax_amount']);
        $this->assertSame('470.0000', $result['total_amount']);
    }
}
