<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Enums\TaxType;
use App\Models\Tax;
use Illuminate\Support\Collection;

class TaxTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(Tax $tax): array
    {
        return [
            'id' => (string) $tax->id,
            'name' => $tax->name,
            'type' => is_object($tax->type) ? $tax->type->value : (string) ($tax->type ?: TaxType::Percentage->value),
            'rate' => number_format((float) $tax->rate, 2, '.', ''),
            'scope' => is_object($tax->scope) ? $tax->scope->value : (string) $tax->scope,
            'is_active' => (bool) $tax->is_active,
            'created_at' => $tax->created_at?->toIso8601String(),
            'updated_at' => $tax->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, Tax>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (Tax $t): array => self::item($t))->values()->all();
    }
}
