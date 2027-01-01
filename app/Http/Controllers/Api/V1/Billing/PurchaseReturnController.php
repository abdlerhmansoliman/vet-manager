<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Actions\Billing\CreatePurchaseReturnAction;
use App\Actions\Billing\DeletePurchaseReturnAction;
use App\Actions\Billing\GetReturnableBatchesAction;
use App\Actions\Billing\GetReturnablePurchaseInvoiceItemsAction;
use App\Actions\Billing\PostPurchaseReturnAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\UpdatePurchaseReturnAction;
use App\Enums\ReturnType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManagePurchaseReturnRequest;
use App\Http\Requests\Billing\RecordPaymentRequest;
use App\Http\Requests\Billing\SavePurchaseReturnRequest;
use App\Models\InvoiceReturn;
use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Transformers\InvoiceReturnTransformer;
use App\Transformers\PaymentTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseReturnController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $supplierId = trim((string) $request->query('supplier_id', ''));
        $returnMode = trim((string) $request->query('return_mode', ''));
        $status = trim((string) $request->query('status', ''));
        $paymentStatus = trim((string) $request->query('payment_status', ''));
        $purchaseInvoiceId = trim((string) $request->query('purchase_invoice_id', ''));

        $returns = InvoiceReturn::query()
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
            ->when($purchaseInvoiceId !== '', fn ($q) => $q->where('purchase_invoice_id', $purchaseInvoiceId))
            ->orderByDesc('return_date')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => InvoiceReturnTransformer::items($returns),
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

    public function returnableBatches(
        Request $request,
        GetReturnableBatchesAction $action,
    ): JsonResponse {
        $productId = trim((string) $request->query('product_id', ''));

        return response()->json([
            'data' => $action->execute($productId !== '' ? $productId : null),
        ]);
    }

    public function store(
        SavePurchaseReturnRequest $request,
        CreatePurchaseReturnAction $action,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $invoiceReturn = $action->execute($request->validated(), $actor);

        return response()->json([
            'message' => __('Purchase return created successfully.'),
            'data' => InvoiceReturnTransformer::item($invoiceReturn, withDetails: true),
        ], 201);
    }

    public function show(InvoiceReturn $invoiceReturn): JsonResponse
    {
        $this->ensurePurchaseReturn($invoiceReturn);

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

        return response()->json([
            'data' => InvoiceReturnTransformer::item($invoiceReturn, withDetails: true),
        ]);
    }

    public function update(
        SavePurchaseReturnRequest $request,
        InvoiceReturn $invoiceReturn,
        UpdatePurchaseReturnAction $action,
    ): JsonResponse {
        $this->ensurePurchaseReturn($invoiceReturn);

        /** @var User $actor */
        $actor = $request->user();
        $updated = $action->execute($invoiceReturn, $request->validated(), $actor);

        return response()->json([
            'message' => __('Purchase return updated successfully.'),
            'data' => InvoiceReturnTransformer::item($updated, withDetails: true),
        ]);
    }

    public function destroy(
        ManagePurchaseReturnRequest $request,
        InvoiceReturn $invoiceReturn,
        DeletePurchaseReturnAction $action,
    ): JsonResponse {
        $this->ensurePurchaseReturn($invoiceReturn);
        $action->execute($invoiceReturn);

        return response()->json([
            'message' => __('Purchase return deleted successfully.'),
        ]);
    }

    public function post(
        ManagePurchaseReturnRequest $request,
        InvoiceReturn $invoiceReturn,
        PostPurchaseReturnAction $action,
    ): JsonResponse {
        $this->ensurePurchaseReturn($invoiceReturn);

        /** @var User $actor */
        $actor = $request->user();
        $posted = $action->execute($invoiceReturn, $actor, [
            'payment_mode' => $request->input('payment_mode', 'unpaid'),
            'amount' => $request->input('initial_payment_amount'),
            'method' => $request->input('initial_payment_method'),
            'reference' => $request->input('initial_payment_reference'),
        ]);

        return response()->json([
            'message' => __('Purchase return posted and inventory deducted successfully.'),
            'data' => InvoiceReturnTransformer::item($posted, withDetails: true),
        ]);
    }

    public function storePayment(
        RecordPaymentRequest $request,
        InvoiceReturn $invoiceReturn,
        RecordPaymentAction $action,
    ): JsonResponse {
        $this->ensurePurchaseReturn($invoiceReturn);

        /** @var User $actor */
        $actor = $request->user();
        $payment = $action->execute($invoiceReturn, $request->validated(), $actor);

        $invoiceReturn->refresh()->load([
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

        return response()->json([
            'message' => __('Refund payment recorded successfully.'),
            'data' => PaymentTransformer::item($payment),
            'invoice_return' => InvoiceReturnTransformer::item($invoiceReturn, withDetails: true),
        ], 201);
    }

    private function ensurePurchaseReturn(InvoiceReturn $invoiceReturn): void
    {
        if ($invoiceReturn->return_type !== ReturnType::Purchase) {
            abort(404);
        }
    }
}
