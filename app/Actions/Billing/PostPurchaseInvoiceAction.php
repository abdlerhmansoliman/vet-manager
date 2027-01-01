<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Inventory\ReceiveStockAction;
use App\DTOs\Inventory\ReceiveStockDTO;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\StockSourceType;
use App\Models\InventoryProduct;
use App\Models\PurchaseInvoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostPurchaseInvoiceAction
{
    public function __construct(
        private readonly ReceiveStockAction $receiveStockAction,
        private readonly RecordPaymentAction $recordPaymentAction,
    ) {}

    /**
     * Post a draft purchase invoice, ingesting all items into inventory and optionally recording an initial payment.
     *
     * @param  array{amount?: string|null, method?: string|null, reference?: string|null}  $initialPayment
     */
    public function execute(PurchaseInvoice $invoice, User $actor, array $initialPayment = []): PurchaseInvoice
    {
        return DB::connection('tenant')->transaction(function () use ($invoice, $actor, $initialPayment): PurchaseInvoice {
            $locked = PurchaseInvoice::query()
                ->with('items')
                ->where('id', $invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== PurchaseInvoiceStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => [__('Only draft purchase invoices can be posted.')],
                ]);
            }

            if ($locked->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => [__('Purchase invoice must contain at least one item.')],
                ]);
            }

            $today = now()->toDateString();
            foreach ($locked->items as $idx => $item) {
                $batchNumber = trim((string) ($item->batch_number ?? ''));
                $expiry = $item->expiration_date?->format('Y-m-d');

                if ($batchNumber === '') {
                    throw ValidationException::withMessages([
                        "items.{$idx}.batch_number" => [__('Batch number is required to post a purchase invoice.')],
                    ]);
                }

                if ($expiry === null || $expiry <= $today) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.expiration_date" => [__('A future expiration date is required to post a purchase invoice.')],
                    ]);
                }
            }

            foreach ($locked->items as $item) {
                $receiveResult = $this->receiveStockAction->execute(
                    new ReceiveStockDTO(
                        productId: (string) $item->product_id,
                        batchNumber: strtoupper(trim((string) $item->batch_number)),
                        expirationDate: (string) $item->expiration_date?->format('Y-m-d'),
                        packageBuyPrice: (string) $item->unit_price,
                        containersCount: (int) $item->containers_count,
                        baseQuantityPerContainer: (string) $item->base_quantity_per_container,
                        operationId: (string) $locked->id,
                        sourceType: StockSourceType::PurchaseInvoice,
                        reason: __('Purchase Invoice :number', ['number' => $locked->invoice_number]),
                    ),
                    $actor,
                );

                $item->update([
                    'inventory_batch_id' => $receiveResult['batch']->id,
                ]);

                InventoryProduct::query()
                    ->where('id', $item->product_id)
                    ->update([
                        'default_purchase_price' => bcadd((string) $item->unit_price, '0', 4),
                    ]);
            }

            $locked->update([
                'status' => PurchaseInvoiceStatus::Posted,
                'posted_by_user_id' => $actor->id,
                'posted_at' => now(),
            ]);

            $locked->refresh();

            if (bccomp((string) $locked->total_amount, '0.0000', 4) === 0) {
                $locked->update(['payment_status' => PaymentStatus::Paid]);
            } else {
                $initAmount = (string) ($initialPayment['amount'] ?? '0');
                if ($initAmount !== '' && bccomp($initAmount, '0.0000', 4) > 0) {
                    $this->recordPaymentAction->execute(
                        $locked,
                        [
                            'amount' => $initAmount,
                            'payment_date' => $locked->invoice_date?->format('Y-m-d') ?? now()->toDateString(),
                            'payment_method' => $initialPayment['method'] ?? PaymentMethod::Cash->value,
                            'reference_number' => $initialPayment['reference'] ?? null,
                        ],
                        $actor,
                    );
                }
            }

            return $locked->refresh()->load(['supplier', 'discount', 'items.product', 'items.tax', 'payments.recordedBy', 'createdBy', 'postedBy']);
        });
    }
}
