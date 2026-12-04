<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Inventory;

use App\Actions\Inventory\ListInventoryMovementsAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryMovementsController extends Controller
{
    public function __invoke(Request $request, ListInventoryMovementsAction $action): JsonResponse
    {
        $paginator = $action->execute(
            filters: $request->only(['product_id', 'movement_type', 'search', 'date_from', 'date_to']),
            perPage: (int) $request->integer('per_page', 25)
        );

        return response()->json([
            'data' => collect($paginator->items())
                ->map(fn ($item): array => $action->formatItem($item))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
