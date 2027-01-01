<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Inventory\DeductBatchContainersAction;
use App\Enums\InvoiceReturnStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\ReturnMode;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\InventoryBatch;
use App\Models\InventoryProduct;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\Billing\InvoiceReturnCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostPurchaseReturnAction
{
    public function __construct(
        private readonly DeductBatchContainersAction $deductBatchAction,
        private readonly RecordPaymentAction $recordPaymentAction,
        private readonly GetReturnablePurchaseInvoiceItemsAction $returnableInvoiceItemsAction,
        private readonly InvoiceReturnCalculator $returnCalculator,
    ) {}

    /**
     * Post a draft purchase return: re-validate returnable quantities, deduct sealed containers from each batch,
     * apply automatic credit offset against the original invoice (if linked), and record optional refund payment.
     *
     * @param  array{payment_mode?: string|null, amount?: string|null, method?: string|null, reference?: string|null}  $paymentOptions
     */
    public function execute(InvoiceReturn $invoiceReturn, User $actor, array $paymentOptions = []): InvoiceReturn
    {
        return DB::connection('tenant')->transaction(function () use ($invoiceReturn, $actor, $paymentOptions): InvoiceReturn {
            $locked = InvoiceReturn::query()
                ->with(['items.product', 'items.inventoryBatch'])
                ->where('id', $invoiceReturn->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->return_type !== ReturnType::Purchase) {
                throw ValidationException::withMessages([
                    'return_type' => [__('Only purchase returns can be posted by this action.')],
                ]);
            }

            if ($locked->status !== ReturnStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => [__('Only draft purchase returns can be posted.')],
                ]);
            }

            if ($locked->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => [__('Purchase return must contain at least one item.')],
                ]);
            }

            $lockedInvoice = null;
            if ($locked->return_mode === ReturnMode::InvoiceLinked) {
                $lockedInvoice = PurchaseInvoice::query()
                    ->with('items')
                    ->where('id', $locked->purchase_invoice_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedInvoice->status !== PurchaseInvoiceStatus::Posted) {
                    throw ValidationException::withMessages([
                        'purchase_invoice_id' => [__('Returns can only be posted against posted purchase invoices.')],
                    ]);
                }

                $this->reconcileAndValidateInvoiceLinkedItems($locked, $lockedInvoice);
                $locked->refresh()->load(['items.product', 'items.inventoryBatch']);
            }

            // Deduct sealed containers from each specified batch
            foreach ($locked->items as $item) {
                if (! $item->affects_inventory || ! $item->product_id || ! $item->inventory_batch_id) {
                    continue;
                }

                $product = $item->product ?? InventoryProduct::query()->findOrFail($item->product_id);
                $batch = $item->inventoryBatch ?? InventoryBatch::query()->findOrFail($item->inventory_batch_id);

                $this->deductBatchAction->execute(
                    product: $product,
                    batch: $batch,
                    containersCount: (int) $item->containers_count,
                    actor: $actor,
                    operationId: (string) $locked->id,
                    idempotencyKey: (string) $item->id,
                    reason: __('Purchase Return :number', ['number' => $locked->return_number]),
                );
            }

            $totalAmount = bcadd((string) $locked->total_amount, '0', 4);
            $creditApplied = '0.0000';
            $refundableAmount = $totalAmount;

            if ($lockedInvoice instanceof PurchaseInvoice) {
                $invoiceRemainingBefore = $lockedInvoice->remainingAmount();
                $creditApplied = bccomp($totalAmount, $invoiceRemainingBefore, 4) > 0
                    ? $invoiceRemainingBefore
                    : $totalAmount;
                $refundableAmount = bcsub($totalAmount, $creditApplied, 4);
            }

            $locked->update([
                'status' => ReturnStatus::Posted,
                'credit_applied_amount' => $creditApplied,
                'refundable_amount' => $refundableAmount,
                'posted_by_user_id' => $actor->id,
                'posted_at' => now(),
            ]);

            if ($lockedInvoice instanceof PurchaseInvoice) {
                $newReturnedAmount = bcadd((string) ($lockedInvoice->returned_amount ?? '0.0000'), $totalAmount, 4);
                $newReturnStatus = $this->computeInvoiceReturnStatus($lockedInvoice);

                $lockedInvoice->fill([
                    'returned_amount' => $newReturnedAmount,
                    'return_status' => $newReturnStatus,
                ]);
                if (bccomp($lockedInvoice->remainingAmount(), '0.0000', 4) === 0) {
                    $lockedInvoice->payment_status = PaymentStatus::Paid;
                }
                $lockedInvoice->save();
            }

            $locked->refresh();

            if (bccomp($refundableAmount, '0.0000', 4) === 0) {
                $locked->update(['payment_status' => PaymentStatus::Paid]);
            } else {
                $paymentMode = (string) ($paymentOptions['payment_mode'] ?? 'unpaid');
                if ($paymentMode === 'paid') {
                    $this->recordPaymentAction->execute(
                        $locked,
                        [
                            'amount' => $refundableAmount,
                            'payment_date' => $locked->return_date?->format('Y-m-d') ?? now()->toDateString(),
                            'payment_method' => $paymentOptions['method'] ?? PaymentMethod::Cash->value,
                            'reference_number' => $paymentOptions['reference'] ?? null,
                        ],
                        $actor,
                    );
                } elseif ($paymentMode === 'partial') {
                    $initAmount = bcadd((string) ($paymentOptions['amount'] ?? '0'), '0', 4);
                    if (bccomp($initAmount, '0.0000', 4) <= 0) {
                        throw ValidationException::withMessages([
                            'initial_payment_amount' => [__('Initial refund amount must be greater than zero for partial refunds.')],
                        ]);
                    }

                    $this->recordPaymentAction->execute(
                        $locked,
                        [
                            'amount' => $initAmount,
                            'payment_date' => $locked->return_date?->format('Y-m-d') ?? now()->toDateString(),
                            'payment_method' => $paymentOptions['method'] ?? PaymentMethod::Cash->value,
                            'reference_number' => $paymentOptions['reference'] ?? null,
                        ],
                        $actor,
                    );
                }
            }

            return $locked->refresh()->load([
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
        });
    }

    private function reconcileAndValidateInvoiceLinkedItems(InvoiceReturn $lockedReturn, PurchaseInvoice $lockedInvoice): void
    {
        $returnable = $this->returnableInvoiceItemsAction->execute($lockedInvoice);
        $returnableById = collect($returnable['items'])->keyBy('purchase_invoice_item_id');

        $calcLines = [];
        foreach ($lockedReturn->items as $idx => $item) {
            $info = $returnableById->get((string) $item->purchase_invoice_item_id);
            if ($info === null) {
                throw ValidationException::withMessages([
                    "items.{$idx}.purchase_invoice_item_id" => [__('Return item no longer matches the original invoice.')],
                ]);
            }

            $qty = (int) $item->containers_count;
            $maxReturnable = (int) $info['max_returnable_containers'];
            if ($qty > $maxReturnable) {
                throw ValidationException::withMessages([
                    "items.{$idx}.containers_count" => [__(
                        "Return quantity (:qty) exceeds maximum returnable sealed containers (:max) for ':product'.",
                        [
                            'qty' => $qty,
                            'max' => $maxReturnable,
                            'product' => (string) ($info['product_name'] ?? 'Product'),
                        ]
                    )],
                ]);
            }

            $calcLines[] = [
                'return_qty' => $qty,
                'orig_qty' => (int) $info['purchased_containers'],
                'unit_price' => $info['raw_unit_price'],
                'orig_line_subtotal' => $info['orig_line_subtotal'],
                'orig_line_tax' => $info['orig_line_tax'],
                'orig_line_total' => $info['orig_line_total'],
                'tax_rate' => $info['tax_rate'],
                'tax_type' => $info['tax_type'],
                'previously_returned_qty' => (int) $info['previously_returned_containers'],
                'previously_returned_discount' => $info['previously_returned_discount'],
                'previously_returned_tax' => $info['previously_returned_tax'],
                'previously_returned_total' => $info['previously_returned_total'],
            ];
        }

        $recalculated = $this->returnCalculator->calculateLinkedItems($calcLines);

        foreach ($lockedReturn->items as $idx => $item) {
            $calc = $recalculated['items'][$idx];
            $item->update([
                'discount_amount' => $calc['discount_amount'],
                'tax_amount' => $calc['tax_amount'],
                'line_subtotal' => $calc['line_subtotal'],
                'line_total' => $calc['line_total'],
            ]);
        }

        $lockedReturn->update([
            'subtotal' => $recalculated['subtotal'],
            'discount_amount' => $recalculated['discount_amount'],
            'tax_amount' => $recalculated['tax_amount'],
            'total_amount' => $recalculated['total_amount'],
        ]);
    }

    private function computeInvoiceReturnStatus(PurchaseInvoice $invoice): InvoiceReturnStatus
    {
        $itemIds = $invoice->items->pluck('id')->all();
        $returnedByItem = InvoiceReturnItem::query()
            ->join('invoice_returns', 'invoice_return_items.invoice_return_id', '=', 'invoice_returns.id')
            ->whereNull('invoice_returns.deleted_at')
            ->where(function ($q): void {
                $q->where('invoice_returns.status', ReturnStatus::Posted->value);
            })
            ->whereIn('invoice_return_items.purchase_invoice_item_id', $itemIds)
            ->groupBy('invoice_return_items.purchase_invoice_item_id')
            ->selectRaw('invoice_return_items.purchase_invoice_item_id as item_id, COALESCE(SUM(invoice_return_items.containers_count), 0) as qty')
            ->pluck('qty', 'item_id');

        $allReturned = true;
        foreach ($invoice->items as $item) {
            $returnedQty = (int) ($returnedByItem->get($item->id) ?? 0);
            if ($returnedQty < (int) $item->containers_count) {
                $allReturned = false;
                break;
            }
        }

        return $allReturned ? InvoiceReturnStatus::Full : InvoiceReturnStatus::Partial;
    }
}
