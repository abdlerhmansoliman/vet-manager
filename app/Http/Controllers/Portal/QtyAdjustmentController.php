<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\GetReturnableBatchesAction;
use App\Actions\Inventory\CreateQtyAdjustmentAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\StoreQtyAdjustmentRequest;
use App\Models\InventoryProduct;
use App\Models\QtyAdjustment;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\QtyAdjustmentTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class QtyAdjustmentController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        $search = trim((string) $request->input('search', ''));
        $productId = trim((string) $request->input('product_id', ''));
        $adjustmentType = trim((string) $request->input('adjustment_type', ''));

        $allowedSorts = ['adjustment_type', 'batch_number', 'containers_count', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $paginator = QtyAdjustment::query()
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
            ->orderBy($sortBy, $sortDir)
            ->paginate(20)
            ->withQueryString();

        $products = InventoryProduct::query()
            ->orderBy('name')
            ->get(['id', 'name', 'sku'])
            ->map(fn (InventoryProduct $p): array => [
                'id' => (string) $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
            ])->values()->all();

        $canAdjust = $user instanceof User
            && ($user->hasPermission('inventory.edit_batches') || $user->hasPermission('billing.manage'));

        return Inertia::render('QtyAdjustments/Index', [
            'adjustments' => QtyAdjustmentTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'products' => $products,
            'currency' => app(ClinicSettings::class)->currency,
            'filters' => [
                'search' => $search,
                'product_id' => $productId,
                'adjustment_type' => $adjustmentType,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'canAdjustStock' => $canAdjust,
        ]);
    }

    public function create(Request $request, GetReturnableBatchesAction $batchesAction): Response
    {
        $products = InventoryProduct::query()
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'base_unit', 'packaging_factor', 'default_purchase_price'])
            ->map(fn (InventoryProduct $p): array => [
                'id' => (string) $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'base_unit' => is_object($p->base_unit) ? $p->base_unit->value : (string) $p->base_unit,
                'packaging_factor' => rtrim(rtrim(number_format((float) $p->packaging_factor, 4, '.', ''), '0'), '.') ?: '1',
                'default_purchase_price' => $p->default_purchase_price !== null
                    ? number_format((float) $p->default_purchase_price, 2, '.', '')
                    : null,
            ])->values()->all();

        return Inertia::render('QtyAdjustments/Create', [
            'products' => $products,
            'batches' => $batchesAction->execute(),
            'selectedProductId' => (string) $request->input('product_id', ''),
            'currency' => app(ClinicSettings::class)->currency,
        ]);
    }

    public function store(
        StoreQtyAdjustmentRequest $request,
        CreateQtyAdjustmentAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($request->validated(), $actor);

        return redirect()->route('portal.qty-adjustments.index')
            ->with('success', __('Stock adjustment recorded successfully.'));
    }
}
