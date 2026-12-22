<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reproductive;

use App\Actions\Reproductive\CreateReproductiveCaseAction;
use App\Actions\Reproductive\DeleteReproductiveCaseAction;
use App\Actions\Reproductive\UpdateReproductiveCaseAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reproductive\CreateReproductiveCaseRequest;
use App\Http\Requests\Reproductive\UpdateReproductiveCaseRequest;
use App\Models\Patient;
use App\Models\ReproductiveCase;
use App\Services\Media\MediaService;
use App\Services\Reproductive\ReproductiveCaseQueryService;
use App\Transformers\ReproductiveCaseTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReproductiveCaseController extends Controller
{
    public function index(Request $request, ReproductiveCaseQueryService $queryService): JsonResponse
    {
        $cases = $queryService->filteredQuery($request->query())->get();

        return response()->json([
            'data' => ReproductiveCaseTransformer::items($cases),
            'kpis' => $queryService->kpis(),
        ]);
    }

    public function forPatient(Patient $patient, ReproductiveCaseQueryService $queryService): JsonResponse
    {
        $cases = $queryService->filteredQuery(['patient_id' => $patient->id])->get();

        return response()->json([
            'data' => ReproductiveCaseTransformer::items($cases),
        ]);
    }

    public function store(CreateReproductiveCaseRequest $request, CreateReproductiveCaseAction $action): JsonResponse
    {
        $reproductiveCase = $action->execute($request->toDTO());
        $reproductiveCase->load(['patient.client', 'sirePatient', 'attendingVet']);

        return response()->json([
            'data' => ReproductiveCaseTransformer::item($reproductiveCase),
        ], 201);
    }

    public function show(ReproductiveCase $reproductiveCase, MediaService $mediaService): JsonResponse
    {
        $reproductiveCase->load([
            'patient.client',
            'sirePatient',
            'attendingVet',
            'visits.veterinarian',
            'visits.signedByUser',
            'visits.doseAdministrations.product',
            'visits.doseAdministrations.administeredBy',
        ]);

        $mediaService->attachImagesToReproductiveVisits($reproductiveCase->visits);

        return response()->json([
            'data' => ReproductiveCaseTransformer::item($reproductiveCase),
        ]);
    }

    public function update(
        ReproductiveCase $reproductiveCase,
        UpdateReproductiveCaseRequest $request,
        UpdateReproductiveCaseAction $action
    ): JsonResponse {
        $updated = $action->execute($reproductiveCase, $request->toDTO());
        $updated->load(['patient.client', 'sirePatient', 'attendingVet']);

        return response()->json([
            'data' => ReproductiveCaseTransformer::item($updated),
        ]);
    }

    public function destroy(ReproductiveCase $reproductiveCase, DeleteReproductiveCaseAction $action): JsonResponse
    {
        try {
            $action->execute($reproductiveCase);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['message' => 'Reproductive case deleted successfully.']);
    }
}
