<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\DiscountType;
use App\Enums\TaxType;

class InvoiceCalculator
{
    /**
     * Calculate line-by-line and invoice-level totals using BCMath (scale 4).
     *
     * @param  array<int, array{quantity: string|int|float, unit_price: string|int|float, tax_rate?: string|int|float|null, tax_type?: TaxType|string|null}>  $items
     * @return array{
     *   subtotal: string,
     *   discount_amount: string,
     *   tax_amount: string,
     *   total_amount: string,
     *   items: list<array{line_subtotal: string, tax_amount: string, line_total: string}>
     * }
     */
    public function calculate(
        array $items,
        ?DiscountType $discountType = null,
        string $discountValue = '0.0000',
    ): array {
        $subtotal = '0.0000';
        $lineSubtotals = [];

        foreach ($items as $idx => $item) {
            $qty = bcadd((string) $item['quantity'], '0', 4);
            $price = bcadd((string) $item['unit_price'], '0', 4);
            $lineSub = bcmul($qty, $price, 4);
            $lineSubtotals[$idx] = $lineSub;
            $subtotal = bcadd($subtotal, $lineSub, 4);
        }

        $discountAmount = '0.0000';
        if ($discountType !== null && bccomp($subtotal, '0.0000', 4) > 0) {
            $val = bcadd($discountValue, '0', 4);
            if ($discountType === DiscountType::Percentage) {
                $discountAmount = bcdiv(bcmul($subtotal, $val, 6), '100', 4);
            } else {
                $discountAmount = $val;
            }
            if (bccomp($discountAmount, $subtotal, 4) > 0) {
                $discountAmount = $subtotal;
            }
            if (bccomp($discountAmount, '0.0000', 4) < 0) {
                $discountAmount = '0.0000';
            }
        }

        $taxTotal = '0.0000';
        $calculatedItems = [];
        $allocatedDiscount = '0.0000';
        $lastIdx = array_key_last($items);

        foreach ($items as $idx => $item) {
            $qty = bcadd((string) $item['quantity'], '0', 4);
            $lineSub = $lineSubtotals[$idx];

            if (bccomp($discountAmount, '0.0000', 4) > 0 && bccomp($subtotal, '0.0000', 4) > 0) {
                if ($idx === $lastIdx) {
                    $lineDiscount = bcsub($discountAmount, $allocatedDiscount, 4);
                } else {
                    $ratio = bcdiv($lineSub, $subtotal, 8);
                    $lineDiscount = bcmul($discountAmount, $ratio, 4);
                    $allocatedDiscount = bcadd($allocatedDiscount, $lineDiscount, 4);
                }
            } else {
                $lineDiscount = '0.0000';
            }

            $lineNet = bcsub($lineSub, $lineDiscount, 4);
            if (bccomp($lineNet, '0.0000', 4) < 0) {
                $lineNet = '0.0000';
            }

            $rate = bcadd((string) ($item['tax_rate'] ?? '0.0000'), '0', 4);
            $rawTaxType = $item['tax_type'] ?? TaxType::Percentage;
            $taxType = $rawTaxType instanceof TaxType
                ? $rawTaxType
                : (TaxType::tryFrom((string) $rawTaxType) ?? TaxType::Percentage);

            if (bccomp($rate, '0.0000', 4) > 0) {
                $lineTax = $taxType === TaxType::Fixed
                    ? bcmul($rate, $qty, 4)
                    : bcdiv(bcmul($lineNet, $rate, 6), '100', 4);
            } else {
                $lineTax = '0.0000';
            }

            $lineTotal = bcadd($lineNet, $lineTax, 4);
            $taxTotal = bcadd($taxTotal, $lineTax, 4);

            $calculatedItems[] = [
                'line_subtotal' => $lineSub,
                'tax_amount' => $lineTax,
                'line_total' => $lineTotal,
            ];
        }

        $netSubtotal = bcsub($subtotal, $discountAmount, 4);
        $totalAmount = bcadd($netSubtotal, $taxTotal, 4);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxTotal,
            'total_amount' => $totalAmount,
            'items' => $calculatedItems,
        ];
    }
}
