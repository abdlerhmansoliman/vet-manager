<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\InvoiceReturn;
use Illuminate\Support\Collection;

class InvoiceReturnTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(InvoiceReturn $invoiceReturn, bool $withDetails = false): array
    {
        $payload = [
            'id' => (string) $invoiceReturn->id,
            'return_number' => $invoiceReturn->return_number,
            'return_type' => is_object($invoiceReturn->return_type)
                ? $invoiceReturn->return_type->value
                : (string) $invoiceReturn->return_type,
            'return_mode' => is_object($invoiceReturn->return_mode)
                ? $invoiceReturn->return_mode->value
                : (string) $invoiceReturn->return_mode,
            'purchase_invoice_id' => $invoiceReturn->purchase_invoice_id ? (string) $invoiceReturn->purchase_invoice_id : null,
            'purchase_invoice_number' => $invoiceReturn->purchaseInvoice?->invoice_number,
            'sales_invoice_id' => $invoiceReturn->sales_invoice_id ? (string) $invoiceReturn->sales_invoice_id : null,
            'supplier_id' => $invoiceReturn->supplier_id ? (string) $invoiceReturn->supplier_id : null,
            'supplier_name' => $invoiceReturn->supplier?->name,
            'client_id' => $invoiceReturn->client_id ? (string) $invoiceReturn->client_id : null,
            'customer_name' => $invoiceReturn->customer_name,
            'customer_phone' => $invoiceReturn->customer_phone,
            'return_date' => $invoiceReturn->return_date?->format('Y-m-d'),
            'status' => is_object($invoiceReturn->status)
                ? $invoiceReturn->status->value
                : (string) $invoiceReturn->status,
            'subtotal' => number_format((float) $invoiceReturn->subtotal, 2, '.', ''),
            'discount_id' => $invoiceReturn->discount_id ? (string) $invoiceReturn->discount_id : null,
            'discount_type' => $invoiceReturn->discount_type
                ? (is_object($invoiceReturn->discount_type) ? $invoiceReturn->discount_type->value : (string) $invoiceReturn->discount_type)
                : null,
            'discount_value' => number_format((float) $invoiceReturn->discount_value, 2, '.', ''),
            'discount_amount' => number_format((float) $invoiceReturn->discount_amount, 2, '.', ''),
            'tax_amount' => number_format((float) $invoiceReturn->tax_amount, 2, '.', ''),
            'total_amount' => number_format((float) $invoiceReturn->total_amount, 2, '.', ''),
            'credit_applied_amount' => number_format((float) $invoiceReturn->credit_applied_amount, 2, '.', ''),
            'refundable_amount' => number_format((float) $invoiceReturn->refundable_amount, 2, '.', ''),
            'paid_amount' => number_format((float) $invoiceReturn->paid_amount, 2, '.', ''),
            'remaining_amount' => number_format((float) $invoiceReturn->remainingAmount(), 2, '.', ''),
            'payment_status' => is_object($invoiceReturn->payment_status)
                ? $invoiceReturn->payment_status->value
                : (string) $invoiceReturn->payment_status,
            'reason' => $invoiceReturn->reason,
            'notes' => $invoiceReturn->notes,
            'items_count' => $invoiceReturn->items_count ?? ($invoiceReturn->relationLoaded('items') ? $invoiceReturn->items->count() : null),
            'created_by_name' => $invoiceReturn->createdBy?->name,
            'posted_by_name' => $invoiceReturn->postedBy?->name,
            'posted_at' => $invoiceReturn->posted_at?->toIso8601String(),
            'created_at' => $invoiceReturn->created_at?->toIso8601String(),
            'updated_at' => $invoiceReturn->updated_at?->toIso8601String(),
        ];

        if ($withDetails) {
            $payload['items'] = $invoiceReturn->relationLoaded('items')
                ? InvoiceReturnItemTransformer::items($invoiceReturn->items)
                : [];
            $payload['payments'] = $invoiceReturn->relationLoaded('payments')
                ? PaymentTransformer::items($invoiceReturn->payments)
                : [];
        }

        return $payload;
    }

    /**
     * @param  Collection<int, InvoiceReturn>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (InvoiceReturn $r): array => self::item($r))->values()->all();
    }
}
