<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\CarePlan;

use App\Actions\CarePlan\CreateClinicServiceAction;
use App\Actions\CarePlan\DeleteClinicServiceAction;
use App\Actions\CarePlan\UpdateClinicServiceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\CarePlan\ManageClinicServiceRequest;
use App\Models\ClinicService;
use App\Transformers\ClinicServiceTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClinicServiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $onlyActive = $request->boolean('active_only', true);

        $services = ClinicService::query()
            ->with('tax')
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => ClinicServiceTransformer::items($services),
        ]);
    }

    public function store(
        ManageClinicServiceRequest $request,
        CreateClinicServiceAction $action,
    ): JsonResponse {
        $service = $action->execute($request->validated());

        return response()->json([
            'message' => __('Clinic service created successfully.'),
            'data' => ClinicServiceTransformer::item($service),
        ], 201);
    }

    public function update(
        ManageClinicServiceRequest $request,
        ClinicService $clinicService,
        UpdateClinicServiceAction $action,
    ): JsonResponse {
        $service = $action->execute($clinicService, $request->validated());

        return response()->json([
            'message' => __('Clinic service updated successfully.'),
            'data' => ClinicServiceTransformer::item($service),
        ]);
    }

    public function destroy(
        ManageClinicServiceRequest $request,
        ClinicService $clinicService,
        DeleteClinicServiceAction $action,
    ): JsonResponse {
        $action->execute($clinicService);

        return response()->json([
            'message' => __('Clinic service archived successfully.'),
        ]);
    }
}
