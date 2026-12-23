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

class DiscontinueMedicationOrderAction
{
    /**
     * Discontinue an active medication order, cancelling only remaining pending doses
     * while preserving all administered and skipped history.
     *
     * @throws ValidationException
     */
    public function execute(
        MedicationOrder $medicationOrder,
        User $actor,
        string $reason,
    ): MedicationOrder {
        return DB::connection('tenant')->transaction(function () use ($medicationOrder, $actor, $reason): MedicationOrder {
            $lockedOrder = MedicationOrder::query()
                ->where('id', $medicationOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== MedicationOrderStatus::Active) {
                throw ValidationException::withMessages([
                    'medication_order' => __("Medication order cannot be discontinued because its status is ':status'.", [
                        'status' => __(ucfirst($lockedOrder->status->value)),
                    ]),
                ]);
            }

            $now = now()->utc();

            $lockedOrder->update([
                'status' => MedicationOrderStatus::Discontinued,
                'discontinued_at' => $now,
                'discontinued_by_user_id' => $actor->id,
                'discontinuation_reason' => trim($reason),
            ]);

            ScheduledDose::query()
                ->where('medication_order_id', $lockedOrder->id)
                ->where('status', ScheduledDoseStatus::Pending->value)
                ->update([
                    'status' => ScheduledDoseStatus::Cancelled->value,
                    'updated_at' => $now,
                ]);

            return $lockedOrder->load([
                'clinicalCase',
                'product',
                'prescribedBy',
                'discontinuedBy',
                'scheduledDoses.administeredBy',
                'scheduledDoses.skippedBy',
            ]);
        });
    }
}
