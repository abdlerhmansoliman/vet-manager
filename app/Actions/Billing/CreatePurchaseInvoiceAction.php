<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\DiscountType;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\TaxType;
use App\Models\Discount;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\Tax;
use App\Models\User;
use App\Services\Billing\InvoiceCalculator;
use Illuminate\Support\Facades\DB;

class CreatePurchaseInvoiceAction
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly PostPurchaseInvoiceAction $postAction,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): PurchaseInvoice
    {
        return DB::connection('tenant')->transaction(function () use ($data, $actor): PurchaseInvoice {
            [$discountId, $discountType, $discountValue] = $this->resolveDiscount($data);
            [$preparedItems, $taxSnapshots] = $this->prepareItems($data['items'] ?? []);

            $totals = $this->calculator->calculate($preparedItems, $discountType, $discountValue);

            $invoice = PurchaseInvoice::query()->create([
                'invoice_number' => $this->nextInvoiceNumber(),
                'supplier_invoice_number' => isset($data['supplier_invoice_number']) && trim((string) $data['supplier_invoice_number']) !== ''
                    ? trim((string) $data['supplier_invoice_number'])
                    : null,
                'supplier_id' => $data['supplier_id'],
                'invoice_date' => $data['invoice_date'],
                'due_date' => $data['due_date'] ?? null,
                'status' => PurchaseInvoiceStatus::Draft,
                'subtotal' => $totals['subtotal'],
                'discount_id' => $discountId,
                'discount_type' => $discountType?->value,
                'discount_value' => $discountValue,
                'discount_amount' => $totals['discount_amount'],
                'tax_amount' => $totals['tax_amount'],
                'total_amount' => $totals['total_amount'],
                'paid_amount' => '0.0000',
                'payment_status' => PaymentStatus::Unpaid,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($data['items'] as $idx => $rawItem) {
                $calcLine = $totals['items'][$idx];
                $taxSnap = $taxSnapshots[$idx];

                PurchaseInvoiceItem::query()->create([
                    'purchase_invoice_id' => $invoice->id,
                    'product_id' => $rawItem['product_id'],
                    'batch_number' => isset($rawItem['batch_number']) && trim((string) $rawItem['batch_number']) !== ''
                        ? strtoupper(trim((string) $rawItem['batch_number']))
                        : null,
                    'expiration_date' => ! empty($rawItem['expiration_date']) ? $rawItem['expiration_date'] : null,
                    'containers_count' => (int) $rawItem['containers_count'],
                    'base_quantity_per_container' => bcadd((string) $rawItem['base_quantity_per_container'], '0', 4),
                    'unit_price' => bcadd((string) $rawItem['unit_price'], '0', 4),
                    'tax_id' => $taxSnap['tax_id'],
                    'tax_name' => $taxSnap['tax_name'],
                    'tax_type' => $taxSnap['tax_type'],
                    'tax_rate' => $taxSnap['tax_rate'],
                    'tax_amount' => $calcLine['tax_amount'],
                    'line_subtotal' => $calcLine['line_subtotal'],
                    'line_total' => $calcLine['line_total'],
                ]);
            }

            if (! empty($data['save_and_post'])) {
                return $this->postAction->execute(
                    $invoice,
                    $actor,
                    [
                        'amount' => isset($data['initial_payment_amount']) ? (string) $data['initial_payment_amount'] : null,
                        'method' => isset($data['initial_payment_method']) ? (string) $data['initial_payment_method'] : null,
                        'reference' => isset($data['initial_payment_reference']) ? (string) $data['initial_payment_reference'] : null,
                    ]
                );
            }

            return $invoice->refresh()->load(['supplier', 'discount', 'items.product', 'items.tax', 'payments.recordedBy', 'createdBy', 'postedBy']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?DiscountType, 2: string}
     */
    private function resolveDiscount(array $data): array
    {
        if (! empty($data['discount_id'])) {
            $discount = Discount::query()->find((string) $data['discount_id']);
            if ($discount instanceof Discount) {
                return [
                    $discount->id,
                    $discount->type instanceof DiscountType ? $discount->type : DiscountType::from((string) $discount->type),
                    bcadd((string) $discount->value, '0', 4),
                ];
            }
        }

        if (! empty($data['discount_type'])) {
            $type = $data['discount_type'] instanceof DiscountType
                ? $data['discount_type']
                : DiscountType::from((string) $data['discount_type']);

            return [
                null,
                $type,
                bcadd((string) ($data['discount_value'] ?? '0'), '0', 4),
            ];
        }

        return [null, null, '0.0000'];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array{
     *   0: list<array{quantity: string, unit_price: string, tax_rate: string, tax_type: string}>,
     *   1: list<array{tax_id: ?string, tax_name: ?string, tax_type: string, tax_rate: string}>
     * }
     */
    private function prepareItems(array $rawItems): array
    {
        $taxIds = collect($rawItems)->pluck('tax_id')->filter()->unique()->values()->all();
        $taxesById = $taxIds !== []
            ? Tax::query()->whereIn('id', $taxIds)->get()->keyBy('id')
            : collect();

        $calcInput = [];
        $snapshots = [];

        foreach ($rawItems as $raw) {
            $tax = ! empty($raw['tax_id']) ? $taxesById->get((string) $raw['tax_id']) : null;
            $rate = $tax instanceof Tax ? bcadd((string) $tax->rate, '0', 4) : '0.0000';
            $taxType = $tax instanceof Tax
                ? ($tax->type instanceof TaxType ? $tax->type->value : (string) ($tax->type ?: TaxType::Percentage->value))
                : TaxType::Percentage->value;

            $calcInput[] = [
                'quantity' => (string) $raw['containers_count'],
                'unit_price' => (string) $raw['unit_price'],
                'tax_rate' => $rate,
                'tax_type' => $taxType,
            ];

            $snapshots[] = [
                'tax_id' => $tax instanceof Tax ? $tax->id : null,
                'tax_name' => $tax instanceof Tax ? $tax->name : null,
                'tax_type' => $taxType,
                'tax_rate' => $rate,
            ];
        }

        return [$calcInput, $snapshots];
    }

    private function nextInvoiceNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "PINV-{$year}-";

        $latest = PurchaseInvoice::withTrashed()
            ->where('invoice_number', 'like', "{$prefix}%")
            ->orderByDesc('invoice_number')
            ->lockForUpdate()
            ->value('invoice_number');

        $nextSeq = 1;
        if (is_string($latest) && str_starts_with($latest, $prefix)) {
            $tail = (int) substr($latest, strlen($prefix));
            $nextSeq = $tail + 1;
        }

        return $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }
}
