<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Actions\Billing\CreateSupplierAction;
use App\Actions\Billing\DeleteSupplierAction;
use App\Actions\Billing\UpdateSupplierAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageSupplierRequest;
use App\Models\Supplier;
use App\Transformers\SupplierTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $suppliers = Supplier::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('tax_number', 'like', $like);
                });
            })
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => SupplierTransformer::items($suppliers),
        ]);
    }

    public function store(
        ManageSupplierRequest $request,
        CreateSupplierAction $action,
    ): JsonResponse {
        $supplier = $action->execute($request->validated());

        return response()->json([
            'message' => __('Supplier created successfully.'),
            'data' => SupplierTransformer::item($supplier),
        ], 201);
    }

    public function show(Supplier $supplier): JsonResponse
    {
        return response()->json([
            'data' => SupplierTransformer::item($supplier),
        ]);
    }

    public function update(
        ManageSupplierRequest $request,
        Supplier $supplier,
        UpdateSupplierAction $action,
    ): JsonResponse {
        $updated = $action->execute($supplier, $request->validated());

        return response()->json([
            'message' => __('Supplier updated successfully.'),
            'data' => SupplierTransformer::item($updated),
        ]);
    }

    public function destroy(
        ManageSupplierRequest $request,
        Supplier $supplier,
        DeleteSupplierAction $action,
    ): JsonResponse {
        $action->execute($supplier);

        return response()->json([
            'message' => __('Supplier archived successfully.'),
        ]);
    }
}
