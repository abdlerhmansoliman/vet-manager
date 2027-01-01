<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Enums\StockSourceType;
use App\Models\InventoryMovementLedger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListInventoryMovementsAction
{
    /**
     * Query paginated immutable inventory ledger movements with optional filters.
     *
     * @param  array<string, mixed>  $filters
     */
    public function execute(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $allowedSorts = ['created_at', 'movement_type', 'quantity', 'balance_after'];
        $sortBy = in_array((string) ($filters['sort_by'] ?? ''), $allowedSorts, true)
            ? (string) $filters['sort_by']
            : 'created_at';
        $sortDir = strtolower((string) ($filters['sort_dir'] ?? '')) === 'asc' ? 'asc' : 'desc';

        $query = InventoryMovementLedger::query()
            ->with([
                'product:id,name,sku,base_unit,is_controlled',
                'batch:id,batch_number,expiration_date',
                'container:id,container_identifier',
                'recordedBy:id,name',
                'witnessedBy:id,name',
            ])
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id', $sortDir);

        if (! empty($filters['product_id'])) {
            $query->where('product_id', (string) $filters['product_id']);
        }

        if (! empty($filters['movement_type'])) {
            $type = StockMovementType::tryFrom((string) $filters['movement_type']);
            if ($type !== null) {
                $query->where('movement_type', $type->value);
            }
        }

        if (! empty($filters['source_type'])) {
            $source = StockSourceType::tryFrom((string) $filters['source_type']);
            if ($source !== null) {
                $query->where('source_type', $source->value);
            }
        }

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }

        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($q) use ($search): void {
                $q->where('reason', 'like', $search)
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', $search)->orWhere('sku', 'like', $search))
                    ->orWhereHas('batch', fn ($bq) => $bq->where('batch_number', 'like', $search));
            });
        }

        return $query->paginate(max(1, min($perPage, 100)))->withQueryString();
    }

    /**
     * Transform a ledger record into a consistent API/Inertia array.
     *
     * @return array<string, mixed>
     */
    public function formatItem(InventoryMovementLedger $ledger): array
    {
        $type = $ledger->movement_type instanceof StockMovementType
            ? $ledger->movement_type
            : StockMovementType::tryFrom((string) $ledger->movement_type);

        $unit = $ledger->product?->base_unit;
        $unitValue = is_object($unit) ? $unit->value : (string) ($unit ?? '');

        $sourceType = $ledger->source_type instanceof StockSourceType
            ? $ledger->source_type->value
            : ($ledger->source_type ?: match ($type) {
                StockMovementType::Dispense => StockSourceType::SalesInvoice->value,
                StockMovementType::DoseAdministration => StockSourceType::DoseAdministration->value,
                StockMovementType::WastageDiscard => StockSourceType::ManualWaste->value,
                StockMovementType::PurchaseReturn => StockSourceType::PurchaseReturn->value,
                StockMovementType::AuditAdjustment => StockSourceType::QtyAdjust->value,
                default => null,
            });

        return [
            'id' => $ledger->id,
            'movement_type' => $type?->value ?? (string) $ledger->movement_type,
            'source_type' => $sourceType,
            'is_deduction' => $type?->isDeduction() ?? false,
            'quantity' => (string) $ledger->quantity,
            'balance_after' => (string) $ledger->balance_after,
            'product_balance_after' => $ledger->product_balance_after !== null ? (string) $ledger->product_balance_after : null,
            'reason' => $ledger->reason,
            'created_at' => $ledger->created_at?->toIso8601String(),
            'created_at_formatted' => $ledger->created_at?->format('Y-m-d H:i'),
            'product' => $ledger->product ? [
                'id' => $ledger->product->id,
                'name' => $ledger->product->name,
                'sku' => $ledger->product->sku,
                'base_unit' => $unitValue,
                'is_controlled' => (bool) $ledger->product->is_controlled,
            ] : null,
            'batch' => $ledger->batch ? [
                'id' => $ledger->batch->id,
                'batch_number' => $ledger->batch->batch_number,
                'expiration_date' => $ledger->batch->expiration_date?->format('Y-m-d'),
            ] : null,
            'container_identifier' => $ledger->container?->container_identifier,
            'recorded_by' => $ledger->recordedBy?->name,
            'witnessed_by' => $ledger->witnessedBy?->name,
        ];
    }
}
