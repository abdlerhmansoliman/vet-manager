<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Actions\Billing\CreateDiscountAction;
use App\Actions\Billing\DeleteDiscountAction;
use App\Actions\Billing\UpdateDiscountAction;
use App\Enums\BillingScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageDiscountRequest;
use App\Models\Discount;
use App\Transformers\DiscountTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DiscountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $scope = $request->query('scope');
        $activeOnly = $request->has('active_only') && $request->boolean('active_only');

        $discounts = Discount::query()
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->when(
                in_array($scope, [BillingScope::Sales->value, BillingScope::Purchases->value], true),
                fn ($q) => $q->whereIn('scope', [$scope, BillingScope::Both->value])
            )
            ->when(
                $scope === BillingScope::Both->value,
                fn ($q) => $q->where('scope', BillingScope::Both->value)
            )
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => DiscountTransformer::items($discounts),
        ]);
    }

    public function store(
        ManageDiscountRequest $request,
        CreateDiscountAction $action,
    ): JsonResponse {
        $discount = $action->execute($request->validated());

        return response()->json([
            'message' => __('Discount created successfully.'),
            'data' => DiscountTransformer::item($discount),
        ], 201);
    }

    public function update(
        ManageDiscountRequest $request,
        Discount $discount,
        UpdateDiscountAction $action,
    ): JsonResponse {
        $updated = $action->execute($discount, $request->validated());

        return response()->json([
            'message' => __('Discount updated successfully.'),
            'data' => DiscountTransformer::item($updated),
        ]);
    }

    public function destroy(
        ManageDiscountRequest $request,
        Discount $discount,
        DeleteDiscountAction $action,
    ): JsonResponse {
        $action->execute($discount);

        return response()->json([
            'message' => __('Discount archived successfully.'),
        ]);
    }
}
