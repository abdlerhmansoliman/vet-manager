<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\PurchaseInvoice;
use Illuminate\Support\Collection;

class PurchaseInvoiceTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(PurchaseInvoice $invoice, bool $withDetails = false): array
    {
        $payload = [
            'id' => (string) $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'supplier_invoice_number' => $invoice->supplier_invoice_number,
            'supplier_id' => (string) $invoice->supplier_id,
            'supplier_name' => $invoice->supplier?->name,
            'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
            'due_date' => $invoice->due_date?->format('Y-m-d'),
            'status' => is_object($invoice->status) ? $invoice->status->value : (string) $invoice->status,
            'subtotal' => number_format((float) $invoice->subtotal, 2, '.', ''),
            'discount_id' => $invoice->discount_id ? (string) $invoice->discount_id : null,
            'discount_type' => $invoice->discount_type
                ? (is_object($invoice->discount_type) ? $invoice->discount_type->value : (string) $invoice->discount_type)
                : null,
            'discount_value' => number_format((float) $invoice->discount_value, 2, '.', ''),
            'discount_amount' => number_format((float) $invoice->discount_amount, 2, '.', ''),
            'tax_amount' => number_format((float) $invoice->tax_amount, 2, '.', ''),
            'total_amount' => number_format((float) $invoice->total_amount, 2, '.', ''),
            'paid_amount' => number_format((float) $invoice->paid_amount, 2, '.', ''),
            'remaining_amount' => number_format((float) $invoice->remainingAmount(), 2, '.', ''),
            'payment_status' => is_object($invoice->payment_status)
                ? $invoice->payment_status->value
                : (string) $invoice->payment_status,
            'notes' => $invoice->notes,
            'items_count' => $invoice->items_count ?? ($invoice->relationLoaded('items') ? $invoice->items->count() : null),
            'created_by_name' => $invoice->createdBy?->name,
            'posted_by_name' => $invoice->postedBy?->name,
            'posted_at' => $invoice->posted_at?->toIso8601String(),
            'created_at' => $invoice->created_at?->toIso8601String(),
            'updated_at' => $invoice->updated_at?->toIso8601String(),
        ];

        if ($withDetails) {
            $payload['items'] = $invoice->relationLoaded('items')
                ? PurchaseInvoiceItemTransformer::items($invoice->items)
                : [];
            $payload['payments'] = $invoice->relationLoaded('payments')
                ? PaymentTransformer::items($invoice->payments)
                : [];
        }

        return $payload;
    }

    /**
     * @param  Collection<int, PurchaseInvoice>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (PurchaseInvoice $i): array => self::item($i))->values()->all();
    }
}
