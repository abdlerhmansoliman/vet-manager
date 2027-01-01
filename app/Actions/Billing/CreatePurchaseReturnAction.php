<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\InvoiceReturn;
use App\Models\InvoiceReturnItem;
use App\Models\User;
use App\Services\Billing\PurchaseReturnPayloadService;
use Illuminate\Support\Facades\DB;

class CreatePurchaseReturnAction
{
    public function __construct(
        private readonly PurchaseReturnPayloadService $payloadService,
        private readonly PostPurchaseReturnAction $postAction,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): InvoiceReturn
    {
        return DB::connection('tenant')->transaction(function () use ($data, $actor): InvoiceReturn {
            $prepared = $this->payloadService->prepare($data);

            $invoiceReturn = InvoiceReturn::query()->create([
                'return_number' => $this->nextReturnNumber(),
                'return_type' => ReturnType::Purchase,
                'return_mode' => $prepared['return_mode'],
                'purchase_invoice_id' => $prepared['purchase_invoice_id'],
                'supplier_id' => $prepared['supplier_id'],
                'return_date' => $data['return_date'],
                'status' => ReturnStatus::Draft,
                'subtotal' => $prepared['subtotal'],
                'discount_id' => $prepared['discount_id'],
                'discount_type' => $prepared['discount_type'],
                'discount_value' => $prepared['discount_value'],
                'discount_amount' => $prepared['discount_amount'],
                'tax_amount' => $prepared['tax_amount'],
                'total_amount' => $prepared['total_amount'],
                'credit_applied_amount' => '0.0000',
                'refundable_amount' => $prepared['total_amount'],
                'paid_amount' => '0.0000',
                'payment_status' => PaymentStatus::Unpaid,
                'reason' => isset($data['reason']) && trim((string) $data['reason']) !== '' ? trim((string) $data['reason']) : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($prepared['items'] as $itemData) {
                InvoiceReturnItem::query()->create([
                    'invoice_return_id' => $invoiceReturn->id,
                    ...$itemData,
                ]);
            }

            if (! empty($data['save_and_post'])) {
                return $this->postAction->execute(
                    $invoiceReturn,
                    $actor,
                    [
                        'payment_mode' => isset($data['payment_mode']) ? (string) $data['payment_mode'] : 'unpaid',
                        'amount' => isset($data['initial_payment_amount']) ? (string) $data['initial_payment_amount'] : null,
                        'method' => isset($data['initial_payment_method']) ? (string) $data['initial_payment_method'] : null,
                        'reference' => isset($data['initial_payment_reference']) ? (string) $data['initial_payment_reference'] : null,
                    ],
                );
            }

            return $invoiceReturn->refresh()->load([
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

    private function nextReturnNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "PRET-{$year}-";

        $latest = InvoiceReturn::withTrashed()
            ->where('return_number', 'like', "{$prefix}%")
            ->orderByDesc('return_number')
            ->lockForUpdate()
            ->value('return_number');

        $nextSeq = 1;
        if (is_string($latest) && str_starts_with($latest, $prefix)) {
            $tail = (int) substr($latest, strlen($prefix));
            $nextSeq = $tail + 1;
        }

        return $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
