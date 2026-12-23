<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medications;

use App\Actions\Medications\AdministerScheduledDoseAction;
use App\Actions\Medications\SkipScheduledDoseAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medications\AdministerScheduledDoseRequest;
use App\Http\Requests\Medications\SkipScheduledDoseRequest;
use App\Models\ScheduledDose;
use App\Models\User;
use App\Transformers\DoseAdministrationTransformer;
use App\Transformers\MedicationOrderTransformer;
use App\Transformers\ScheduledDoseTransformer;
use Illuminate\Http\JsonResponse;

class ScheduledDoseController extends Controller
{
    /**
     * Confirm administration of a pending scheduled dose and deduct physical stock via FEFO.
     */
    public function administer(
        AdministerScheduledDoseRequest $request,
        ScheduledDose $scheduledDose,
        AdministerScheduledDoseAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');

        $result = $action->execute(
            scheduledDose: $scheduledDose,
            actor: $actor,
            data: $request->validated(),
            idempotencyKey: is_string($idempotencyKey) ? $idempotencyKey : null,
        );

        return response()->json([
            'message' => __('Scheduled medication dose administered and stock deducted successfully.'),
            'data' => ScheduledDoseTransformer::item($result['scheduled_dose']),
            'medication_order' => MedicationOrderTransformer::item($result['medication_order']),
            'dose_administration' => DoseAdministrationTransformer::item($result['dose_administration']),
            'inventory' => [
                'total_deducted' => $result['deduction']['total_deducted'],
                'remaining_stock' => $result['deduction']['remaining_stock'],
                'batches_depleted' => count($result['deduction']['batches_affected']),
            ],
        ]);
    }

    /**
     * Skip a pending scheduled dose with a clinical reason (zero stock deduction).
     */
    public function skip(
        SkipScheduledDoseRequest $request,
        ScheduledDose $scheduledDose,
        SkipScheduledDoseAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $result = $action->execute(
            scheduledDose: $scheduledDose,
            actor: $actor,
            reason: (string) $request->validated('reason'),
        );

        return response()->json([
            'message' => __('Scheduled medication dose marked as skipped.'),
            'data' => ScheduledDoseTransformer::item($result['scheduled_dose']),
            'medication_order' => MedicationOrderTransformer::item($result['medication_order']),
        ]);
    }
}
