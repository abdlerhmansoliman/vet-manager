<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\Payment;
use Illuminate\Support\Collection;

class PaymentTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(Payment $payment): array
    {
        return [
            'id' => (string) $payment->id,
            'payable_type' => (string) $payment->payable_type,
            'payable_id' => (string) $payment->payable_id,
            'direction' => is_object($payment->direction)
                ? $payment->direction->value
                : (string) $payment->direction,
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'payment_date' => $payment->payment_date?->format('Y-m-d'),
            'payment_method' => is_object($payment->payment_method)
                ? $payment->payment_method->value
                : (string) $payment->payment_method,
            'reference_number' => $payment->reference_number,
            'notes' => $payment->notes,
            'recorded_by_name' => $payment->recordedBy?->name,
            'created_at' => $payment->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, Payment>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (Payment $p): array => self::item($p))->values()->all();
    }
}
