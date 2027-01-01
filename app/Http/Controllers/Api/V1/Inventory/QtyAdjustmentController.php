<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Actions\Inventory\CreateQtyAdjustmentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreQtyAdjustmentRequest;
use App\Models\QtyAdjustment;
use App\Models\User;
use App\Transformers\QtyAdjustmentTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QtyAdjustmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $productId = trim((string) $request->query('product_id', ''));
        $adjustmentType = trim((string) $request->query('adjustment_type', ''));

        $adjustments = QtyAdjustment::query()
            ->with(['product', 'inventoryBatch', 'recordedBy'])
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like): void {
                    $q->where('batch_number', 'like', $like)
                        ->orWhere('reason', 'like', $like)
                        ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                });
            })
            ->when($productId !== '', fn ($q) => $q->where('product_id', $productId))
            ->when($adjustmentType !== '', fn ($q) => $q->where('adjustment_type', $adjustmentType))
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => QtyAdjustmentTransformer::items($adjustments),
        ]);
    }

    public function store(
        StoreQtyAdjustmentRequest $request,
        CreateQtyAdjustmentAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $adjustment = $action->execute($request->validated(), $actor);

        return response()->json([
            'message' => __('Stock adjustment recorded successfully.'),
            'data' => QtyAdjustmentTransformer::item($adjustment),
        ], 201);
    }
}
