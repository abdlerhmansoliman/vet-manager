<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\TaxType;

class InvoiceReturnCalculator
{
    /**
     * Calculate exact line-by-line and return-level totals for invoice-linked returns using BCMath (scale 4).
     * Reconciles any rounding remainder on the final remaining unit(s) of each original invoice line
     * so returning 100% of an invoice (in 1 or N partial returns) matches the original invoice totals to 0.0000.
     *
     * @param  array<int, array{
     *   return_qty: int,
     *   orig_qty: int,
     *   unit_price: string|int|float,
     *   orig_line_subtotal: string|int|float,
     *   orig_line_tax: string|int|float,
     *   orig_line_total: string|int|float,
     *   tax_rate?: string|int|float|null,
     *   tax_type?: TaxType|string|null,
     *   previously_returned_qty?: int,
     *   previously_returned_discount?: string|int|float,
     *   previously_returned_tax?: string|int|float,
     *   previously_returned_total?: string|int|float
     * }>  $lines
     * @return array{
     *   subtotal: string,
     *   discount_amount: string,
     *   tax_amount: string,
     *   total_amount: string,
     *   items: list<array{line_subtotal: string, discount_amount: string, tax_amount: string, line_total: string}>
     * }
     */
    public function calculateLinkedItems(array $lines): array
    {
        $subtotal = '0.0000';
        $discountTotal = '0.0000';
        $taxTotal = '0.0000';
        $totalAmount = '0.0000';
        $calculatedItems = [];

        foreach ($lines as $line) {
            $returnQty = (int) $line['return_qty'];
            $origQty = (int) $line['orig_qty'];
            $prevQty = (int) ($line['previously_returned_qty'] ?? 0);
            $remainingQty = max(0, $origQty - $prevQty);

            $unitPrice = bcadd((string) $line['unit_price'], '0', 4);
            $origLineSub = bcadd((string) $line['orig_line_subtotal'], '0', 4);
            $origLineTax = bcadd((string) $line['orig_line_tax'], '0', 4);
            $origLineTotal = bcadd((string) $line['orig_line_total'], '0', 4);

            $origLineNet = bcsub($origLineTotal, $origLineTax, 4);
            $origLineDiscount = bcsub($origLineSub, $origLineNet, 4);
            if (bccomp($origLineDiscount, '0.0000', 4) < 0) {
                $origLineDiscount = '0.0000';
            }

            $prevDiscount = bcadd((string) ($line['previously_returned_discount'] ?? '0'), '0', 4);
            $prevTax = bcadd((string) ($line['previously_returned_tax'] ?? '0'), '0', 4);
            $prevTotal = bcadd((string) ($line['previously_returned_total'] ?? '0'), '0', 4);

            $lineSub = bcmul((string) $returnQty, $unitPrice, 4);

            if ($remainingQty > 0 && $returnQty === $remainingQty) {
                $lineDiscount = bcsub($origLineDiscount, $prevDiscount, 4);
                if (bccomp($lineDiscount, '0.0000', 4) < 0) {
                    $lineDiscount = '0.0000';
                }
                $lineTax = bcsub($origLineTax, $prevTax, 4);
                if (bccomp($lineTax, '0.0000', 4) < 0) {
                    $lineTax = '0.0000';
                }
                $lineTotal = bcsub($origLineTotal, $prevTotal, 4);
                if (bccomp($lineTotal, '0.0000', 4) < 0) {
                    $lineTotal = '0.0000';
                }
            } else {
                $ratio = $origQty > 0
                    ? bcdiv((string) $returnQty, (string) $origQty, 8)
                    : '0.00000000';

                $lineDiscount = bcmul($origLineDiscount, $ratio, 4);
                $lineNet = bcsub($lineSub, $lineDiscount, 4);
                if (bccomp($lineNet, '0.0000', 4) < 0) {
                    $lineNet = '0.0000';
                }

                $rate = bcadd((string) ($line['tax_rate'] ?? '0.0000'), '0', 4);
                $rawTaxType = $line['tax_type'] ?? TaxType::Percentage;
                $taxType = $rawTaxType instanceof TaxType
                    ? $rawTaxType
                    : (TaxType::tryFrom((string) $rawTaxType) ?? TaxType::Percentage);

                if (bccomp($rate, '0.0000', 4) > 0) {
                    $lineTax = $taxType === TaxType::Fixed
                        ? bcmul($rate, (string) $returnQty, 4)
                        : bcdiv(bcmul($lineNet, $rate, 6), '100', 4);
                } else {
                    $lineTax = '0.0000';
                }

                $lineTotal = bcadd($lineNet, $lineTax, 4);
            }

            $subtotal = bcadd($subtotal, $lineSub, 4);
            $discountTotal = bcadd($discountTotal, $lineDiscount, 4);
            $taxTotal = bcadd($taxTotal, $lineTax, 4);
            $totalAmount = bcadd($totalAmount, $lineTotal, 4);

            $calculatedItems[] = [
                'line_subtotal' => $lineSub,
                'discount_amount' => $lineDiscount,
                'tax_amount' => $lineTax,
                'line_total' => $lineTotal,
            ];
        }

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountTotal,
            'tax_amount' => $taxTotal,
            'total_amount' => $totalAmount,
            'items' => $calculatedItems,
        ];
    }
}
