<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\CreatePurchaseInvoiceAction;
use App\Actions\Billing\DeletePurchaseInvoiceAction;
use App\Actions\Billing\PostPurchaseInvoiceAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\UpdatePurchaseInvoiceAction;
use App\Enums\BillingScope;
use App\Enums\PurchaseInvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManagePurchaseInvoiceRequest;
use App\Http\Requests\Billing\RecordPaymentRequest;
use App\Http\Requests\Billing\SavePurchaseInvoiceRequest;
use App\Models\Discount;
use App\Models\InventoryProduct;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\DiscountTransformer;
use App\Transformers\PurchaseInvoiceTransformer;
use App\Transformers\SupplierTransformer;
use App\Transformers\TaxTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseInvoiceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        $search = trim((string) $request->input('search', ''));
        $supplierId = trim((string) $request->input('supplier_id', ''));
        $status = trim((string) $request->input('status', ''));
        $returnStatus = trim((string) $request->input('return_status', ''));
        $paymentStatus = trim((string) $request->input('payment_status', ''));

        $allowedSorts = ['invoice_number', 'invoice_date', 'total_amount', 'paid_amount', 'status', 'payment_status', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'invoice_date';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $paginator = PurchaseInvoice::query()
            ->with(['supplier', 'createdBy'])
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like): void {
                    $q->where('invoice_number', 'like', $like)
                        ->orWhere('supplier_invoice_number', 'like', $like)
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', $like));
                });
            })
            ->when($supplierId !== '', fn ($q) => $q->where('supplier_id', $supplierId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($returnStatus !== '', fn ($q) => $q->where('return_status', $returnStatus))
            ->when($paymentStatus !== '', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $postedTotals = PurchaseInvoice::query()
            ->toBase()
            ->whereNull('deleted_at')
            ->where('status', PurchaseInvoiceStatus::Posted->value)
            ->selectRaw('COALESCE(SUM(GREATEST(0, total_amount - returned_amount)), 0) as total_sum')
            ->selectRaw('COALESCE(SUM(paid_amount), 0) as paid_sum')
            ->selectRaw('COALESCE(SUM(GREATEST(0, total_amount - returned_amount - paid_amount)), 0) as unpaid_sum')
            ->first();

        $totalSum = number_format((float) ($postedTotals->total_sum ?? 0), 2, '.', '');
        $paidSum = number_format((float) ($postedTotals->paid_sum ?? 0), 2, '.', '');
        $unpaidSum = number_format((float) ($postedTotals->unpaid_sum ?? 0), 2, '.', '');

        return Inertia::render('Purchases/Index', [
            'invoices' => PurchaseInvoiceTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'stats' => [
                'total_purchases' => $totalSum,
                'total_paid' => $paidSum,
                'total_unpaid' => $unpaidSum,
            ],
            'suppliers' => SupplierTransformer::items(Supplier::query()->orderBy('name')->get()),
            'currency' => app(ClinicSettings::class)->currency,
            'filters' => [
                'search' => $search,
                'supplier_id' => $supplierId,
                'status' => $status,
                'return_status' => $returnStatus,
                'payment_status' => $paymentStatus,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Purchases/Create', [
            ...$this->formSharedProps(),
            'selectedProductId' => (string) $request->input('product_id', ''),
        ]);
    }

    public function store(
        SavePurchaseInvoiceRequest $request,
        CreatePurchaseInvoiceAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $invoice = $action->execute($request->validated(), $actor);

        return redirect()->route('portal.purchases.show', $invoice->id)
            ->with('success', $invoice->status === PurchaseInvoiceStatus::Posted
                ? __('Purchase invoice posted and stock received successfully.')
                : __('Purchase invoice saved as draft.'));
    }

    public function show(Request $request, PurchaseInvoice $purchaseInvoice): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        $purchaseInvoice->load([
            'supplier',
            'discount',
            'items.product',
            'items.tax',
            'payments.recordedBy',
            'returns' => fn ($q) => $q->orderByDesc('return_date')->orderByDesc('created_at'),
            'createdBy',
            'postedBy',
        ]);

        return Inertia::render('Purchases/Show', [
            'invoice' => PurchaseInvoiceTransformer::item($purchaseInvoice, withDetails: true),
            'currency' => app(ClinicSettings::class)->currency,
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function edit(PurchaseInvoice $purchaseInvoice): Response|RedirectResponse
    {
        if ($purchaseInvoice->status !== PurchaseInvoiceStatus::Draft) {
            return redirect()->route('portal.purchases.show', $purchaseInvoice->id);
        }

        $purchaseInvoice->load(['supplier', 'discount', 'items.product', 'items.tax']);

        return Inertia::render('Purchases/Edit', [
            'invoice' => PurchaseInvoiceTransformer::item($purchaseInvoice, withDetails: true),
            ...$this->formSharedProps(),
        ]);
    }

    public function update(
        SavePurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        UpdatePurchaseInvoiceAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $updated = $action->execute($purchaseInvoice, $request->validated(), $actor);

        return redirect()->route('portal.purchases.show', $updated->id)
            ->with('success', $updated->status === PurchaseInvoiceStatus::Posted
                ? __('Purchase invoice posted and stock received successfully.')
                : __('Purchase invoice updated successfully.'));
    }

    public function destroy(
        ManagePurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        DeletePurchaseInvoiceAction $action,
    ): RedirectResponse {
        $action->execute($purchaseInvoice);

        return redirect()->route('portal.purchases.index')
            ->with('success', __('Purchase invoice deleted successfully.'));
    }

    public function post(
        ManagePurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        PostPurchaseInvoiceAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($purchaseInvoice, $actor);

        return redirect()->route('portal.purchases.show', $purchaseInvoice->id)
            ->with('success', __('Purchase invoice posted and stock received successfully.'));
    }

    public function storePayment(
        RecordPaymentRequest $request,
        PurchaseInvoice $purchaseInvoice,
        RecordPaymentAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($purchaseInvoice, $request->validated(), $actor);

        return back()->with('success', __('Payment recorded successfully.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formSharedProps(): array
    {
        $products = InventoryProduct::query()
            ->with('tax')
            ->orderBy('name')
            ->get()
            ->map(fn (InventoryProduct $p): array => [
                'id' => (string) $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'base_unit' => is_object($p->base_unit) ? $p->base_unit->value : (string) $p->base_unit,
                'packaging_factor' => (string) $p->packaging_factor,
                'tax_id' => $p->tax_id ? (string) $p->tax_id : null,
                'default_purchase_price' => $p->default_purchase_price !== null
                    ? number_format((float) $p->default_purchase_price, 2, '.', '')
                    : null,
            ])
            ->values()
            ->all();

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
            'products' => $products,
            'taxes' => TaxTransformer::items($taxes),
            'discounts' => DiscountTransformer::items($discounts),
            'currency' => app(ClinicSettings::class)->currency,
        ];
    }
}
