<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reproductive;

use App\Actions\Reproductive\AdministerReproductiveDoseAction;
use App\Actions\Reproductive\CreateReproductiveVisitAction;
use App\Actions\Reproductive\DeleteReproductiveVisitAction;
use App\Actions\Reproductive\SignReproductiveVisitAction;
use App\Actions\Reproductive\UpdateReproductiveVisitAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reproductive\AdministerReproductiveDoseRequest;
use App\Http\Requests\Reproductive\CreateReproductiveVisitRequest;
use App\Http\Requests\Reproductive\UpdateReproductiveVisitRequest;
use App\Http\Requests\Reproductive\UploadReproductiveUltrasoundRequest;
use App\Models\Image;
use App\Models\ReproductiveCase;
use App\Models\ReproductiveVisit;
use App\Models\User;
use App\Services\Media\MediaService;
use App\Transformers\DoseAdministrationTransformer;
use App\Transformers\ImageTransformer;
use App\Transformers\ReproductiveVisitTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReproductiveVisitController extends Controller
{
    public function store(
        ReproductiveCase $reproductiveCase,
        CreateReproductiveVisitRequest $request,
        CreateReproductiveVisitAction $action
    ): JsonResponse {
        $visit = $action->execute($reproductiveCase, $request->toDTO());
        $visit->load(['veterinarian', 'signedByUser']);

        return response()->json([
            'data' => ReproductiveVisitTransformer::item($visit),
        ], 201);
    }

    public function show(ReproductiveVisit $reproductiveVisit, MediaService $mediaService): JsonResponse
    {
        $reproductiveVisit->load([
            'veterinarian',
            'signedByUser',
            'doseAdministrations.product',
            'doseAdministrations.administeredBy',
        ]);

        $reproductiveVisit->setRelation('images', $mediaService->getImagesForModel($reproductiveVisit));

        return response()->json([
            'data' => ReproductiveVisitTransformer::item($reproductiveVisit),
        ]);
    }

    public function update(
        ReproductiveVisit $reproductiveVisit,
        UpdateReproductiveVisitRequest $request,
        UpdateReproductiveVisitAction $action
    ): JsonResponse {
        try {
            $updated = $action->execute($reproductiveVisit, $request->toDTO());
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $updated->load(['veterinarian', 'signedByUser']);

        return response()->json([
            'data' => ReproductiveVisitTransformer::item($updated),
        ]);
    }

    public function sign(
        ReproductiveVisit $reproductiveVisit,
        Request $request,
        SignReproductiveVisitAction $action
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $signed = $action->execute($reproductiveVisit, $actor);
        $signed->load(['veterinarian', 'signedByUser']);

        return response()->json([
            'data' => ReproductiveVisitTransformer::item($signed),
        ]);
    }

    public function destroy(ReproductiveVisit $reproductiveVisit, DeleteReproductiveVisitAction $action): JsonResponse
    {
        try {
            $action->execute($reproductiveVisit);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['message' => 'Reproductive visit deleted successfully.']);
    }

    public function images(ReproductiveVisit $reproductiveVisit, MediaService $mediaService): JsonResponse
    {
        $images = $mediaService->getImagesForModel($reproductiveVisit);

        return response()->json([
            'data' => ImageTransformer::items($images),
        ]);
    }

    public function uploadImage(
        ReproductiveVisit $reproductiveVisit,
        UploadReproductiveUltrasoundRequest $request,
        MediaService $mediaService
    ): JsonResponse {
        if ($reproductiveVisit->is_signed) {
            return response()->json(['message' => 'Reproductive visit is signed and locked.'], 409);
        }

        $image = $mediaService->uploadForReproductiveVisit(
            visit: $reproductiveVisit,
            file: $request->file('file'),
            title: $request->input('title')
        );

        return response()->json([
            'message' => 'Ultrasound image uploaded successfully.',
            'data' => ImageTransformer::item($image),
        ], 201);
    }

    public function deleteImage(
        ReproductiveVisit $reproductiveVisit,
        Image $image,
        MediaService $mediaService
    ): JsonResponse {
        if ($reproductiveVisit->is_signed) {
            return response()->json(['message' => 'Reproductive visit is signed and locked.'], 409);
        }

        if (
            (string) $image->imageable_id !== (string) $reproductiveVisit->id
            || ! in_array($image->imageable_type, ['reproductive_visits', ReproductiveVisit::class], true)
        ) {
            abort(404);
        }

        $mediaService->deleteImage($image);

        return response()->json(['message' => 'Ultrasound image deleted successfully.']);
    }

    public function administerDose(
        ReproductiveVisit $reproductiveVisit,
        AdministerReproductiveDoseRequest $request,
        AdministerReproductiveDoseAction $action
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $result = $action->execute(
                visit: $reproductiveVisit,
                actor: $actor,
                productId: (string) $request->input('product_id'),
                doseAmountInput: $request->input('dose_amount_base_units'),
                routeAdministered: $request->input('route_administered'),
                clinicalNotes: $request->input('clinical_notes'),
                idempotencyKey: $request->header('Idempotency-Key'),
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json([
            'message' => 'Medication dose administered and batch stock deducted successfully.',
            'data' => DoseAdministrationTransformer::item($result['dose_administration']),
            'inventory' => [
                'total_deducted' => $result['deduction']['total_deducted'],
                'remaining_stock' => $result['deduction']['remaining_stock'],
                'batches_depleted' => count($result['deduction']['batches_affected']),
            ],
        ], 201);
    }
}
