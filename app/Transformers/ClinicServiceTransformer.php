<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\ClinicService;
use Illuminate\Support\Collection;

class ClinicServiceTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(ClinicService $service): array
    {
        $service->loadMissing('tax');

        return [
            'id' => (string) $service->id,
            'name' => $service->name,
            'code' => $service->code,
            'category' => is_object($service->category) ? $service->category->value : (string) $service->category,
            'default_price' => number_format((float) $service->default_price, 2, '.', ''),
            'tax_id' => $service->tax_id ? (string) $service->tax_id : null,
            'tax_name' => $service->tax?->name,
            'tax_type' => $service->tax ? (is_object($service->tax->type) ? $service->tax->type->value : (string) $service->tax->type) : null,
            'tax_rate' => $service->tax ? number_format((float) $service->tax->rate, 2, '.', '') : null,
            'is_active' => (bool) $service->is_active,
            'description' => $service->description,
            'created_at' => $service->created_at?->toIso8601String(),
            'updated_at' => $service->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, ClinicService>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (ClinicService $s): array => self::item($s))->values()->all();
    }
}
