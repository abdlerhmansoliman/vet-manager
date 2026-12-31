<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\DiscountType;
use App\Enums\PaymentStatus;
use App\Enums\SalesInvoiceItemType;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesInvoiceType;
use App\Enums\TaxType;
use App\Models\Discount;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesInvoiceItemBillable;
use App\Models\Tax;
use App\Models\User;
use App\Services\Billing\InvoiceCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateSalesInvoiceAction
{
    public function __construct(
        private readonly InvoiceCalculator $calculator,
        private readonly PostSalesInvoiceAction $postAction,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, User $actor): SalesInvoice
    {
        return DB::connection('tenant')->transaction(function () use ($data, $actor): SalesInvoice {
            $rawItems = $data['items'] ?? [];
            $this->assertNoDuplicateBillables($rawItems);

            [$discountId, $discountType, $discountValue] = $this->resolveDiscount($data);
            [$preparedItems, $taxSnapshots] = $this->prepareItems($rawItems);

            $totals = $this->calculator->calculate($preparedItems, $discountType, $discountValue);

            $saleType = ! empty($data['sale_type'])
                ? SalesInvoiceType::from((string) $data['sale_type'])
                : SalesInvoiceType::Clinical;

            $isPharmacy = $saleType === SalesInvoiceType::Pharmacy;

            $invoice = SalesInvoice::query()->create([
                'invoice_number' => $this->nextInvoiceNumber(),
                'sale_type' => $saleType,
                'client_id' => ! empty($data['client_id']) ? (string) $data['client_id'] : null,
                'customer_name' => isset($data['customer_name']) && trim((string) $data['customer_name']) !== ''
                    ? trim((string) $data['customer_name'])
                    : null,
                'customer_phone' => isset($data['customer_phone']) && trim((string) $data['customer_phone']) !== ''
                    ? trim((string) $data['customer_phone'])
                    : null,
                'patient_id' => ! $isPharmacy && ! empty($data['patient_id']) ? (string) $data['patient_id'] : null,
                'case_id' => ! $isPharmacy && ! empty($data['case_id']) ? (string) $data['case_id'] : null,
                'reproductive_case_id' => ! $isPharmacy && ! empty($data['reproductive_case_id']) ? (string) $data['reproductive_case_id'] : null,
                'invoice_date' => $data['invoice_date'],
                'due_date' => ! empty($data['due_date']) ? $data['due_date'] : null,
                'status' => SalesInvoiceStatus::Draft,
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

            foreach ($rawItems as $idx => $rawItem) {
                $calcLine = $totals['items'][$idx];
                $taxSnap = $taxSnapshots[$idx];
                $itemType = SalesInvoiceItemType::from((string) $rawItem['item_type']);
                $billableType = ! empty($rawItem['billable_type']) ? (string) $rawItem['billable_type'] : null;
                $billableIds = $billableType !== null ? $this->extractBillableIds($rawItem) : [];

                $invoiceItem = SalesInvoiceItem::query()->create([
                    'sales_invoice_id' => $invoice->id,
                    'item_type' => $itemType,
                    'billable_type' => $billableType,
                    'billable_id' => $billableIds[0] ?? null,
                    'product_id' => ! empty($rawItem['product_id']) ? (string) $rawItem['product_id'] : null,
                    'clinic_service_id' => ! empty($rawItem['clinic_service_id']) ? (string) $rawItem['clinic_service_id'] : null,
                    'description' => trim((string) $rawItem['description']),
                    'quantity' => bcadd((string) $rawItem['quantity'], '0', 4),
                    'unit_label' => isset($rawItem['unit_label']) && trim((string) $rawItem['unit_label']) !== ''
                        ? trim((string) $rawItem['unit_label'])
                        : null,
                    'unit_price' => bcadd((string) $rawItem['unit_price'], '0', 4),
                    'tax_id' => $taxSnap['tax_id'],
                    'tax_name' => $taxSnap['tax_name'],
                    'tax_type' => $taxSnap['tax_type'],
                    'tax_rate' => $taxSnap['tax_rate'],
                    'tax_amount' => $calcLine['tax_amount'],
                    'line_subtotal' => $calcLine['line_subtotal'],
                    'line_total' => $calcLine['line_total'],
                    'deducts_inventory' => $itemType === SalesInvoiceItemType::PharmacyProduct,
                ]);

                if ($billableType !== null && $billableIds !== []) {
                    foreach ($billableIds as $billableId) {
                        SalesInvoiceItemBillable::query()->create([
                            'sales_invoice_item_id' => $invoiceItem->id,
                            'billable_type' => $billableType,
                            'billable_id' => $billableId,
                        ]);
                    }
                }
            }

            if (! empty($data['save_and_post'])) {
                return $this->postAction->execute(
                    $invoice,
                    $actor,
                    [
                        'payment_mode' => $data['payment_mode'] ?? 'paid',
                        'amount' => isset($data['initial_payment_amount']) ? (string) $data['initial_payment_amount'] : null,
                        'method' => isset($data['initial_payment_method']) ? (string) $data['initial_payment_method'] : null,
                        'reference' => isset($data['initial_payment_reference']) ? (string) $data['initial_payment_reference'] : null,
                    ],
                );
            }

            return $invoice->refresh()->load([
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

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     */
    private function assertNoDuplicateBillables(array $rawItems): void
    {
        $seen = [];
        foreach ($rawItems as $idx => $item) {
            if (empty($item['billable_type'])) {
                continue;
            }
            $billableType = (string) $item['billable_type'];
            $ids = $this->extractBillableIds($item);

            foreach ($ids as $id) {
                $key = "{$billableType}:{$id}";
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.billable_id" => [__('Duplicate clinical item cannot be billed twice in the same invoice.')],
                    ]);
                }
                $seen[$key] = true;

                $alreadyBilledLegacy = SalesInvoiceItem::query()
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->where('sales_invoice_items.billable_type', $billableType)
                    ->where('sales_invoice_items.billable_id', $id)
                    ->lockForUpdate()
                    ->exists();

                $alreadyBilledPivot = SalesInvoiceItemBillable::query()
                    ->join('sales_invoice_items', 'sales_invoice_items.id', '=', 'sales_invoice_item_billables.sales_invoice_item_id')
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->where('sales_invoice_item_billables.billable_type', $billableType)
                    ->where('sales_invoice_item_billables.billable_id', $id)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyBilledLegacy || $alreadyBilledPivot) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.billable_id" => [__('This clinical item has already been billed on another active invoice.')],
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $rawItem
     * @return list<string>
     */
    private function extractBillableIds(array $rawItem): array
    {
        $ids = [];
        if (! empty($rawItem['billable_id'])) {
            $ids[] = (string) $rawItem['billable_id'];
        }
        if (is_array($rawItem['billable_ids'] ?? null)) {
            foreach ($rawItem['billable_ids'] as $id) {
                if (is_string($id) && $id !== '') {
                    $ids[] = $id;
                }
            }
        }

        return array_values(array_unique($ids));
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
                'quantity' => (string) $raw['quantity'],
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
        $prefix = "SINV-{$year}-";

        $latest = SalesInvoice::withTrashed()
            ->where('invoice_number', 'like', "{$prefix}%")
            ->orderByDesc('invoice_number')
            ->lockForUpdate()
            ->value('invoice_number');

        $seq = 1;
        if (is_string($latest) && str_starts_with($latest, $prefix)) {
            $seq = ((int) substr($latest, strlen($prefix))) + 1;
        }

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }
}
