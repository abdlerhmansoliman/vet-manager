<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Enums\TaxType;
use App\Models\PurchaseInvoiceItem;
use Illuminate\Support\Collection;

class PurchaseInvoiceItemTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(PurchaseInvoiceItem $item): array
    {
        return [
            'id' => (string) $item->id,
            'product_id' => (string) $item->product_id,
            'product_name' => $item->product?->name,
            'product_sku' => $item->product?->sku,
            'base_unit' => $item->product?->base_unit instanceof \BackedEnum
                ? $item->product->base_unit->value
                : $item->product?->base_unit,
            'batch_number' => $item->batch_number,
            'expiration_date' => $item->expiration_date?->format('Y-m-d'),
            'containers_count' => (int) $item->containers_count,
            'base_quantity_per_container' => (string) $item->base_quantity_per_container,
            'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
            'tax_id' => $item->tax_id ? (string) $item->tax_id : null,
            'tax_name' => $item->tax_name,
            'tax_type' => $item->tax_type instanceof \BackedEnum
                ? $item->tax_type->value
                : (string) ($item->tax_type ?: TaxType::Percentage->value),
            'tax_rate' => number_format((float) $item->tax_rate, 2, '.', ''),
            'tax_amount' => number_format((float) $item->tax_amount, 2, '.', ''),
            'line_subtotal' => number_format((float) $item->line_subtotal, 2, '.', ''),
            'line_total' => number_format((float) $item->line_total, 2, '.', ''),
            'inventory_batch_id' => $item->inventory_batch_id ? (string) $item->inventory_batch_id : null,
        ];
    }

    /**
     * @param  Collection<int, PurchaseInvoiceItem>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (PurchaseInvoiceItem $i): array => self::item($i))->values()->all();
    }
}
