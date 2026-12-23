<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\Enums\StockMovementType;
use App\Models\DoseAdministration;
use App\Models\InventoryProduct;
use App\Models\ReproductiveVisit;
use App\Models\User;
use App\Services\Inventory\BatchDeductionService;
use Illuminate\Support\Facades\DB;

class AdministerReproductiveDoseAction
{
    public function __construct(
        private readonly BatchDeductionService $deductionService
    ) {}

    /**
     * @return array{dose_administration: DoseAdministration, product: InventoryProduct, deduction: array<string, mixed>}
     */
    public function execute(
        ReproductiveVisit $visit,
        User $actor,
        string $productId,
        float|string $doseAmountInput,
        ?string $routeAdministered = null,
        ?string $clinicalNotes = null,
        ?string $idempotencyKey = null
    ): array {
        if ($visit->is_signed) {
            throw new \DomainException(__('Reproductive visit is signed and locked (is_signed=true). Medication doses cannot be added.'));
        }

        $case = $visit->reproductiveCase()->firstOrFail();
        $doseAmount = number_format((float) $doseAmountInput, 4, '.', '');

        return DB::connection('tenant')->transaction(function () use (
            $visit,
            $case,
            $actor,
            $productId,
            $doseAmount,
            $routeAdministered,
            $clinicalNotes,
            $idempotencyKey
        ): array {
            $product = InventoryProduct::query()->findOrFail($productId);

            $doseAdministration = DoseAdministration::query()->create([
                'case_id' => null,
                'visit_id' => null,
                'reproductive_case_id' => $case->id,
                'reproductive_visit_id' => $visit->id,
                'patient_id' => $case->patient_id,
                'product_id' => $product->id,
                'administered_by_user_id' => $actor->id,
                'dose_amount_base_units' => $doseAmount,
                'route_administered' => $routeAdministered,
                'clinical_notes' => $clinicalNotes,
            ]);

            $reason = "Reproductive #{$case->case_number} (Visit #{$visit->visit_number}): Administered {$doseAmount} {$product->base_unit->value}".($routeAdministered ? " via {$routeAdministered}" : '');
            $deduction = $this->deductionService->deduct(
                product: $product,
                doseAmountBaseUnits: $doseAmount,
                actor: $actor,
                movementType: StockMovementType::DoseAdministration,
                reason: $reason,
                idempotencyKey: $idempotencyKey
            );

            return [
                'dose_administration' => $doseAdministration,
                'product' => $product,
                'deduction' => $deduction,
            ];
        });
    }
}
