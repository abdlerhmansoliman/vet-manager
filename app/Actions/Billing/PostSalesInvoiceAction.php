<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\StockMovementType;
use App\Models\InventoryProduct;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Inventory\InventoryDeductionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostSalesInvoiceAction
{
    public function __construct(
        private readonly InventoryDeductionService $deductionService,
        private readonly RecordPaymentAction $recordPaymentAction,
    ) {}

    /**
     * Post a draft sales invoice, deduct stock ONLY for take-home pharmacy products, and record payment per payment_mode.
     *
     * @param  array{payment_mode?: string|null, amount?: string|null, method?: string|null, reference?: string|null}  $paymentOptions
     */
    public function execute(SalesInvoice $invoice, User $actor, array $paymentOptions = []): SalesInvoice
    {
        return DB::connection('tenant')->transaction(function () use ($invoice, $actor, $paymentOptions): SalesInvoice {
            $locked = SalesInvoice::query()
                ->with(['items.product'])
                ->where('id', $invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SalesInvoiceStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => [__('Only draft sales invoices can be posted.')],
                ]);
            }

            if ($locked->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => [__('Sales invoice must contain at least one item.')],
                ]);
            }

            $totalAmount = bcadd((string) $locked->total_amount, '0', 4);
            $paymentMode = (string) ($paymentOptions['payment_mode'] ?? 'paid');

            if ($locked->client_id === null && bccomp($totalAmount, '0.0000', 4) > 0 && $paymentMode !== 'paid') {
                throw ValidationException::withMessages([
                    'payment_mode' => [__('Walk-in invoices without a registered client must be paid in full.')],
                ]);
            }

            // Deduct stock ONLY for take-home pharmacy products (full containers)
            foreach ($locked->items as $item) {
                if (! $item->deducts_inventory || ! $item->product_id) {
                    continue;
                }

                /** @var InventoryProduct $product */
                $product = $item->product ?? InventoryProduct::query()->findOrFail($item->product_id);
                $factor = (string) ($product->packaging_factor ?? '1.0000');
                $requiredBaseQty = bcmul((string) $item->quantity, $factor, 4);

                $this->deductionService->deduct(
                    product: $product,
                    requiredQuantity: $requiredBaseQty,
                    actor: $actor,
                    movementType: StockMovementType::Dispense,
                    witness: null,
                    reason: __('Sales Invoice :number', ['number' => $locked->invoice_number]),
                    idempotencyKey: (string) $item->id,
                );
            }

            $locked->update([
                'status' => SalesInvoiceStatus::Posted,
                'posted_by_user_id' => $actor->id,
                'posted_at' => now(),
            ]);

            $locked->refresh();

            if (bccomp($totalAmount, '0.0000', 4) === 0) {
                $locked->update(['payment_status' => PaymentStatus::Paid]);
            } elseif ($paymentMode === 'paid') {
                $this->recordPaymentAction->execute(
                    $locked,
                    [
                        'amount' => $totalAmount,
                        'payment_date' => $locked->invoice_date?->format('Y-m-d') ?? now()->toDateString(),
                        'payment_method' => $paymentOptions['method'] ?? PaymentMethod::Cash->value,
                        'reference_number' => $paymentOptions['reference'] ?? null,
                    ],
                    $actor,
                );
            } elseif ($paymentMode === 'partial') {
                $initAmount = bcadd((string) ($paymentOptions['amount'] ?? '0'), '0', 4);
                if (bccomp($initAmount, '0.0000', 4) <= 0) {
                    throw ValidationException::withMessages([
                        'initial_payment_amount' => [__('Initial payment amount must be greater than zero for partial payments.')],
                    ]);
                }

                $this->recordPaymentAction->execute(
                    $locked,
                    [
                        'amount' => $initAmount,
                        'payment_date' => $locked->invoice_date?->format('Y-m-d') ?? now()->toDateString(),
                        'payment_method' => $paymentOptions['method'] ?? PaymentMethod::Cash->value,
                        'reference_number' => $paymentOptions['reference'] ?? null,
                    ],
                    $actor,
                );
            }

            return $locked->refresh()->load([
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
        });
    }
}
