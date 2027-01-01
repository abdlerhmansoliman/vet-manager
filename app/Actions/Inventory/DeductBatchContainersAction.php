<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\ContainerStatus;
use App\Enums\StockMovementType;
use App\Enums\StockSourceType;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\User;
use App\Services\Inventory\InventoryStockAlertService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeductBatchContainersAction
{
    public function __construct(
        private readonly ?InventoryStockAlertService $stockAlertService = null,
    ) {}

    /**
     * Deduct whole sealed containers from a specific inventory batch (including expired batches)
     * for supplier purchase returns.
     *
     * @return array{
     *   product: InventoryProduct,
     *   batch: InventoryBatch,
     *   deducted_base_qty: string,
     *   movement: InventoryMovementLedger
     * }
     */
    public function execute(
        InventoryProduct $product,
        InventoryBatch $batch,
        int $containersCount,
        User $actor,
        string $operationId,
        string $idempotencyKey,
        ?string $reason = null,
        StockMovementType $movementType = StockMovementType::PurchaseReturn,
        ?StockSourceType $sourceType = StockSourceType::PurchaseReturn,
    ): array {
        if ($containersCount <= 0) {
            throw ValidationException::withMessages([
                'containers_count' => [__('Containers count must be at least 1.')],
            ]);
        }

        return DB::connection('tenant')->transaction(function () use (
            $product,
            $batch,
            $containersCount,
            $actor,
            $operationId,
            $idempotencyKey,
            $reason,
            $movementType,
            $sourceType,
        ): array {
            $lockedProduct = InventoryProduct::query()
                ->where('id', $product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedBatch = InventoryBatch::query()
                ->where('id', $batch->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedBatch->product_id !== $lockedProduct->id) {
                throw ValidationException::withMessages([
                    'inventory_batch_id' => [__('Selected batch does not belong to the specified product.')],
                ]);
            }

            $existing = InventoryMovementLedger::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing instanceof InventoryMovementLedger) {
                return [
                    'product' => $lockedProduct,
                    'batch' => $lockedBatch,
                    'deducted_base_qty' => ltrim((string) $existing->quantity, '-'),
                    'movement' => $existing,
                ];
            }

            $sealedContainers = InventoryContainer::query()
                ->where('batch_id', $lockedBatch->id)
                ->where('status', ContainerStatus::Sealed)
                ->where('current_base_balance', '>', 0)
                ->orderBy('id')
                ->limit($containersCount)
                ->lockForUpdate()
                ->get();

            if ($sealedContainers->count() < $containersCount) {
                $available = InventoryContainer::query()
                    ->where('batch_id', $lockedBatch->id)
                    ->where('status', ContainerStatus::Sealed)
                    ->where('current_base_balance', '>', 0)
                    ->count();

                throw ValidationException::withMessages([
                    'containers_count' => [__(
                        "Insufficient sealed containers in batch ':batch' for ':product'. Available: :available, Requested: :requested.",
                        [
                            'batch' => $lockedBatch->batch_number,
                            'product' => $lockedProduct->name,
                            'available' => $available,
                            'requested' => $containersCount,
                        ]
                    )],
                ]);
            }

            $now = now();
            $deductedBaseQty = '0.0000';
            $singleContainerId = $containersCount === 1 ? $sealedContainers->first()?->id : null;

            foreach ($sealedContainers as $container) {
                $deductedBaseQty = bcadd($deductedBaseQty, (string) $container->current_base_balance, 4);
                $container->update([
                    'current_base_balance' => '0.0000',
                    'status' => ContainerStatus::Depleted,
                    'depleted_at' => $now,
                ]);
            }

            if ($lockedBatch->current_base_balance !== null) {
                $newBatchBalance = bcsub((string) $lockedBatch->current_base_balance, $deductedBaseQty, 4);
                $lockedBatch->update([
                    'current_base_balance' => bccomp($newBatchBalance, '0.0000', 4) < 0 ? '0.0000' : $newBatchBalance,
                ]);
            }

            $productBalanceAfter = $lockedProduct->calculateTotalStock();

            $movement = InventoryMovementLedger::query()->create([
                'idempotency_key' => $idempotencyKey ?: (string) Str::uuid(),
                'operation_id' => $operationId,
                'product_id' => $lockedProduct->id,
                'batch_id' => $lockedBatch->id,
                'container_id' => $singleContainerId,
                'movement_type' => $movementType,
                'source_type' => $sourceType?->value,
                'quantity' => '-'.$deductedBaseQty,
                'balance_after' => (string) ($lockedBatch->current_base_balance ?? '0.0000'),
                'product_balance_after' => $productBalanceAfter,
                'reason' => $reason ?? "Returned {$containersCount} sealed container(s) of Batch {$lockedBatch->batch_number}",
                'recorded_by_user_id' => $actor->id,
                'created_at' => $now,
            ]);

            ($this->stockAlertService ?? app(InventoryStockAlertService::class))
                ->evaluateAfterDeduction($lockedProduct);

            return [
                'product' => $lockedProduct,
                'batch' => $lockedBatch,
                'deducted_base_qty' => $deductedBaseQty,
                'movement' => $movement,
            ];
        });
    }
}
