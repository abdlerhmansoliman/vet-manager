<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\DTOs\Inventory\ReceiveStockDTO;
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

class ReceiveStockAction
{
    public function __construct(
        private readonly ?InventoryStockAlertService $stockAlertService = null,
    ) {}

    /**
     * Receive a batch of containers into pharmaceutical inventory.
     *
     * @return array{batch: InventoryBatch, containers_count: int, total_received: string, total_stock: string}
     */
    public function execute(ReceiveStockDTO $dto, User $actor): array
    {
        return DB::connection('tenant')->transaction(function () use ($dto, $actor): array {
            $product = InventoryProduct::query()
                ->where('id', $dto->productId)
                ->lockForUpdate()
                ->firstOrFail();

            // Default base_quantity_per_container to packaging_factor if omitted
            $baseQuantityPerContainer = $dto->baseQuantityPerContainer;
            if ($baseQuantityPerContainer === null || bccomp((string) $baseQuantityPerContainer, '0.0000', 4) <= 0) {
                $baseQuantityPerContainer = (string) $product->packaging_factor;
            }
            if (bccomp((string) $baseQuantityPerContainer, '0.0000', 4) <= 0) {
                $baseQuantityPerContainer = '1.0000';
            }

            // Calculate cost_per_base_unit from package_buy_price if provided
            $costPerBaseUnit = $dto->costPerBaseUnit;
            if ($costPerBaseUnit === null && $dto->packageBuyPrice !== null) {
                $factor = bccomp((string) $product->packaging_factor, '0.0000', 4) > 0
                    ? (string) $product->packaging_factor
                    : $baseQuantityPerContainer;

                $costPerBaseUnit = bcdiv($dto->packageBuyPrice, $factor, 4);
            }

            $totalReceived = bcmul((string) $dto->containersCount, $baseQuantityPerContainer, 4);

            $batch = InventoryBatch::query()
                ->where('product_id', $product->id)
                ->where('batch_number', $dto->batchNumber)
                ->lockForUpdate()
                ->first();

            if ($batch instanceof InventoryBatch) {
                $batch->initial_base_quantity = bcadd((string) $batch->initial_base_quantity, $totalReceived, 4);
                $batch->current_base_balance = bcadd((string) $batch->current_base_balance, $totalReceived, 4);
                if ($costPerBaseUnit !== null) {
                    $batch->cost_per_base_unit = $costPerBaseUnit;
                }
                $batch->save();
                $startingIndex = $batch->containers()->count() + 1;
            } else {
                $batch = InventoryBatch::query()->create([
                    'product_id' => $product->id,
                    'source_type' => ($dto->sourceType ?? StockSourceType::QtyAdjust)->value,
                    'batch_number' => $dto->batchNumber,
                    'expiration_date' => $dto->expirationDate,
                    'cost_per_base_unit' => $costPerBaseUnit,
                    'initial_base_quantity' => $totalReceived,
                    'current_base_balance' => $totalReceived,
                ]);
                $startingIndex = 1;
            }

            $firstContainerId = null;
            for ($i = 0; $i < $dto->containersCount; $i++) {
                $containerSeq = $startingIndex + $i;
                $container = InventoryContainer::query()->create([
                    'product_id' => $product->id,
                    'batch_id' => $batch->id,
                    'container_identifier' => "{$dto->batchNumber} #{$containerSeq}",
                    'initial_base_quantity' => $baseQuantityPerContainer,
                    'current_base_balance' => $baseQuantityPerContainer,
                    'status' => ContainerStatus::Sealed,
                ]);
                $firstContainerId ??= $container->id;
            }

            InventoryMovementLedger::query()->create([
                'operation_id' => $dto->operationId,
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'container_id' => $dto->containersCount === 1 ? $firstContainerId : null,
                'movement_type' => $dto->movementType ?? StockMovementType::Receive,
                'source_type' => ($dto->sourceType ?? StockSourceType::QtyAdjust)->value,
                'quantity' => $totalReceived,
                'balance_after' => $batch->current_base_balance,
                'reason' => $dto->reason ?? "Received {$dto->containersCount} container(s) of Batch {$dto->batchNumber}",
                'recorded_by_user_id' => $actor->id,
                'created_at' => now(),
            ]);

            ($this->stockAlertService ?? app(InventoryStockAlertService::class))
                ->evaluateAfterReplenishment($product);

            return [
                'batch' => $batch,
                'containers_count' => $dto->containersCount,
                'total_received' => $totalReceived,
                'total_stock' => $product->calculateTotalStock(),
            ];
        });
    }
}
