<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Actions\Billing\CreateTaxAction;
use App\Actions\Billing\DeleteTaxAction;
use App\Actions\Billing\UpdateTaxAction;
use App\Enums\BillingScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageTaxRequest;
use App\Models\Tax;
use App\Transformers\TaxTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $scope = $request->query('scope');
        $activeOnly = $request->has('active_only') && $request->boolean('active_only');

        $taxes = Tax::query()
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
            'data' => TaxTransformer::items($taxes),
        ]);
    }

    public function store(
        ManageTaxRequest $request,
        CreateTaxAction $action,
    ): JsonResponse {
        $tax = $action->execute($request->validated());

        return response()->json([
            'message' => __('Tax created successfully.'),
            'data' => TaxTransformer::item($tax),
        ], 201);
    }

    public function update(
        ManageTaxRequest $request,
        Tax $tax,
        UpdateTaxAction $action,
    ): JsonResponse {
        $updated = $action->execute($tax, $request->validated());

        return response()->json([
            'message' => __('Tax updated successfully.'),
            'data' => TaxTransformer::item($updated),
        ]);
    }

    public function destroy(
        ManageTaxRequest $request,
        Tax $tax,
        DeleteTaxAction $action,
    ): JsonResponse {
        $action->execute($tax);

        return response()->json([
            'message' => __('Tax archived successfully.'),
        ]);
    }
}
