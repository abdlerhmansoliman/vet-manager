<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Enums\TaxType;
use App\Models\InvoiceReturnItem;
use Illuminate\Support\Collection;

class InvoiceReturnItemTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(InvoiceReturnItem $item): array
    {
        return [
            'id' => (string) $item->id,
            'purchase_invoice_item_id' => $item->purchase_invoice_item_id ? (string) $item->purchase_invoice_item_id : null,
            'sales_invoice_item_id' => $item->sales_invoice_item_id ? (string) $item->sales_invoice_item_id : null,
            'product_id' => $item->product_id ? (string) $item->product_id : null,
            'product_name' => $item->product?->name ?? $item->description,
            'product_sku' => $item->product?->sku,
            'base_unit' => $item->product?->base_unit instanceof \BackedEnum
                ? $item->product->base_unit->value
                : $item->product?->base_unit,
            'inventory_batch_id' => $item->inventory_batch_id ? (string) $item->inventory_batch_id : null,
            'batch_number' => $item->batch_number,
            'expiration_date' => $item->expiration_date?->format('Y-m-d'),
            'description' => $item->description,
            'containers_count' => $item->containers_count,
            'quantity' => (string) $item->quantity,
            'base_quantity_per_container' => $item->base_quantity_per_container,
            'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
            'discount_amount' => number_format((float) $item->discount_amount, 2, '.', ''),
            'tax_id' => $item->tax_id ? (string) $item->tax_id : null,
            'tax_name' => $item->tax_name,
            'tax_type' => $item->tax_type instanceof \BackedEnum
                ? $item->tax_type->value
                : (string) ($item->tax_type ?: TaxType::Percentage->value),
            'tax_rate' => number_format((float) $item->tax_rate, 2, '.', ''),
            'tax_amount' => number_format((float) $item->tax_amount, 2, '.', ''),
            'line_subtotal' => number_format((float) $item->line_subtotal, 2, '.', ''),
            'line_total' => number_format((float) $item->line_total, 2, '.', ''),
            'affects_inventory' => (bool) $item->affects_inventory,
        ];
    }

    /**
     * @param  Collection<int, InvoiceReturnItem>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (InvoiceReturnItem $i): array => self::item($i))->values()->all();
    }
}
