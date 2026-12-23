<?php

declare(strict_types=1);

namespace App\Actions\Medications;

use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Enums\StockMovementType;
use App\Models\DoseAdministration;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\ScheduledDose;
use App\Models\User;
use App\Models\Visit;
use App\Services\Inventory\BatchDeductionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdministerScheduledDoseAction
{
    public function __construct(
        private readonly BatchDeductionService $deductionService,
    ) {}

    /**
     * Confirm administration of a pending scheduled dose, deduct stock via FEFO,
     * and auto-complete the parent medication order if no pending doses remain.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     scheduled_dose: ScheduledDose,
     *     medication_order: MedicationOrder,
     *     dose_administration: DoseAdministration,
     *     deduction: array<string, mixed>
     * }
     *
     * @throws ValidationException
     */
    public function execute(
        ScheduledDose $scheduledDose,
        User $actor,
        array $data = [],
        ?string $idempotencyKey = null,
    ): array {
        $visitId = isset($data['visit_id']) && $data['visit_id'] !== '' ? (string) $data['visit_id'] : null;

        if ($visitId !== null) {
            $visit = Visit::query()->where('case_id', $scheduledDose->case_id)->find($visitId);
            if (! $visit instanceof Visit) {
                throw ValidationException::withMessages([
                    'visit_id' => __('The selected visit does not belong to this clinical case.'),
                ]);
            }
            if ($visit->is_signed) {
                throw ValidationException::withMessages([
                    'visit_id' => __('Clinical visit is signed and locked. Medication doses cannot be added to a signed visit.'),
                ]);
            }
        }

        $administeredAt = isset($data['administered_at']) && $data['administered_at'] !== ''
            ? Carbon::parse((string) $data['administered_at'])->utc()
            : now()->utc();

        return DB::connection('tenant')->transaction(function () use (
            $scheduledDose,
            $actor,
            $data,
            $visitId,
            $administeredAt,
            $idempotencyKey,
        ): array {
            $lockedDose = ScheduledDose::query()
                ->where('id', $scheduledDose->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOrder = MedicationOrder::query()
                ->with('clinicalCase')
                ->where('id', $lockedDose->medication_order_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDose->status !== ScheduledDoseStatus::Pending) {
                throw ValidationException::withMessages([
                    'scheduled_dose' => __("Scheduled dose cannot be administered because its status is ':status'.", [
                        'status' => __(ucfirst($lockedDose->status->value)),
                    ]),
                ]);
            }

            if ($lockedOrder->status !== MedicationOrderStatus::Active) {
                throw ValidationException::withMessages([
                    'medication_order' => __("Medication order is ':status' and can no longer be administered.", [
                        'status' => __(ucfirst($lockedOrder->status->value)),
                    ]),
                ]);
            }

            $product = InventoryProduct::query()->findOrFail($lockedDose->product_id);
            $doseAmount = isset($data['dose_amount_base_units']) && (float) $data['dose_amount_base_units'] > 0
                ? number_format((float) $data['dose_amount_base_units'], 4, '.', '')
                : number_format((float) $lockedOrder->dose_amount_base_units, 4, '.', '');
            $route = isset($data['route_administered']) && $data['route_administered'] !== ''
                ? (string) $data['route_administered']
                : $lockedOrder->route;
            $clinicalNotes = isset($data['clinical_notes']) && $data['clinical_notes'] !== ''
                ? (string) $data['clinical_notes']
                : null;

            $doseAdministration = DoseAdministration::query()->create([
                'case_id' => $lockedDose->case_id,
                'visit_id' => $visitId,
                'patient_id' => $lockedDose->patient_id,
                'product_id' => $product->id,
                'administered_by_user_id' => $actor->id,
                'dose_amount_base_units' => $doseAmount,
                'route_administered' => $route,
                'clinical_notes' => $clinicalNotes,
            ]);

            $caseNumber = $lockedOrder->clinicalCase?->case_number ?? $lockedDose->case_id;
            $reason = "Case #{$caseNumber}: Course dose #{$lockedDose->sequence_number}/{$lockedOrder->total_doses} — {$doseAmount} {$product->base_unit->value}"
                .($route !== null ? " via {$route}" : '');

            $ledgerIdempotencyKey = ($idempotencyKey !== null && Str::isUuid($idempotencyKey))
                ? $idempotencyKey
                : null;

            $deduction = $this->deductionService->deduct(
                product: $product,
                doseAmountBaseUnits: $doseAmount,
                actor: $actor,
                movementType: StockMovementType::DoseAdministration,
                reason: $reason,
                idempotencyKey: $ledgerIdempotencyKey,
            );

            $lockedDose->update([
                'status' => ScheduledDoseStatus::Administered,
                'dose_administration_id' => $doseAdministration->id,
                'administered_at' => $administeredAt,
                'administered_by_user_id' => $actor->id,
            ]);

            $hasRemainingPending = ScheduledDose::query()
                ->where('medication_order_id', $lockedOrder->id)
                ->where('status', ScheduledDoseStatus::Pending->value)
                ->exists();

            if (! $hasRemainingPending) {
                $lockedOrder->update([
                    'status' => MedicationOrderStatus::Completed,
                ]);
            }

            $lockedDose->load(['administeredBy', 'skippedBy', 'product']);
            $lockedOrder->load(['product', 'prescribedBy', 'discontinuedBy', 'clinicalCase']);
            $doseAdministration->load(['product', 'administeredBy']);

            return [
                'scheduled_dose' => $lockedDose,
                'medication_order' => $lockedOrder,
                'dose_administration' => $doseAdministration,
                'deduction' => $deduction,
            ];
        });
    }
}
