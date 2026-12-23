<?php

declare(strict_types=1);

namespace App\Actions\Medications;

use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Models\MedicationOrder;
use App\Models\ScheduledDose;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SkipScheduledDoseAction
{
    /**
     * Skip a pending scheduled dose without deducting inventory,
     * and auto-complete the parent medication order if no pending doses remain.
     *
     * @return array{
     *     scheduled_dose: ScheduledDose,
     *     medication_order: MedicationOrder
     * }
     *
     * @throws ValidationException
     */
    public function execute(
        ScheduledDose $scheduledDose,
        User $actor,
        string $reason,
    ): array {
        return DB::connection('tenant')->transaction(function () use ($scheduledDose, $actor, $reason): array {
            $lockedDose = ScheduledDose::query()
                ->where('id', $scheduledDose->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOrder = MedicationOrder::query()
                ->where('id', $lockedDose->medication_order_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDose->status !== ScheduledDoseStatus::Pending) {
                throw ValidationException::withMessages([
                    'scheduled_dose' => __("Scheduled dose cannot be skipped because its status is ':status'.", [
                        'status' => __(ucfirst($lockedDose->status->value)),
                    ]),
                ]);
            }

            if ($lockedOrder->status !== MedicationOrderStatus::Active) {
                throw ValidationException::withMessages([
                    'medication_order' => __("Medication order is ':status' and cannot be modified.", [
                        'status' => __(ucfirst($lockedOrder->status->value)),
                    ]),
                ]);
            }

            $lockedDose->update([
                'status' => ScheduledDoseStatus::Skipped,
                'skipped_at' => now()->utc(),
                'skipped_by_user_id' => $actor->id,
                'skip_reason' => trim($reason),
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

            return [
                'scheduled_dose' => $lockedDose,
                'medication_order' => $lockedOrder,
            ];
        });
    }
}
