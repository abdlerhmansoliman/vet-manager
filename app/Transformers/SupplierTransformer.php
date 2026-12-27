<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\Supplier;
use Illuminate\Support\Collection;

class SupplierTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(Supplier $supplier): array
    {
        return [
            'id' => (string) $supplier->id,
            'name' => $supplier->name,
            'contact_person' => $supplier->contact_person,
            'phone' => $supplier->phone,
            'email' => $supplier->email,
            'address' => $supplier->address,
            'tax_number' => $supplier->tax_number,
            'notes' => $supplier->notes,
            'created_at' => $supplier->created_at?->toIso8601String(),
            'updated_at' => $supplier->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, Supplier>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items): array
    {
        return $items->map(fn (Supplier $s): array => self::item($s))->values()->all();
    }
}
