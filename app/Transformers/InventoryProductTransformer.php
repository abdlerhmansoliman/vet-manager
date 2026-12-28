<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\InventoryProduct;

class InventoryProductTransformer extends Transformer
{
    /**
     * @param  InventoryProduct  $item
     * @return array<string, mixed>
     */
    public function transform(mixed $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'sku' => $item->sku,
            'base_unit' => $item->base_unit->value,
            'is_controlled' => $item->is_controlled,
            'controlled_schedule' => $item->controlled_schedule->value,
            'controlled_schedule_label' => $item->controlled_schedule->label(),
            'reorder_threshold' => (string) $item->reorder_threshold,
            'package_description' => $item->package_description,
            'packaging_factor' => (string) $item->packaging_factor,
            'tax_id' => $item->tax_id,
            'tax_name' => $item->tax?->name,
            'tax_type' => $item->tax?->type instanceof \BackedEnum
                ? $item->tax->type->value
                : $item->tax?->type,
            'tax_rate' => $item->tax ? number_format((float) $item->tax->rate, 2, '.', '') : null,
            'default_purchase_price' => $item->default_purchase_price !== null
                ? number_format((float) $item->default_purchase_price, 2, '.', '')
                : null,
            'selling_price' => $item->selling_price !== null
                ? number_format((float) $item->selling_price, 2, '.', '')
                : null,
            'total_stock' => $item->calculateTotalStock(),
            'created_at' => $item->created_at?->toIso8601String(),
        ];
    }
}
