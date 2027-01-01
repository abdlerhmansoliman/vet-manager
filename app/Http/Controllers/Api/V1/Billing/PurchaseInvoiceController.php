<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Actions\Billing\CreatePurchaseInvoiceAction;
use App\Actions\Billing\DeletePurchaseInvoiceAction;
use App\Actions\Billing\PostPurchaseInvoiceAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\UpdatePurchaseInvoiceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManagePurchaseInvoiceRequest;
use App\Http\Requests\Billing\RecordPaymentRequest;
use App\Http\Requests\Billing\SavePurchaseInvoiceRequest;
use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Transformers\PaymentTransformer;
use App\Transformers\PurchaseInvoiceTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseInvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $supplierId = trim((string) $request->query('supplier_id', ''));
        $status = trim((string) $request->query('status', ''));
        $returnStatus = trim((string) $request->query('return_status', ''));
        $paymentStatus = trim((string) $request->query('payment_status', ''));

        $invoices = PurchaseInvoice::query()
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
            ->orderByDesc('invoice_date')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => PurchaseInvoiceTransformer::items($invoices),
        ]);
    }

    public function store(
        SavePurchaseInvoiceRequest $request,
        CreatePurchaseInvoiceAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $invoice = $action->execute($request->validated(), $actor);

        return response()->json([
            'message' => __('Purchase invoice created successfully.'),
            'data' => PurchaseInvoiceTransformer::item($invoice, withDetails: true),
        ], 201);
    }

    public function show(PurchaseInvoice $purchaseInvoice): JsonResponse
    {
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

        return response()->json([
            'data' => PurchaseInvoiceTransformer::item($purchaseInvoice, withDetails: true),
        ]);
    }

    public function update(
        SavePurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        UpdatePurchaseInvoiceAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $action->execute($purchaseInvoice, $request->validated(), $actor);

        return response()->json([
            'message' => __('Purchase invoice updated successfully.'),
            'data' => PurchaseInvoiceTransformer::item($updated, withDetails: true),
        ]);
    }

    public function destroy(
        ManagePurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        DeletePurchaseInvoiceAction $action,
    ): JsonResponse {
        $action->execute($purchaseInvoice);

        return response()->json([
            'message' => __('Purchase invoice deleted successfully.'),
        ]);
    }

    public function post(
        ManagePurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        PostPurchaseInvoiceAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $posted = $action->execute($purchaseInvoice, $actor);

        return response()->json([
            'message' => __('Purchase invoice posted and stock received successfully.'),
            'data' => PurchaseInvoiceTransformer::item($posted, withDetails: true),
        ]);
    }

    public function storePayment(
        RecordPaymentRequest $request,
        PurchaseInvoice $purchaseInvoice,
        RecordPaymentAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $payment = $action->execute($purchaseInvoice, $request->validated(), $actor);

        $purchaseInvoice->refresh()->load([
            'supplier',
            'discount',
            'items.product',
            'items.tax',
            'payments.recordedBy',
            'createdBy',
            'postedBy',
        ]);

        return response()->json([
            'message' => __('Payment recorded successfully.'),
            'data' => PaymentTransformer::item($payment),
            'invoice' => PurchaseInvoiceTransformer::item($purchaseInvoice, withDetails: true),
        ], 201);
    }
}
