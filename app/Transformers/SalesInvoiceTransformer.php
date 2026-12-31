<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Illuminate\Support\Collection;

class SalesInvoiceTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(SalesInvoice $invoice, bool $withDetails = false): array
    {
        $payload = [
            'id' => (string) $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'sale_type' => is_object($invoice->sale_type)
                ? $invoice->sale_type->value
                : (string) ($invoice->sale_type ?? 'clinical'),
            'client_id' => $invoice->client_id ? (string) $invoice->client_id : null,
            'client_name' => $invoice->client?->name,
            'client_phone' => $invoice->client?->phone_primary,
            'customer_name' => $invoice->customer_name,
            'customer_phone' => $invoice->customer_phone,
            'display_customer_name' => $invoice->displayCustomerName(),
            'patient_id' => $invoice->patient_id ? (string) $invoice->patient_id : null,
            'patient_name' => $invoice->patient?->name_or_tag,
            'case_id' => $invoice->case_id ? (string) $invoice->case_id : null,
            'case_number' => $invoice->clinicalCase?->case_number,
            'reproductive_case_id' => $invoice->reproductive_case_id ? (string) $invoice->reproductive_case_id : null,
            'reproductive_case_number' => $invoice->reproductiveCase?->case_number,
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
                ? $invoice->items->map(fn (SalesInvoiceItem $line): array => self::transformLine($line))->values()->all()
                : [];
            $payload['payments'] = $invoice->relationLoaded('payments')
                ? PaymentTransformer::items($invoice->payments)
                : [];
        }

        return $payload;
    }

    /**
     * @param  Collection<int, SalesInvoice>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (SalesInvoice $i): array => self::item($i))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public static function transformLine(SalesInvoiceItem $line): array
    {
        $billableIds = $line->relationLoaded('billables') && $line->billables->isNotEmpty()
            ? $line->billables->pluck('billable_id')->map(fn ($id): string => (string) $id)->values()->all()
            : ($line->billable_id ? [(string) $line->billable_id] : []);

        return [
            'id' => (string) $line->id,
            'item_type' => is_object($line->item_type) ? $line->item_type->value : (string) $line->item_type,
            'billable_type' => $line->billable_type,
            'billable_id' => $line->billable_id ? (string) $line->billable_id : null,
            'billable_ids' => $billableIds,
            'product_id' => $line->product_id ? (string) $line->product_id : null,
            'clinic_service_id' => $line->clinic_service_id ? (string) $line->clinic_service_id : null,
            'description' => $line->description,
            'quantity' => rtrim(rtrim(number_format((float) $line->quantity, 4, '.', ''), '0'), '.') ?: '0',
            'unit_label' => $line->unit_label,
            'unit_price' => number_format((float) $line->unit_price, 2, '.', ''),
            'tax_id' => $line->tax_id ? (string) $line->tax_id : null,
            'tax_name' => $line->tax_name,
            'tax_type' => is_object($line->tax_type) ? $line->tax_type->value : (string) $line->tax_type,
            'tax_rate' => number_format((float) $line->tax_rate, 2, '.', ''),
            'tax_amount' => number_format((float) $line->tax_amount, 2, '.', ''),
            'line_subtotal' => number_format((float) $line->line_subtotal, 2, '.', ''),
            'line_total' => number_format((float) $line->line_total, 2, '.', ''),
            'deducts_inventory' => (bool) $line->deducts_inventory,
        ];
    }
}
