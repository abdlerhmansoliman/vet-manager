<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Inventory\CreateProductAction;
use App\Actions\Inventory\ListInventoryMovementsAction;
use App\Actions\Inventory\ReceiveStockAction;
use App\Actions\Inventory\WasteStockAction;
use App\Enums\StaffRole;
use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\CreateProductRequest;
use App\Http\Requests\Inventory\ReceiveStockRequest;
use App\Http\Requests\Inventory\UpdateBatchRequest;
use App\Http\Requests\Inventory\WasteStockRequest;
use App\Models\InventoryBatch;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Services\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    /**
     * Display pharmaceutical products directory with live fractional balances.
     */
    public function index(Request $request): Response
    {
        $query = InventoryProduct::query()->with('batches');

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->input('search')).'%';
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', $search)
                    ->orWhere('sku', 'like', $search);
            });
        }

        $allowedSorts = ['name', 'base_unit', 'reorder_threshold', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'created_at';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $products = $query->orderBy($sortBy, $sortDir)->paginate(20)->withQueryString();

        $formattedProducts = collect($products->items())->map(fn (InventoryProduct $p): array => [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'base_unit' => is_object($p->base_unit) ? $p->base_unit->value : (string) $p->base_unit,
            'is_controlled' => (bool) $p->is_controlled,
            'controlled_schedule' => is_object($p->controlled_schedule) ? $p->controlled_schedule->value : (string) $p->controlled_schedule,
            'current_stock' => $p->calculateTotalStock(),
            'reorder_threshold' => $p->reorder_threshold,
            'batches_count' => $p->batches->count(),
            'batches' => $p->batches->sortBy('expiration_date')->values()->map(fn (InventoryBatch $b): array => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'expiration_date' => $b->expiration_date?->format('Y-m-d'),
                'current_base_balance' => $b->current_base_balance,
            ])->all(),
        ])->all();

        $stats = InventoryProduct::query()
            ->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_controlled = 1 THEN 1 ELSE 0 END) as controlled')
            ->first();

        $allProducts = InventoryProduct::query()->with('batches')->get();
        $lowStockCount = $allProducts->filter(fn ($p) => (float) $p->calculateTotalStock() <= (float) $p->reorder_threshold)->count();

        $inventoryStats = [
            'total' => (int) ($stats->total ?? 0),
            'controlled' => (int) ($stats->controlled ?? 0),
            'low_stock' => $lowStockCount,
        ];

        $recentMovements = app(ListInventoryMovementsAction::class)
            ->execute([], 8);

        return Inertia::render('Inventory/Index', [
            'products' => $formattedProducts,
            'pagination' => [
                'links' => $products->linkCollection()->toArray(),
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'total' => $products->total(),
            ],
            'stats' => $inventoryStats,
            'canEditBatches' => in_array($request->user()?->role, [StaffRole::Owner, StaffRole::HeadVet], true),
            'recentMovements' => collect($recentMovements->items())
                ->map(fn (InventoryMovementLedger $item): array => app(ListInventoryMovementsAction::class)->formatItem($item))
                ->values()
                ->all(),
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
        ]);
    }

    /**
     * Display the full immutable inventory movements history (ledger).
     */
    public function movements(Request $request, ListInventoryMovementsAction $action): Response
    {
        $filters = $request->only(['product_id', 'movement_type', 'search', 'date_from', 'date_to', 'sort_by', 'sort_dir']);
        $paginator = $action->execute($filters, 25);

        $products = InventoryProduct::query()
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);

        return Inertia::render('Inventory/Movements', [
            'movements' => [
                'data' => collect($paginator->items())->map(fn (InventoryMovementLedger $item): array => $action->formatItem($item))->values()->all(),
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'products' => $products,
            'movementTypes' => collect(StockMovementType::cases())->map(fn (StockMovementType $t): string => $t->value)->values()->all(),
            'filters' => [
                'product_id' => (string) ($filters['product_id'] ?? ''),
                'movement_type' => (string) ($filters['movement_type'] ?? ''),
                'search' => (string) ($filters['search'] ?? ''),
                'date_from' => (string) ($filters['date_from'] ?? ''),
                'date_to' => (string) ($filters['date_to'] ?? ''),
                'sort_by' => in_array((string) ($filters['sort_by'] ?? ''), ['created_at', 'movement_type', 'quantity', 'balance_after'], true) ? (string) $filters['sort_by'] : 'created_at',
                'sort_dir' => strtolower((string) ($filters['sort_dir'] ?? '')) === 'asc' ? 'asc' : 'desc',
            ],
        ]);
    }

    /**
     * Show form to add a new pharmaceutical product.
     */
    public function create(): Response
    {
        return Inertia::render('Inventory/Create');
    }

    /**
     * Store new inventory product.
     */
    public function store(CreateProductRequest $request, CreateProductAction $action): RedirectResponse
    {
        $product = $action->execute($request->toDTO());

        return redirect()->route('portal.inventory.index')->with(
            'success',
            __('Product :name added to clinic catalog.', ['name' => $product->name])
        );
    }

    /**
     * Show form to receive stock intake for a product.
     */
    public function receive(Request $request): Response
    {
        $products = InventoryProduct::query()
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'base_unit', 'packaging_factor', 'package_description']);
        $preselectedId = (string) $request->input('product_id', '');

        return Inertia::render('Inventory/Receive', [
            'products' => $products,
            'selectedProductId' => $preselectedId,
        ]);
    }

    /**
     * Process stock intake and record batch & ledger entry.
     */
    public function storeReceive(ReceiveStockRequest $request, ReceiveStockAction $action): RedirectResponse
    {
        $dtos = $request->toDTOs();

        DB::connection('tenant')->transaction(function () use ($dtos, $action, $request): void {
            foreach ($dtos as $dto) {
                $action->execute($dto, $request->user());
            }
        });

        $count = count($dtos);

        return redirect()->route('portal.inventory.index')->with(
            'success',
            $count > 1
                ? __(':count stock items recorded successfully.', ['count' => $count])
                : __('Stock intake recorded successfully.')
        );
    }

    /**
     * Show form to log drug waste / discarded volume.
     */
    public function waste(Request $request): Response
    {
        $products = InventoryProduct::query()
            ->with('batches')
            ->orderBy('name')
            ->get()
            ->filter(fn (InventoryProduct $p): bool => (float) $p->calculateTotalStock() > 0)
            ->map(fn (InventoryProduct $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'base_unit' => is_object($p->base_unit) ? $p->base_unit->value : (string) $p->base_unit,
                'current_stock' => $p->calculateTotalStock(),
            ])
            ->values();

        return Inertia::render('Inventory/Waste', [
            'products' => $products,
        ]);
    }

    /**
     * Process drug waste deduction.
     */
    public function storeWaste(WasteStockRequest $request, WasteStockAction $action): RedirectResponse
    {
        $result = $action->execute($request->toDTO(), $request->user());

        return redirect()->route('portal.inventory.index')->with(
            'success',
            __('Drug waste of :amount :unit logged.', [
                'amount' => $result['total_deducted'],
                'unit' => is_object($result['product']->base_unit) ? $result['product']->base_unit->value : $result['product']->base_unit,
            ])
        );
    }

    /**
     * Correct batch metadata (lot number / expiration date) with audit ledger entry.
     */
    public function updateBatch(UpdateBatchRequest $request, InventoryBatch $batch): RedirectResponse
    {
        $validated = $request->validated();
        $oldBatchNumber = $batch->batch_number;
        $oldExpiration = $batch->expiration_date?->format('Y-m-d') ?? 'N/A';
        $newBatchNumber = (string) $validated['batch_number'];
        $newExpiration = (string) $validated['expiration_date'];

        DB::connection('tenant')->transaction(function () use (
            $batch,
            $oldBatchNumber,
            $oldExpiration,
            $newBatchNumber,
            $newExpiration,
            $validated,
            $request
        ): void {
            $batch->update([
                'batch_number' => $newBatchNumber,
                'expiration_date' => $newExpiration,
            ]);

            if ($oldBatchNumber !== $newBatchNumber) {
                foreach ($batch->containers()->get() as $container) {
                    $suffix = str_contains((string) $container->container_identifier, '#')
                        ? '#'.explode('#', (string) $container->container_identifier, 2)[1]
                        : (string) $container->id;

                    $container->update([
                        'container_identifier' => "{$newBatchNumber} {$suffix}",
                    ]);
                }
            }

            $note = trim((string) ($validated['reason'] ?? ''));
            $auditReason = "Batch metadata corrected ({$oldBatchNumber} / {$oldExpiration} -> {$newBatchNumber} / {$newExpiration})"
                .($note !== '' ? " — {$note}" : '');

            InventoryMovementLedger::query()->create([
                'product_id' => $batch->product_id,
                'batch_id' => $batch->id,
                'movement_type' => StockMovementType::AuditAdjustment,
                'quantity' => '0.0000',
                'balance_after' => $batch->current_base_balance,
                'reason' => $auditReason,
                'recorded_by_user_id' => $request->user()?->id,
                'created_at' => now(),
            ]);
        });

        return redirect()->route('portal.inventory.index')->with(
            'success',
            __('Batch :number updated successfully.', ['number' => $newBatchNumber])
        );
    }
}
