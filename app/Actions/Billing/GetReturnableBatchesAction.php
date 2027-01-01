<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\ContainerStatus;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;

class GetReturnableBatchesAction
{
    /**
     * Return all batches with at least 1 sealed container (including expired batches),
     * optionally filtered by product_id.
     *
     * @return list<array<string, mixed>>
     */
    public function execute(?string $productId = null): array
    {
        $sealedCounts = InventoryContainer::query()
            ->where('status', ContainerStatus::Sealed->value)
            ->where('current_base_balance', '>', 0)
            ->when($productId !== null && $productId !== '', fn ($q) => $q->where('product_id', $productId))
            ->groupBy('batch_id')
            ->selectRaw('batch_id, COUNT(*) as sealed_count')
            ->pluck('sealed_count', 'batch_id');

        if ($sealedCounts->isEmpty()) {
            return [];
        }

        $batches = InventoryBatch::query()
            ->with(['product.tax'])
            ->whereIn('id', $sealedCounts->keys()->all())
            ->orderBy('expiration_date')
            ->orderBy('batch_number')
            ->get();

        $today = today();

        return $batches->map(function (InventoryBatch $batch) use ($sealedCounts, $today): array {
            $product = $batch->product;
            $factor = max(0.0001, (float) ($product?->packaging_factor ?? 1));

            $unitCost = $batch->cost_per_base_unit !== null
                ? bcmul((string) $batch->cost_per_base_unit, (string) ($product?->packaging_factor ?? '1.0000'), 4)
                : ($product?->default_purchase_price !== null ? bcadd((string) $product->default_purchase_price, '0', 4) : '0.0000');

            return [
                'id' => (string) $batch->id,
                'product_id' => (string) $batch->product_id,
                'product_name' => $product?->name,
                'product_sku' => $product?->sku,
                'base_unit' => $product?->base_unit instanceof \BackedEnum
                    ? $product->base_unit->value
                    : $product?->base_unit,
                'batch_number' => $batch->batch_number,
                'source_type' => $batch->source_type instanceof \BackedEnum
                    ? $batch->source_type->value
                    : (string) ($batch->source_type ?: 'qty_adjust'),
                'expiration_date' => $batch->expiration_date?->format('Y-m-d'),
                'is_expired' => $batch->expiration_date !== null && $batch->expiration_date->lt($today),
                'sealed_containers_count' => (int) ($sealedCounts->get($batch->id) ?? 0),
                'base_quantity_per_container' => rtrim(rtrim(number_format($factor, 4, '.', ''), '0'), '.') ?: '1',
                'unit_cost_per_container' => number_format((float) $unitCost, 2, '.', ''),
                'tax_id' => $product?->tax_id ? (string) $product->tax_id : null,
            ];
        })->values()->all();
    }
}
