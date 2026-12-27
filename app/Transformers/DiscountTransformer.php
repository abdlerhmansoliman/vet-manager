<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\Discount;
use Illuminate\Support\Collection;

class DiscountTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(Discount $discount): array
    {
        return [
            'id' => (string) $discount->id,
            'name' => $discount->name,
            'type' => is_object($discount->type) ? $discount->type->value : (string) $discount->type,
            'value' => number_format((float) $discount->value, 2, '.', ''),
            'scope' => is_object($discount->scope) ? $discount->scope->value : (string) $discount->scope,
            'is_active' => (bool) $discount->is_active,
            'created_at' => $discount->created_at?->toIso8601String(),
            'updated_at' => $discount->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, Discount>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (Discount $d): array => self::item($d))->values()->all();
    }
}
