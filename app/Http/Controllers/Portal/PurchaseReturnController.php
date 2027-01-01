<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\CreatePurchaseReturnAction;
use App\Actions\Billing\DeletePurchaseReturnAction;
use App\Actions\Billing\GetReturnableBatchesAction;
use App\Actions\Billing\GetReturnablePurchaseInvoiceItemsAction;
use App\Actions\Billing\PostPurchaseReturnAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\UpdatePurchaseReturnAction;
use App\Enums\BillingScope;
use App\Enums\InvoiceReturnStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManagePurchaseReturnRequest;
use App\Http\Requests\Billing\RecordPaymentRequest;
use App\Http\Requests\Billing\SavePurchaseReturnRequest;
use App\Models\Discount;
use App\Models\InvoiceReturn;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\DiscountTransformer;
use App\Transformers\InvoiceReturnTransformer;
use App\Transformers\SupplierTransformer;
use App\Transformers\TaxTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseReturnController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        $search = trim((string) $request->input('search', ''));
        $supplierId = trim((string) $request->input('supplier_id', ''));
        $returnMode = trim((string) $request->input('return_mode', ''));
        $status = trim((string) $request->input('status', ''));
        $paymentStatus = trim((string) $request->input('payment_status', ''));

        $allowedSorts = ['return_number', 'return_date', 'total_amount', 'refundable_amount', 'paid_amount', 'status', 'payment_status', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'return_date';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $paginator = InvoiceReturn::query()
            ->where('return_type', ReturnType::Purchase->value)
            ->with(['supplier', 'purchaseInvoice', 'createdBy'])
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like): void {
                    $q->where('return_number', 'like', $like)
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', $like))
                        ->orWhereHas('purchaseInvoice', fn ($iq) => $iq->where('invoice_number', 'like', $like));
                });
            })
            ->when($supplierId !== '', fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($returnMode !== '', fn ($q) => $q->where('return_mode', $returnMode))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($paymentStatus !== '', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $postedTotals = InvoiceReturn::query()
            ->toBase()
            ->whereNull('deleted_at')
            ->where('return_type', ReturnType::Purchase->value)
            ->where('status', ReturnStatus::Posted->value)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sum')
            ->selectRaw('COALESCE(SUM(credit_applied_amount), 0) as credit_sum')
            ->selectRaw('COALESCE(SUM(GREATEST(0, refundable_amount - paid_amount)), 0) as pending_refund_sum')
            ->first();

        return Inertia::render('PurchaseReturns/Index', [
            'returns' => InvoiceReturnTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'stats' => [
                'total_returns' => number_format((float) ($postedTotals->total_sum ?? 0), 2, '.', ''),
                'credit_applied' => number_format((float) ($postedTotals->credit_sum ?? 0), 2, '.', ''),
                'pending_refunds' => number_format((float) ($postedTotals->pending_refund_sum ?? 0), 2, '.', ''),
            ],
            'suppliers' => SupplierTransformer::items(Supplier::query()->orderBy('name')->get()),
            'currency' => app(ClinicSettings::class)->currency,
            'filters' => [
                'search' => $search,
                'supplier_id' => $supplierId,
                'return_mode' => $returnMode,
                'status' => $status,
                'payment_status' => $paymentStatus,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function create(
        Request $request,
        GetReturnablePurchaseInvoiceItemsAction $returnableItemsAction,
        GetReturnableBatchesAction $batchesAction,
    ): Response {
        $selectedPurchaseInvoiceId = trim((string) $request->input('purchase_invoice_id', ''));
        $initialInvoiceData = null;

        if ($selectedPurchaseInvoiceId !== '') {
            $invoice = PurchaseInvoice::query()->find($selectedPurchaseInvoiceId);
            if ($invoice instanceof PurchaseInvoice && $invoice->status === PurchaseInvoiceStatus::Posted) {
                $initialInvoiceData = $returnableItemsAction->execute($invoice);
            }
        }

        return Inertia::render('PurchaseReturns/Create', [
            ...$this->formSharedProps($batchesAction),
            'selectedPurchaseInvoiceId' => $selectedPurchaseInvoiceId,
            'initialInvoiceData' => $initialInvoiceData,
        ]);
    }

    public function returnableInvoiceItems(
        PurchaseInvoice $purchaseInvoice,
        GetReturnablePurchaseInvoiceItemsAction $action,
    ): JsonResponse {
        return response()->json([
            'data' => $action->execute($purchaseInvoice),
        ]);
    }

    public function store(
        SavePurchaseReturnRequest $request,
        CreatePurchaseReturnAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $invoiceReturn = $action->execute($request->validated(), $actor);

        return redirect()->route('portal.purchase-returns.show', $invoiceReturn->id)
            ->with('success', $invoiceReturn->status === ReturnStatus::Posted
                ? __('Purchase return posted and inventory deducted successfully.')
                : __('Purchase return saved as draft.'));
    }

    public function show(Request $request, InvoiceReturn $invoiceReturn): Response
    {
        $this->ensurePurchaseReturn($invoiceReturn);

        /** @var User|null $user */
        $user = $request->user('web');
        $invoiceReturn->load([
            'supplier',
            'purchaseInvoice',
            'discount',
            'items.product',
            'items.inventoryBatch',
            'items.tax',
            'payments.recordedBy',
            'createdBy',
            'postedBy',
        ]);

        return Inertia::render('PurchaseReturns/Show', [
            'invoiceReturn' => InvoiceReturnTransformer::item($invoiceReturn, withDetails: true),
            'currency' => app(ClinicSettings::class)->currency,
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function edit(
        InvoiceReturn $invoiceReturn,
        GetReturnablePurchaseInvoiceItemsAction $returnableItemsAction,
        GetReturnableBatchesAction $batchesAction,
    ): Response|RedirectResponse {
        $this->ensurePurchaseReturn($invoiceReturn);

        if ($invoiceReturn->status !== ReturnStatus::Draft) {
            return redirect()->route('portal.purchase-returns.show', $invoiceReturn->id)
                ->withErrors(['status' => __('Posted purchase returns cannot be edited.')]);
        }

        $invoiceReturn->load([
            'supplier',
            'purchaseInvoice',
            'discount',
            'items.product',
            'items.inventoryBatch',
            'items.tax',
        ]);

        $initialInvoiceData = null;
        if ($invoiceReturn->purchaseInvoice instanceof PurchaseInvoice) {
            $initialInvoiceData = $returnableItemsAction->execute($invoiceReturn->purchaseInvoice);
        }

        return Inertia::render('PurchaseReturns/Edit', [
            'invoiceReturn' => InvoiceReturnTransformer::item($invoiceReturn, withDetails: true),
            'initialInvoiceData' => $initialInvoiceData,
            ...$this->formSharedProps($batchesAction),
        ]);
    }

    public function update(
        SavePurchaseReturnRequest $request,
        InvoiceReturn $invoiceReturn,
        UpdatePurchaseReturnAction $action,
    ): RedirectResponse {
        $this->ensurePurchaseReturn($invoiceReturn);

        /** @var User $actor */
        $actor = $request->user('web');
        $updated = $action->execute($invoiceReturn, $request->validated(), $actor);

        return redirect()->route('portal.purchase-returns.show', $updated->id)
            ->with('success', $updated->status === ReturnStatus::Posted
                ? __('Purchase return posted and inventory deducted successfully.')
                : __('Purchase return updated successfully.'));
    }

    public function destroy(
        ManagePurchaseReturnRequest $request,
        InvoiceReturn $invoiceReturn,
        DeletePurchaseReturnAction $action,
    ): RedirectResponse {
        $this->ensurePurchaseReturn($invoiceReturn);
        $action->execute($invoiceReturn);

        return redirect()->route('portal.purchase-returns.index')
            ->with('success', __('Purchase return deleted successfully.'));
    }

    public function post(
        ManagePurchaseReturnRequest $request,
        InvoiceReturn $invoiceReturn,
        PostPurchaseReturnAction $action,
    ): RedirectResponse {
        $this->ensurePurchaseReturn($invoiceReturn);

        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($invoiceReturn, $actor, [
            'payment_mode' => $request->input('payment_mode', 'unpaid'),
            'amount' => $request->input('initial_payment_amount'),
            'method' => $request->input('initial_payment_method'),
            'reference' => $request->input('initial_payment_reference'),
        ]);

        return redirect()->route('portal.purchase-returns.show', $invoiceReturn->id)
            ->with('success', __('Purchase return posted and inventory deducted successfully.'));
    }

    public function storePayment(
        RecordPaymentRequest $request,
        InvoiceReturn $invoiceReturn,
        RecordPaymentAction $action,
    ): RedirectResponse {
        $this->ensurePurchaseReturn($invoiceReturn);

        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($invoiceReturn, $request->validated(), $actor);

        return back()->with('success', __('Refund payment recorded successfully.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formSharedProps(GetReturnableBatchesAction $batchesAction): array
    {
        $returnableInvoices = PurchaseInvoice::query()
            ->with('supplier:id,name')
            ->where('status', PurchaseInvoiceStatus::Posted->value)
            ->where('return_status', '!=', InvoiceReturnStatus::Full->value)
            ->orderByDesc('invoice_date')
            ->limit(200)
            ->get()
            ->map(fn (PurchaseInvoice $inv): array => [
                'id' => (string) $inv->id,
                'invoice_number' => $inv->invoice_number,
                'supplier_id' => (string) $inv->supplier_id,
                'supplier_name' => $inv->supplier?->name,
                'invoice_date' => $inv->invoice_date?->format('Y-m-d'),
                'total_amount' => number_format((float) $inv->total_amount, 2, '.', ''),
                'remaining_amount' => number_format((float) $inv->remainingAmount(), 2, '.', ''),
            ])->values()->all();

        $taxes = Tax::query()
            ->where('is_active', true)
            ->whereIn('scope', [BillingScope::Purchases->value, BillingScope::Both->value])
            ->orderBy('name')
            ->get();

        $discounts = Discount::query()
            ->where('is_active', true)
            ->whereIn('scope', [BillingScope::Purchases->value, BillingScope::Both->value])
            ->orderBy('name')
            ->get();

        return [
            'suppliers' => SupplierTransformer::items(Supplier::query()->orderBy('name')->get()),
            'returnableInvoices' => $returnableInvoices,
            'returnableBatches' => $batchesAction->execute(),
            'taxes' => TaxTransformer::items($taxes),
            'discounts' => DiscountTransformer::items($discounts),
            'currency' => app(ClinicSettings::class)->currency,
        ];
    }

    private function ensurePurchaseReturn(InvoiceReturn $invoiceReturn): void
    {
        if ($invoiceReturn->return_type !== ReturnType::Purchase) {
            abort(404);
        }
    }
}
