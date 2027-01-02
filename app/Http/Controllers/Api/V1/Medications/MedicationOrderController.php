<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medications;

use App\Actions\Medications\CreateMedicationOrderAction;
use App\Actions\Medications\DiscontinueMedicationOrderAction;
use App\Enums\MedicationOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medications\CreateMedicationOrderRequest;
use App\Http\Requests\Medications\DiscontinueMedicationOrderRequest;
use App\Models\ClinicalCase;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\User;
use App\Services\Medications\MedicationRecordQueryService;
use App\Transformers\DoseAdministrationTransformer;
use App\Transformers\MedicationOrderTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicationOrderController extends Controller
{
    /**
     * List clinic-wide medication orders with filtering, sorting, and pagination.
     */
    public function clinicIndex(Request $request, MedicationRecordQueryService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $perPage = max(1, min(100, (int) $request->query('per_page', 20)));

        $result = $service->query(
            user: $actor,
            filters: $request->only([
                'search',
                'status',
                'scope',
                'due_filter',
                'prescriber_id',
                'sort_by',
                'sort_dir',
            ]),
            perPage: $perPage,
        );

        $paginator = $result['paginator'];

        return response()->json([
            'data' => MedicationOrderTransformer::items(collect($paginator->items())),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'stats' => $result['stats'],
            'filters' => $result['filters'],
        ]);
    }

    /**
     * List medication orders for a clinical case, along with active medications across the patient's cases.
     */
    public function index(ClinicalCase $case): JsonResponse
    {
        $orders = $case->medicationOrders()
            ->with([
                'clinicalCase',
                'product',
                'prescribedBy',
                'discontinuedBy',
                'scheduledDoses.administeredBy',
                'scheduledDoses.skippedBy',
            ])
            ->get();

        $activePatientMedications = MedicationOrder::query()
            ->where('patient_id', $case->patient_id)
            ->where('status', MedicationOrderStatus::Active)
            ->whereHas('clinicalCase')
            ->with(['clinicalCase', 'product', 'prescribedBy', 'scheduledDoses'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (MedicationOrder $order) use ($case): array {
                $payload = MedicationOrderTransformer::item($order);
                $payload['is_current_case'] = (string) $order->case_id === (string) $case->id;

                return $payload;
            })
            ->values()
            ->all();

        return response()->json([
            'data' => MedicationOrderTransformer::items($orders),
            'active_patient_medications' => $activePatientMedications,
        ]);
    }

    /**
     * Create a new medication course, administer dose #1 immediately, and schedule remaining doses.
     */
    public function store(
        CreateMedicationOrderRequest $request,
        ClinicalCase $case,
        CreateMedicationOrderAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');

        $result = $action->execute(
            case: $case,
            actor: $actor,
            data: $request->validated(),
            idempotencyKey: is_string($idempotencyKey) ? $idempotencyKey : null,
        );

        return response()->json([
            'message' => __('Medication course created and first dose administered successfully.'),
            'data' => MedicationOrderTransformer::item($result['medication_order']),
            'first_dose_administration' => DoseAdministrationTransformer::item($result['first_dose_administration']),
            'inventory' => [
                'total_deducted' => $result['deduction']['total_deducted'],
                'remaining_stock' => $result['deduction']['remaining_stock'],
                'batches_depleted' => count($result['deduction']['batches_affected']),
            ],
        ], 201);
    }

    /**
     * Discontinue an active medication course, cancelling only remaining pending doses.
     */
    public function discontinue(
        DiscontinueMedicationOrderRequest $request,
        MedicationOrder $medicationOrder,
        DiscontinueMedicationOrderAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updatedOrder = $action->execute(
            medicationOrder: $medicationOrder,
            actor: $actor,
            reason: (string) $request->validated('reason'),
        );

        return response()->json([
            'message' => __('Medication course discontinued and remaining pending doses cancelled.'),
            'data' => MedicationOrderTransformer::item($updatedOrder),
        ]);
    }

    /**
     * List all active medication courses across all cases for a patient (duplicate-therapy safety check).
     */
    public function activeForPatient(Patient $patient): JsonResponse
    {
        $orders = $patient->activeMedicationOrders()
            ->with(['clinicalCase', 'product', 'prescribedBy', 'scheduledDoses'])
            ->get();

        return response()->json([
            'data' => MedicationOrderTransformer::items($orders),
        ]);
    }
}
