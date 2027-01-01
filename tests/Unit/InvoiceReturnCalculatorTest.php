<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\DiscountType;
use App\Enums\TaxType;
use App\Services\Billing\InvoiceCalculator;
use App\Services\Billing\InvoiceReturnCalculator;
use PHPUnit\Framework\TestCase;

class InvoiceReturnCalculatorTest extends TestCase
{
    public function test_full_single_return_matches_original_invoice_with_mixed_taxes_and_fixed_discount(): void
    {
        $invoiceCalc = new InvoiceCalculator;
        $returnCalc = new InvoiceReturnCalculator;

        $invoice = $invoiceCalc->calculate(
            items: [
                ['quantity' => '3', 'unit_price' => '100.00', 'tax_rate' => '14.0000', 'tax_type' => TaxType::Percentage],
                ['quantity' => '2', 'unit_price' => '55.50', 'tax_rate' => '5.0000', 'tax_type' => TaxType::Fixed],
            ],
            discountType: DiscountType::Fixed,
            discountValue: '10.0000',
        );

        $ret = $returnCalc->calculateLinkedItems([
            [
                'return_qty' => 3,
                'orig_qty' => 3,
                'unit_price' => '100.0000',
                'orig_line_subtotal' => $invoice['items'][0]['line_subtotal'],
                'orig_line_tax' => $invoice['items'][0]['tax_amount'],
                'orig_line_total' => $invoice['items'][0]['line_total'],
                'tax_rate' => '14.0000',
                'tax_type' => TaxType::Percentage,
                'previously_returned_qty' => 0,
                'previously_returned_discount' => '0.0000',
                'previously_returned_tax' => '0.0000',
                'previously_returned_total' => '0.0000',
            ],
            [
                'return_qty' => 2,
                'orig_qty' => 2,
                'unit_price' => '55.5000',
                'orig_line_subtotal' => $invoice['items'][1]['line_subtotal'],
                'orig_line_tax' => $invoice['items'][1]['tax_amount'],
                'orig_line_total' => $invoice['items'][1]['line_total'],
                'tax_rate' => '5.0000',
                'tax_type' => TaxType::Fixed,
                'previously_returned_qty' => 0,
                'previously_returned_discount' => '0.0000',
                'previously_returned_tax' => '0.0000',
                'previously_returned_total' => '0.0000',
            ],
        ]);

        $this->assertSame($invoice['subtotal'], $ret['subtotal']);
        $this->assertSame($invoice['discount_amount'], $ret['discount_amount']);
        $this->assertSame($invoice['tax_amount'], $ret['tax_amount']);
        $this->assertSame($invoice['total_amount'], $ret['total_amount']);
    }

    public function test_three_partial_returns_sum_to_exact_original_total_with_zero_rounding_drift(): void
    {
        $invoiceCalc = new InvoiceCalculator;
        $returnCalc = new InvoiceReturnCalculator;

        // 3 units @ 33.33 with 10.00 fixed discount + 14% tax produces repeating decimals
        $invoice = $invoiceCalc->calculate(
            items: [
                ['quantity' => '3', 'unit_price' => '33.33', 'tax_rate' => '14.0000', 'tax_type' => TaxType::Percentage],
            ],
            discountType: DiscountType::Fixed,
            discountValue: '10.0000',
        );

        $origLine = $invoice['items'][0];
        $prevQty = 0;
        $prevDisc = '0.0000';
        $prevTax = '0.0000';
        $prevTotal = '0.0000';
        $sumSub = '0.0000';

        for ($step = 1; $step <= 3; $step++) {
            $res = $returnCalc->calculateLinkedItems([
                [
                    'return_qty' => 1,
                    'orig_qty' => 3,
                    'unit_price' => '33.3300',
                    'orig_line_subtotal' => $origLine['line_subtotal'],
                    'orig_line_tax' => $origLine['tax_amount'],
                    'orig_line_total' => $origLine['line_total'],
                    'tax_rate' => '14.0000',
                    'tax_type' => TaxType::Percentage,
                    'previously_returned_qty' => $prevQty,
                    'previously_returned_discount' => $prevDisc,
                    'previously_returned_tax' => $prevTax,
                    'previously_returned_total' => $prevTotal,
                ],
            ]);

            $prevQty += 1;
            $sumSub = bcadd($sumSub, $res['subtotal'], 4);
            $prevDisc = bcadd($prevDisc, $res['discount_amount'], 4);
            $prevTax = bcadd($prevTax, $res['tax_amount'], 4);
            $prevTotal = bcadd($prevTotal, $res['total_amount'], 4);
        }

        $this->assertSame($invoice['subtotal'], $sumSub);
        $this->assertSame($invoice['discount_amount'], $prevDisc);
        $this->assertSame($invoice['tax_amount'], $prevTax);
        $this->assertSame($invoice['total_amount'], $prevTotal);
    }
}
