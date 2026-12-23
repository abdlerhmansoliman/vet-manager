<?php

declare(strict_types=1);

namespace App\Actions\Medications;

use App\Enums\MedicationFrequency;
use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Enums\StockMovementType;
use App\Models\ClinicalCase;
use App\Models\DoseAdministration;
use App\Models\InventoryMovementLedger;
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

class CreateMedicationOrderAction
{
    public function __construct(
        private readonly BatchDeductionService $deductionService,
    ) {}

    /**
     * Create a medication course, administer the first dose immediately (with FEFO stock deduction),
     * and schedule remaining doses as pending at the same cadence from T0.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     medication_order: MedicationOrder,
     *     first_dose_administration: DoseAdministration,
     *     deduction: array<string, mixed>
     * }
     *
     * @throws ValidationException
     */
    public function execute(
        ClinicalCase $case,
        User $actor,
        array $data,
        ?string $idempotencyKey = null,
    ): array {
        $visitId = isset($data['visit_id']) && $data['visit_id'] !== '' ? (string) $data['visit_id'] : null;

        if ($visitId !== null) {
            $visit = Visit::query()->where('case_id', $case->id)->find($visitId);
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

        $frequency = $data['frequency'] instanceof MedicationFrequency
            ? $data['frequency']
            : MedicationFrequency::from((string) $data['frequency']);

        $durationDays = $frequency === MedicationFrequency::Once
            ? 1
            : max(1, (int) ($data['duration_days'] ?? 1));

        $intervalHours = $frequency->intervalHours();
        $totalDoses = $frequency->calculateTotalDoses($durationDays);
        $startedAt = isset($data['started_at']) && $data['started_at'] !== ''
            ? Carbon::parse((string) $data['started_at'])->utc()
            : now()->utc();

        $doseAmount = number_format((float) $data['dose_amount_base_units'], 4, '.', '');
        $route = isset($data['route']) && $data['route'] !== '' ? (string) $data['route'] : null;
        $instructions = isset($data['instructions']) && $data['instructions'] !== '' ? (string) $data['instructions'] : null;
        $orderId = isset($data['id']) && Str::isUuid((string) $data['id']) ? (string) $data['id'] : (string) Str::uuid();
        $firstDoseAdminId = isset($data['first_dose_administration_id']) && Str::isUuid((string) $data['first_dose_administration_id'])
            ? (string) $data['first_dose_administration_id']
            : (string) Str::uuid();
        $scheduledDoseIds = is_array($data['scheduled_dose_ids'] ?? null) ? array_values($data['scheduled_dose_ids']) : [];

        return DB::connection('tenant')->transaction(function () use (
            $case,
            $actor,
            $data,
            $visitId,
            $frequency,
            $durationDays,
            $intervalHours,
            $totalDoses,
            $startedAt,
            $doseAmount,
            $route,
            $instructions,
            $orderId,
            $firstDoseAdminId,
            $scheduledDoseIds,
            $idempotencyKey,
        ): array {
            $ledgerIdempotencyKey = ($idempotencyKey !== null && Str::isUuid($idempotencyKey))
                ? $idempotencyKey
                : null;

            if (
                $ledgerIdempotencyKey !== null
                && InventoryMovementLedger::query()->where('idempotency_key', $ledgerIdempotencyKey)->exists()
            ) {
                throw ValidationException::withMessages([
                    'idempotency_key' => __('This medication course request has already been processed.'),
                ]);
            }

            $product = InventoryProduct::query()->findOrFail((string) $data['product_id']);

            $order = MedicationOrder::query()->create([
                'id' => $orderId,
                'case_id' => $case->id,
                'patient_id' => $case->patient_id,
                'product_id' => $product->id,
                'prescribed_by_user_id' => $actor->id,
                'dose_amount_base_units' => $doseAmount,
                'route' => $route,
                'frequency' => $frequency,
                'interval_hours' => $intervalHours,
                'duration_days' => $durationDays,
                'total_doses' => $totalDoses,
                'started_at' => $startedAt,
                'status' => $totalDoses === 1
                    ? MedicationOrderStatus::Completed
                    : MedicationOrderStatus::Active,
                'instructions' => $instructions,
            ]);

            $firstDoseAdministration = DoseAdministration::query()->create([
                'id' => $firstDoseAdminId,
                'case_id' => $case->id,
                'visit_id' => $visitId,
                'patient_id' => $case->patient_id,
                'product_id' => $product->id,
                'administered_by_user_id' => $actor->id,
                'dose_amount_base_units' => $doseAmount,
                'route_administered' => $route,
                'clinical_notes' => $instructions,
            ]);

            $reason = "Case #{$case->case_number}: Course dose #1/{$totalDoses} — {$doseAmount} {$product->base_unit->value}"
                .($route !== null ? " via {$route}" : '');

            $deduction = $this->deductionService->deduct(
                product: $product,
                doseAmountBaseUnits: $doseAmount,
                actor: $actor,
                movementType: StockMovementType::DoseAdministration,
                reason: $reason,
                idempotencyKey: $ledgerIdempotencyKey,
            );

            for ($seq = 1; $seq <= $totalDoses; $seq++) {
                $scheduledAt = $seq === 1
                    ? $startedAt->copy()
                    : $startedAt->copy()->addHours(($seq - 1) * $intervalHours);

                $clientDoseId = $scheduledDoseIds[$seq - 1] ?? null;
                $doseId = is_string($clientDoseId) && Str::isUuid($clientDoseId)
                    ? $clientDoseId
                    : (string) Str::uuid();

                if ($seq === 1) {
                    ScheduledDose::query()->create([
                        'id' => $doseId,
                        'medication_order_id' => $order->id,
                        'case_id' => $case->id,
                        'patient_id' => $case->patient_id,
                        'product_id' => $product->id,
                        'sequence_number' => 1,
                        'scheduled_at' => $scheduledAt,
                        'status' => ScheduledDoseStatus::Administered,
                        'dose_administration_id' => $firstDoseAdministration->id,
                        'administered_at' => $startedAt,
                        'administered_by_user_id' => $actor->id,
                    ]);
                } else {
                    ScheduledDose::query()->create([
                        'id' => $doseId,
                        'medication_order_id' => $order->id,
                        'case_id' => $case->id,
                        'patient_id' => $case->patient_id,
                        'product_id' => $product->id,
                        'sequence_number' => $seq,
                        'scheduled_at' => $scheduledAt,
                        'status' => ScheduledDoseStatus::Pending,
                    ]);
                }
            }

            $order->load([
                'clinicalCase',
                'product',
                'prescribedBy',
                'discontinuedBy',
                'scheduledDoses.administeredBy',
                'scheduledDoses.skippedBy',
            ]);
            $firstDoseAdministration->load(['product', 'administeredBy']);

            return [
                'medication_order' => $order,
                'first_dose_administration' => $firstDoseAdministration,
                'deduction' => $deduction,
            ];
        });
    }
}
