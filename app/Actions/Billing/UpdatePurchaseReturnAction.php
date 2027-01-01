<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\User;
use App\Services\Billing\PurchaseReturnPayloadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdatePurchaseReturnAction
{
    public function __construct(
        private readonly PurchaseReturnPayloadService $payloadService,
        private readonly PostPurchaseReturnAction $postAction,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(InvoiceReturn $invoiceReturn, array $data, User $actor): InvoiceReturn
    {
        return DB::connection('tenant')->transaction(function () use ($invoiceReturn, $data, $actor): InvoiceReturn {
            $locked = InvoiceReturn::query()
                ->where('id', $invoiceReturn->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->return_type !== ReturnType::Purchase) {
                throw ValidationException::withMessages([
                    'return_type' => [__('Only purchase returns can be updated by this action.')],
                ]);
            }

            if ($locked->status !== ReturnStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => [__('Posted purchase returns cannot be modified.')],
                ]);
            }

            $prepared = $this->payloadService->prepare($data);

            $locked->update([
                'return_mode' => $prepared['return_mode'],
                'purchase_invoice_id' => $prepared['purchase_invoice_id'],
                'supplier_id' => $prepared['supplier_id'],
                'return_date' => $data['return_date'],
                'subtotal' => $prepared['subtotal'],
                'discount_id' => $prepared['discount_id'],
                'discount_type' => $prepared['discount_type'],
                'discount_value' => $prepared['discount_value'],
                'discount_amount' => $prepared['discount_amount'],
                'tax_amount' => $prepared['tax_amount'],
                'total_amount' => $prepared['total_amount'],
                'refundable_amount' => $prepared['total_amount'],
                'reason' => isset($data['reason']) && trim((string) $data['reason']) !== '' ? trim((string) $data['reason']) : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            $locked->items()->delete();
            foreach ($prepared['items'] as $itemData) {
                InvoiceReturnItem::query()->create([
                    'invoice_return_id' => $locked->id,
                    ...$itemData,
                ]);
            }

            if (! empty($data['save_and_post'])) {
                return $this->postAction->execute(
                    $locked,
                    $actor,
                    [
                        'payment_mode' => isset($data['payment_mode']) ? (string) $data['payment_mode'] : 'unpaid',
                        'amount' => isset($data['initial_payment_amount']) ? (string) $data['initial_payment_amount'] : null,
                        'method' => isset($data['initial_payment_method']) ? (string) $data['initial_payment_method'] : null,
                        'reference' => isset($data['initial_payment_reference']) ? (string) $data['initial_payment_reference'] : null,
                    ],
                );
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
}
