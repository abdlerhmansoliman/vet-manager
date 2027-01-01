<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\QtyAdjustment;
use Illuminate\Support\Collection;

class QtyAdjustmentTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(QtyAdjustment $adjustment): array
    {
        return [
            'id' => (string) $adjustment->id,
            'product_id' => (string) $adjustment->product_id,
            'product_name' => $adjustment->product?->name,
            'product_sku' => $adjustment->product?->sku,
            'base_unit' => $adjustment->product?->base_unit instanceof \BackedEnum
                ? $adjustment->product->base_unit->value
                : $adjustment->product?->base_unit,
            'inventory_batch_id' => $adjustment->inventory_batch_id ? (string) $adjustment->inventory_batch_id : null,
            'adjustment_type' => is_object($adjustment->adjustment_type)
                ? $adjustment->adjustment_type->value
                : (string) $adjustment->adjustment_type,
            'batch_number' => $adjustment->batch_number,
            'expiration_date' => $adjustment->expiration_date?->format('Y-m-d'),
            'containers_count' => (int) $adjustment->containers_count,
            'base_quantity_per_container' => (string) $adjustment->base_quantity_per_container,
            'total_base_quantity' => (string) $adjustment->total_base_quantity,
            'unit_cost' => $adjustment->unit_cost !== null ? number_format((float) $adjustment->unit_cost, 2, '.', '') : null,
            'reason' => $adjustment->reason,
            'recorded_by_name' => $adjustment->recordedBy?->name,
            'created_at' => $adjustment->created_at?->toIso8601String(),
            'created_at_formatted' => $adjustment->created_at?->format('Y-m-d H:i'),
        ];
    }

    /**
     * @param  Collection<int, QtyAdjustment>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (QtyAdjustment $a): array => self::item($a))->values()->all();
    }
}
