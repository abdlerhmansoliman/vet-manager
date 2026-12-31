<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\CreateSalesInvoiceAction;
use App\Actions\Billing\DeleteSalesInvoiceAction;
use App\Actions\Billing\GetUnbilledCaseItemsAction;
use App\Actions\Billing\GetUnbilledCasesAction;
use App\Actions\Billing\PostSalesInvoiceAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\UpdateSalesInvoiceAction;
use App\Enums\BillingScope;
use App\Enums\SalesInvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageSalesInvoiceRequest;
use App\Http\Requests\Billing\RecordPaymentRequest;
use App\Http\Requests\Billing\SaveSalesInvoiceRequest;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\Discount;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\ReproductiveCase;
use App\Models\SalesInvoice;
use App\Models\Tax;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\ClinicServiceTransformer;
use App\Transformers\DiscountTransformer;
use App\Transformers\SalesInvoiceTransformer;
use App\Transformers\TaxTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesInvoiceController extends Controller
{
    public function index(Request $request, GetUnbilledCasesAction $unbilledCasesAction): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        $search = trim((string) $request->input('search', ''));
        $saleType = trim((string) $request->input('sale_type', ''));
        $clientId = trim((string) $request->input('client_id', ''));
        $status = trim((string) $request->input('status', ''));
        $paymentStatus = trim((string) $request->input('payment_status', ''));

        $allowedSorts = ['invoice_number', 'invoice_date', 'total_amount', 'paid_amount', 'status', 'payment_status', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'invoice_date';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc';

        $paginator = SalesInvoice::query()
            ->with(['client', 'patient', 'clinicalCase', 'reproductiveCase', 'createdBy'])
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like): void {
                    $q->where('invoice_number', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('customer_phone', 'like', $like)
                        ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', $like))
                        ->orWhereHas('patient', fn ($pq) => $pq->where('name_or_tag', 'like', $like))
                        ->orWhereHas('clinicalCase', fn ($csq) => $csq->where('case_number', 'like', $like));
                });
            })
            ->when($saleType !== '', fn ($q) => $q->where('sale_type', $saleType))
            ->when($clientId !== '', fn ($q) => $q->where('client_id', $clientId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($paymentStatus !== '', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->orderBy($sortBy, $sortDir)
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $postedTotals = SalesInvoice::query()
            ->toBase()
            ->whereNull('deleted_at')
            ->where('status', SalesInvoiceStatus::Posted->value)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_sum')
            ->selectRaw('COALESCE(SUM(paid_amount), 0) as paid_sum')
            ->first();

        $totalSum = number_format((float) ($postedTotals->total_sum ?? 0), 2, '.', '');
        $paidSum = number_format((float) ($postedTotals->paid_sum ?? 0), 2, '.', '');
        $unpaidSum = number_format(max(0, (float) $totalSum - (float) $paidSum), 2, '.', '');

        return Inertia::render('Sales/Index', [
            'invoices' => SalesInvoiceTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'stats' => [
                'total_sales' => $totalSum,
                'total_paid' => $paidSum,
                'total_unpaid' => $unpaidSum,
            ],
            'unbilledCases' => $unbilledCasesAction->execute(),
            'clients' => Client::query()->orderBy('name')->get(['id', 'name', 'phone_primary'])->map(fn (Client $c): array => [
                'id' => (string) $c->id,
                'name' => $c->name,
                'phone' => $c->phone_primary,
            ])->values()->all(),
            'currency' => app(ClinicSettings::class)->currency,
            'filters' => [
                'search' => $search,
                'sale_type' => $saleType,
                'client_id' => $clientId,
                'status' => $status,
                'payment_status' => $paymentStatus,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function create(Request $request, GetUnbilledCaseItemsAction $unbilledItemsAction): Response
    {
        $selectedCaseId = trim((string) $request->input('case_id', ''));
        $selectedReproductiveCaseId = trim((string) $request->input('reproductive_case_id', ''));
        $selectedPatientId = trim((string) $request->input('patient_id', ''));
        $selectedClientId = trim((string) $request->input('client_id', ''));
        $initialItems = [];

        if ($selectedCaseId !== '') {
            $case = ClinicalCase::query()->with('patient.client')->find($selectedCaseId);
            if ($case instanceof ClinicalCase) {
                $selectedPatientId = (string) $case->patient_id;
                $selectedClientId = (string) ($case->patient?->client_id ?? '');
                $initialItems = $unbilledItemsAction->forClinicalCase($case);
            }
        } elseif ($selectedReproductiveCaseId !== '') {
            $repro = ReproductiveCase::query()->with('patient.client')->find($selectedReproductiveCaseId);
            if ($repro instanceof ReproductiveCase) {
                $selectedPatientId = (string) $repro->patient_id;
                $selectedClientId = (string) ($repro->patient?->client_id ?? '');
                $initialItems = $unbilledItemsAction->forReproductiveCase($repro);
            }
        } elseif ($selectedPatientId !== '') {
            $patient = Patient::query()->find($selectedPatientId);
            if ($patient instanceof Patient) {
                $selectedClientId = (string) $patient->client_id;
            }
        }

        return Inertia::render('Sales/Create', [
            ...$this->formSharedProps(),
            'selectedClientId' => $selectedClientId,
            'selectedPatientId' => $selectedPatientId,
            'selectedCaseId' => $selectedCaseId,
            'selectedReproductiveCaseId' => $selectedReproductiveCaseId,
            'initialItems' => $initialItems,
        ]);
    }

    public function createPharmacy(): Response
    {
        return Inertia::render('Sales/PharmacyCreate', $this->formSharedProps());
    }

    public function unbilledItems(Request $request, GetUnbilledCaseItemsAction $action): JsonResponse
    {
        $caseId = trim((string) $request->query('case_id', ''));
        $reproId = trim((string) $request->query('reproductive_case_id', ''));

        if ($caseId !== '') {
            $case = ClinicalCase::query()->with('patient.client')->findOrFail($caseId);

            return response()->json([
                'client_id' => $case->patient?->client_id ? (string) $case->patient->client_id : null,
                'patient_id' => (string) $case->patient_id,
                'items' => $action->forClinicalCase($case),
            ]);
        }

        if ($reproId !== '') {
            $repro = ReproductiveCase::query()->with('patient.client')->findOrFail($reproId);

            return response()->json([
                'client_id' => $repro->patient?->client_id ? (string) $repro->patient->client_id : null,
                'patient_id' => (string) $repro->patient_id,
                'items' => $action->forReproductiveCase($repro),
            ]);
        }

        return response()->json(['items' => []]);
    }

    public function store(
        SaveSalesInvoiceRequest $request,
        CreateSalesInvoiceAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $invoice = $action->execute($request->validated(), $actor);

        return redirect()->route('portal.sales.show', $invoice->id)
            ->with('success', $invoice->status === SalesInvoiceStatus::Posted
                ? __('Sales invoice posted successfully.')
                : __('Sales invoice saved as draft.'));
    }

    public function show(
        Request $request,
        SalesInvoice $salesInvoice,
        GetUnbilledCaseItemsAction $unbilledItemsAction,
    ): Response {
        /** @var User|null $user */
        $user = $request->user('web');

        $salesInvoice->load([
            'client',
            'patient',
            'clinicalCase',
            'reproductiveCase',
            'discount',
            'items.product',
            'items.clinicService',
            'items.tax',
            'items.billables',
            'payments.recordedBy',
            'createdBy',
            'postedBy',
        ]);

        $newUnbilledCount = 0;
        if ($salesInvoice->status === SalesInvoiceStatus::Draft) {
            if ($salesInvoice->case_id) {
                $newUnbilledCount = $unbilledItemsAction->countForClinicalCase((string) $salesInvoice->case_id);
            } elseif ($salesInvoice->reproductiveCase instanceof ReproductiveCase) {
                $newUnbilledCount = count($unbilledItemsAction->forReproductiveCase($salesInvoice->reproductiveCase));
            }
        }

        return Inertia::render('Sales/Show', [
            'invoice' => SalesInvoiceTransformer::item($salesInvoice, withDetails: true),
            'newUnbilledCount' => $newUnbilledCount,
            'currency' => app(ClinicSettings::class)->currency,
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function edit(
        Request $request,
        SalesInvoice $salesInvoice,
        GetUnbilledCaseItemsAction $unbilledItemsAction,
    ): Response|RedirectResponse {
        if ($salesInvoice->status !== SalesInvoiceStatus::Draft) {
            return redirect()->route('portal.sales.show', $salesInvoice->id)
                ->withErrors(['status' => __('Posted sales invoices cannot be edited.')]);
        }

        $salesInvoice->load([
            'client',
            'patient',
            'clinicalCase',
            'reproductiveCase',
            'discount',
            'items.product',
            'items.clinicService',
            'items.tax',
            'items.billables',
        ]);

        $newUnbilledItems = [];
        if ($request->boolean('append_unbilled')) {
            if ($salesInvoice->clinicalCase instanceof ClinicalCase) {
                $newUnbilledItems = $unbilledItemsAction->forClinicalCase($salesInvoice->clinicalCase);
            } elseif ($salesInvoice->reproductiveCase instanceof ReproductiveCase) {
                $newUnbilledItems = $unbilledItemsAction->forReproductiveCase($salesInvoice->reproductiveCase);
            }
        }

        return Inertia::render('Sales/Edit', [
            ...$this->formSharedProps(),
            'invoice' => SalesInvoiceTransformer::item($salesInvoice, withDetails: true),
            'newUnbilledItems' => $newUnbilledItems,
        ]);
    }

    public function update(
        SaveSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        UpdateSalesInvoiceAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $updated = $action->execute($salesInvoice, $request->validated(), $actor);

        return redirect()->route('portal.sales.show', $updated->id)
            ->with('success', $updated->status === SalesInvoiceStatus::Posted
                ? __('Sales invoice posted successfully.')
                : __('Sales invoice updated successfully.'));
    }

    public function destroy(
        ManageSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        DeleteSalesInvoiceAction $action,
    ): RedirectResponse {
        $action->execute($salesInvoice);

        return redirect()->route('portal.sales.index')
            ->with('success', __('Sales invoice deleted successfully.'));
    }

    public function post(
        ManageSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        PostSalesInvoiceAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($salesInvoice, $actor, [
            'payment_mode' => $request->input('payment_mode', 'paid'),
            'amount' => $request->input('initial_payment_amount'),
            'method' => $request->input('initial_payment_method'),
            'reference' => $request->input('initial_payment_reference'),
        ]);

        return redirect()->route('portal.sales.show', $salesInvoice->id)
            ->with('success', __('Sales invoice posted successfully.'));
    }

    public function storePayment(
        RecordPaymentRequest $request,
        SalesInvoice $salesInvoice,
        RecordPaymentAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user('web');
        $action->execute($salesInvoice, $request->validated(), $actor);

        return back()->with('success', __('Payment recorded successfully.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formSharedProps(): array
    {
        $clients = Client::query()
            ->orderBy('name')
            ->get(['id', 'name', 'phone_primary'])
            ->map(fn (Client $c): array => [
                'id' => (string) $c->id,
                'name' => $c->name,
                'phone' => $c->phone_primary,
            ])->values()->all();

        $cases = ClinicalCase::query()
            ->with('patient:id,client_id,name_or_tag')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get()
            ->map(fn (ClinicalCase $c): array => [
                'id' => (string) $c->id,
                'case_number' => $c->case_number,
                'chief_complaint' => $c->chief_complaint,
                'patient_id' => (string) $c->patient_id,
                'patient_name' => $c->patient?->name_or_tag,
                'client_id' => $c->patient ? (string) $c->patient->client_id : null,
            ])->values()->all();

        $products = InventoryProduct::query()
            ->with(['tax', 'batches'])
            ->orderBy('name')
            ->get()
            ->map(function (InventoryProduct $p): array {
                $totalStock = $p->calculateTotalStock();
                $factor = max(0.0001, (float) ($p->packaging_factor ?? 1));

                return [
                    'id' => (string) $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'base_unit' => is_object($p->base_unit) ? $p->base_unit->value : (string) $p->base_unit,
                    'packaging_factor' => rtrim(rtrim(number_format((float) $p->packaging_factor, 4, '.', ''), '0'), '.') ?: '1',
                    'total_stock' => $totalStock,
                    'available_containers' => (int) floor((float) $totalStock / $factor),
                    'selling_price' => $p->selling_price !== null ? number_format((float) $p->selling_price, 2, '.', '') : '0.00',
                    'tax_id' => $p->tax_id ? (string) $p->tax_id : null,
                    'tax_type' => $p->tax ? (is_object($p->tax->type) ? $p->tax->type->value : (string) $p->tax->type) : null,
                    'tax_rate' => $p->tax ? number_format((float) $p->tax->rate, 2, '.', '') : null,
                ];
            })->values()->all();

        $services = ClinicServiceTransformer::items(
            ClinicService::query()->with('tax')->where('is_active', true)->orderBy('name')->get()
        );

        $taxes = TaxTransformer::items(
            Tax::query()
                ->where('is_active', true)
                ->whereIn('scope', [BillingScope::Sales->value, BillingScope::Both->value])
                ->orderBy('name')
                ->get()
        );

        $discounts = DiscountTransformer::items(
            Discount::query()
                ->where('is_active', true)
                ->whereIn('scope', [BillingScope::Sales->value, BillingScope::Both->value])
                ->orderBy('name')
                ->get()
        );

        return [
            'clients' => $clients,
            'cases' => $cases,
            'products' => $products,
            'services' => $services,
            'taxes' => $taxes,
            'discounts' => $discounts,
            'currency' => app(ClinicSettings::class)->currency,
        ];
    }
}
