<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Actions\Billing\CreateSalesInvoiceAction;
use App\Actions\Billing\DeleteSalesInvoiceAction;
use App\Actions\Billing\GetUnbilledCaseItemsAction;
use App\Actions\Billing\GetUnbilledCasesAction;
use App\Actions\Billing\PostSalesInvoiceAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\UpdateSalesInvoiceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageSalesInvoiceRequest;
use App\Http\Requests\Billing\RecordPaymentRequest;
use App\Http\Requests\Billing\SaveSalesInvoiceRequest;
use App\Models\ClinicalCase;
use App\Models\ReproductiveCase;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Transformers\PaymentTransformer;
use App\Transformers\SalesInvoiceTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SalesInvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $saleType = trim((string) $request->query('sale_type', ''));
        $clientId = trim((string) $request->query('client_id', ''));
        $caseId = trim((string) $request->query('case_id', ''));
        $status = trim((string) $request->query('status', ''));
        $paymentStatus = trim((string) $request->query('payment_status', ''));

        $invoices = SalesInvoice::query()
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
            ->when($caseId !== '', fn ($q) => $q->where('case_id', $caseId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($paymentStatus !== '', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->orderByDesc('invoice_date')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => SalesInvoiceTransformer::items($invoices),
        ]);
    }

    public function unbilledCases(GetUnbilledCasesAction $action): JsonResponse
    {
        return response()->json([
            'data' => $action->execute(),
        ]);
    }

    public function unbilledCaseItems(ClinicalCase $case, GetUnbilledCaseItemsAction $action): JsonResponse
    {
        $case->loadMissing('patient.client');

        return response()->json([
            'case' => [
                'id' => (string) $case->id,
                'case_number' => $case->case_number,
                'patient_id' => (string) $case->patient_id,
                'patient_name' => $case->patient?->name_or_tag,
                'client_id' => $case->patient?->client ? (string) $case->patient->client->id : null,
                'client_name' => $case->patient?->client?->name,
            ],
            'data' => $action->forClinicalCase($case),
        ]);
    }

    public function unbilledReproductiveCaseItems(
        ReproductiveCase $reproductiveCase,
        GetUnbilledCaseItemsAction $action,
    ): JsonResponse {
        $reproductiveCase->loadMissing('patient.client');

        return response()->json([
            'reproductive_case' => [
                'id' => (string) $reproductiveCase->id,
                'case_number' => $reproductiveCase->case_number,
                'patient_id' => (string) $reproductiveCase->patient_id,
                'patient_name' => $reproductiveCase->patient?->name_or_tag,
                'client_id' => $reproductiveCase->patient?->client ? (string) $reproductiveCase->patient->client->id : null,
                'client_name' => $reproductiveCase->patient?->client?->name,
            ],
            'data' => $action->forReproductiveCase($reproductiveCase),
        ]);
    }

    public function store(
        SaveSalesInvoiceRequest $request,
        CreateSalesInvoiceAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $invoice = $action->execute($request->validated(), $actor);

        return response()->json([
            'message' => __('Sales invoice created successfully.'),
            'data' => SalesInvoiceTransformer::item($invoice, withDetails: true),
        ], 201);
    }

    public function show(SalesInvoice $salesInvoice): JsonResponse
    {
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

        return response()->json([
            'data' => SalesInvoiceTransformer::item($salesInvoice, withDetails: true),
        ]);
    }

    public function update(
        SaveSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        UpdateSalesInvoiceAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $action->execute($salesInvoice, $request->validated(), $actor);

        return response()->json([
            'message' => __('Sales invoice updated successfully.'),
            'data' => SalesInvoiceTransformer::item($updated, withDetails: true),
        ]);
    }

    public function destroy(
        ManageSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        DeleteSalesInvoiceAction $action,
    ): JsonResponse {
        $action->execute($salesInvoice);

        return response()->json([
            'message' => __('Sales invoice deleted successfully.'),
        ]);
    }

    public function post(
        ManageSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        PostSalesInvoiceAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $posted = $action->execute($salesInvoice, $actor, [
            'payment_mode' => $request->input('payment_mode', 'paid'),
            'amount' => $request->input('initial_payment_amount'),
            'method' => $request->input('initial_payment_method'),
            'reference' => $request->input('initial_payment_reference'),
        ]);

        return response()->json([
            'message' => __('Sales invoice posted successfully.'),
            'data' => SalesInvoiceTransformer::item($posted, withDetails: true),
        ]);
    }

    public function storePayment(
        RecordPaymentRequest $request,
        SalesInvoice $salesInvoice,
        RecordPaymentAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $payment = $action->execute($salesInvoice, $request->validated(), $actor);

        $salesInvoice->refresh()->load([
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

        return response()->json([
            'message' => __('Payment recorded successfully.'),
            'data' => PaymentTransformer::item($payment),
            'invoice' => SalesInvoiceTransformer::item($salesInvoice, withDetails: true),
        ], 201);
    }
}
