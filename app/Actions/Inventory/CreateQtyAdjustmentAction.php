<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\DTOs\Inventory\ReceiveStockDTO;
use App\Enums\QtyAdjustmentType;
use App\Enums\StockMovementType;
use App\Enums\StockSourceType;
use App\Models\InventoryBatch;
use App\Models\InventoryProduct;
use App\Models\QtyAdjustment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateQtyAdjustmentAction
{
    public function __construct(
        private readonly ReceiveStockAction $receiveStockAction,
        private readonly DeductBatchContainersAction $deductBatchAction,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): QtyAdjustment
    {
        return DB::connection('tenant')->transaction(function () use ($data, $actor): QtyAdjustment {
            $type = $data['adjustment_type'] instanceof QtyAdjustmentType
                ? $data['adjustment_type']
                : QtyAdjustmentType::from((string) $data['adjustment_type']);

            $product = InventoryProduct::query()
                ->where('id', (string) $data['product_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $containersCount = (int) $data['containers_count'];
            $reason = trim((string) $data['reason']);
            $adjustmentId = (string) Str::uuid();

            if ($type === QtyAdjustmentType::Decrease) {
                $batch = InventoryBatch::query()
                    ->where('id', (string) $data['inventory_batch_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($batch->product_id !== $product->id) {
                    throw ValidationException::withMessages([
                        'inventory_batch_id' => [__('Selected batch does not belong to the specified product.')],
                    ]);
                }

                $deductResult = $this->deductBatchAction->execute(
                    product: $product,
                    batch: $batch,
                    containersCount: $containersCount,
                    actor: $actor,
                    operationId: $adjustmentId,
                    idempotencyKey: $adjustmentId,
                    reason: $reason,
                    movementType: StockMovementType::AuditAdjustment,
                    sourceType: StockSourceType::QtyAdjust,
                );

                $deductedQty = $deductResult['deducted_base_qty'];
                $perContainer = bcdiv($deductedQty, (string) $containersCount, 4);

                $adjustment = QtyAdjustment::query()->create([
                    'id' => $adjustmentId,
                    'product_id' => $product->id,
                    'inventory_batch_id' => $batch->id,
                    'adjustment_type' => $type,
                    'batch_number' => $batch->batch_number,
                    'expiration_date' => $batch->expiration_date?->format('Y-m-d'),
                    'containers_count' => $containersCount,
                    'base_quantity_per_container' => $perContainer,
                    'total_base_quantity' => $deductedQty,
                    'unit_cost' => null,
                    'reason' => $reason,
                    'recorded_by_user_id' => $actor->id,
                ]);

                return $adjustment->load(['product', 'inventoryBatch', 'recordedBy']);
            }

            // OpeningStock or Increase
            $basePerContainer = isset($data['base_quantity_per_container']) && (string) $data['base_quantity_per_container'] !== ''
                ? bcadd((string) $data['base_quantity_per_container'], '0', 4)
                : (string) ($product->packaging_factor ?? '1.0000');

            if (bccomp($basePerContainer, '0.0000', 4) <= 0) {
                $basePerContainer = '1.0000';
            }

            $unitCost = isset($data['unit_cost']) && (string) $data['unit_cost'] !== ''
                ? bcadd((string) $data['unit_cost'], '0', 4)
                : null;

            $receiveResult = $this->receiveStockAction->execute(
                new ReceiveStockDTO(
                    productId: (string) $product->id,
                    batchNumber: strtoupper(trim((string) $data['batch_number'])),
                    expirationDate: (string) $data['expiration_date'],
                    packageBuyPrice: $unitCost,
                    containersCount: $containersCount,
                    baseQuantityPerContainer: $basePerContainer,
                    operationId: $adjustmentId,
                    sourceType: StockSourceType::QtyAdjust,
                    movementType: StockMovementType::AuditAdjustment,
                    reason: $reason,
                ),
                $actor,
            );

            /** @var InventoryBatch $batch */
            $batch = $receiveResult['batch'];

            $adjustment = QtyAdjustment::query()->create([
                'id' => $adjustmentId,
                'product_id' => $product->id,
                'inventory_batch_id' => $batch->id,
                'adjustment_type' => $type,
                'batch_number' => $batch->batch_number,
                'expiration_date' => $batch->expiration_date?->format('Y-m-d'),
                'containers_count' => $containersCount,
                'base_quantity_per_container' => $basePerContainer,
                'total_base_quantity' => $receiveResult['total_received'],
                'unit_cost' => $unitCost,
                'reason' => $reason,
                'recorded_by_user_id' => $actor->id,
            ]);

            return $adjustment->load(['product', 'inventoryBatch', 'recordedBy']);
        });
    }
}
