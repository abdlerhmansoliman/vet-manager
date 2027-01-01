<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Actions\Billing\GetReturnablePurchaseInvoiceItemsAction;
use App\Enums\ContainerStatus;
use App\Enums\DiscountType;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\ReturnMode;
use App\Enums\TaxType;
use App\Models\Discount;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryProduct;
use App\Models\PurchaseInvoice;
use App\Models\Tax;
use Illuminate\Validation\ValidationException;

class PurchaseReturnPayloadService
{
    public function __construct(
        private readonly InvoiceCalculator $invoiceCalculator,
        private readonly InvoiceReturnCalculator $returnCalculator,
        private readonly GetReturnablePurchaseInvoiceItemsAction $returnableInvoiceItemsAction,
    ) {}

    /**
     * Validate and compute return header totals and normalized line payloads.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *   return_mode: ReturnMode,
     *   purchase_invoice_id: ?string,
     *   supplier_id: string,
     *   discount_id: ?string,
     *   discount_type: ?string,
     *   discount_value: string,
     *   subtotal: string,
     *   discount_amount: string,
     *   tax_amount: string,
     *   total_amount: string,
     *   items: list<array<string, mixed>>
     * }
     */
    public function prepare(array $data): array
    {
        $mode = $data['return_mode'] instanceof ReturnMode
            ? $data['return_mode']
            : ReturnMode::from((string) $data['return_mode']);

        if ($mode === ReturnMode::InvoiceLinked) {
            return $this->prepareInvoiceLinked($data);
        }

        return $this->prepareStandalone($data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepareInvoiceLinked(array $data): array
    {
        $invoice = PurchaseInvoice::query()
            ->with(['items.product', 'items.tax'])
            ->findOrFail((string) $data['purchase_invoice_id']);

        if ($invoice->status !== PurchaseInvoiceStatus::Posted) {
            throw ValidationException::withMessages([
                'purchase_invoice_id' => [__('Returns can only be created for posted purchase invoices.')],
            ]);
        }

        $returnable = $this->returnableInvoiceItemsAction->execute($invoice);
        $returnableById = collect($returnable['items'])->keyBy('purchase_invoice_item_id');

        $rawItems = $data['items'] ?? [];
        $seenItemIds = [];
        $calcLines = [];
        $meta = [];

        foreach ($rawItems as $idx => $raw) {
            $pinvItemId = (string) ($raw['purchase_invoice_item_id'] ?? '');
            if ($pinvItemId === '' || ! $returnableById->has($pinvItemId)) {
                throw ValidationException::withMessages([
                    "items.{$idx}.purchase_invoice_item_id" => [__('Selected item does not belong to the specified purchase invoice.')],
                ]);
            }

            if (in_array($pinvItemId, $seenItemIds, true)) {
                throw ValidationException::withMessages([
                    "items.{$idx}.purchase_invoice_item_id" => [__('Duplicate invoice item in the same return is not allowed.')],
                ]);
            }
            $seenItemIds[] = $pinvItemId;

            $info = $returnableById->get($pinvItemId);
            $qty = (int) $raw['containers_count'];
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

            $origItem = $invoice->items->firstWhere('id', $pinvItemId);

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

            $meta[] = [
                'purchase_invoice_item_id' => $pinvItemId,
                'product_id' => $info['product_id'],
                'inventory_batch_id' => $info['inventory_batch_id'],
                'batch_number' => $info['batch_number'],
                'expiration_date' => $info['expiration_date'],
                'description' => (string) ($info['product_name'] ?? 'Product'),
                'containers_count' => $qty,
                'quantity' => bcadd((string) $qty, '0', 4),
                'base_quantity_per_container' => $origItem ? (string) $origItem->base_quantity_per_container : '1.0000',
                'unit_price' => $info['raw_unit_price'],
                'tax_id' => $info['tax_id'],
                'tax_name' => $info['tax_name'],
                'tax_type' => $info['tax_type'],
                'tax_rate' => $info['tax_rate'],
            ];
        }

        $totals = $this->returnCalculator->calculateLinkedItems($calcLines);
        $itemsPayload = [];
        foreach ($meta as $idx => $m) {
            $calc = $totals['items'][$idx];
            $itemsPayload[] = [
                ...$m,
                'discount_amount' => $calc['discount_amount'],
                'tax_amount' => $calc['tax_amount'],
                'line_subtotal' => $calc['line_subtotal'],
                'line_total' => $calc['line_total'],
                'affects_inventory' => true,
            ];
        }

        return [
            'return_mode' => ReturnMode::InvoiceLinked,
            'purchase_invoice_id' => (string) $invoice->id,
            'supplier_id' => (string) $invoice->supplier_id,
            'discount_id' => $invoice->discount_id ? (string) $invoice->discount_id : null,
            'discount_type' => $invoice->discount_type instanceof \BackedEnum
                ? $invoice->discount_type->value
                : $invoice->discount_type,
            'discount_value' => bcadd((string) ($invoice->discount_value ?? '0'), '0', 4),
            'subtotal' => $totals['subtotal'],
            'discount_amount' => $totals['discount_amount'],
            'tax_amount' => $totals['tax_amount'],
            'total_amount' => $totals['total_amount'],
            'items' => $itemsPayload,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function prepareStandalone(array $data): array
    {
        [$discountId, $discountType, $discountValue] = $this->resolveDiscount($data);
        $rawItems = $data['items'] ?? [];

        $batchIds = collect($rawItems)->pluck('inventory_batch_id')->filter()->unique()->values()->all();
        $batchesById = $batchIds !== []
            ? InventoryBatch::query()->with('product')->whereIn('id', $batchIds)->get()->keyBy('id')
            : collect();

        $taxIds = collect($rawItems)->pluck('tax_id')->filter()->unique()->values()->all();
        $taxesById = $taxIds !== []
            ? Tax::query()->whereIn('id', $taxIds)->get()->keyBy('id')
            : collect();

        $sealedCountsByBatch = $batchIds !== []
            ? InventoryContainer::query()
                ->whereIn('batch_id', $batchIds)
                ->where('status', ContainerStatus::Sealed->value)
                ->where('current_base_balance', '>', 0)
                ->groupBy('batch_id')
                ->selectRaw('batch_id, COUNT(*) as sealed_count')
                ->pluck('sealed_count', 'batch_id')
            : collect();

        $seenBatchIds = [];
        $calcInput = [];
        $meta = [];

        foreach ($rawItems as $idx => $raw) {
            $batchId = (string) ($raw['inventory_batch_id'] ?? '');
            $productId = (string) ($raw['product_id'] ?? '');

            if (in_array($batchId, $seenBatchIds, true)) {
                throw ValidationException::withMessages([
                    "items.{$idx}.inventory_batch_id" => [__('Duplicate batch in the same return is not allowed.')],
                ]);
            }
            $seenBatchIds[] = $batchId;

            /** @var InventoryBatch|null $batch */
            $batch = $batchesById->get($batchId);
            if (! $batch instanceof InventoryBatch || $batch->product_id !== $productId) {
                throw ValidationException::withMessages([
                    "items.{$idx}.inventory_batch_id" => [__('Selected batch does not belong to the specified product.')],
                ]);
            }

            $qty = (int) $raw['containers_count'];
            $availableSealed = (int) ($sealedCountsByBatch->get($batchId) ?? 0);
            if ($qty > $availableSealed) {
                throw ValidationException::withMessages([
                    "items.{$idx}.containers_count" => [__(
                        "Return quantity (:qty) exceeds available sealed containers (:max) in batch ':batch'.",
                        [
                            'qty' => $qty,
                            'max' => $availableSealed,
                            'batch' => $batch->batch_number,
                        ]
                    )],
                ]);
            }

            /** @var InventoryProduct $product */
            $product = $batch->product;
            $tax = ! empty($raw['tax_id']) ? $taxesById->get((string) $raw['tax_id']) : null;
            $rate = $tax instanceof Tax ? bcadd((string) $tax->rate, '0', 4) : '0.0000';
            $taxType = $tax instanceof Tax
                ? ($tax->type instanceof TaxType ? $tax->type->value : (string) ($tax->type ?: TaxType::Percentage->value))
                : TaxType::Percentage->value;

            $unitPrice = bcadd((string) $raw['unit_price'], '0', 4);

            $calcInput[] = [
                'quantity' => (string) $qty,
                'unit_price' => $unitPrice,
                'tax_rate' => $rate,
                'tax_type' => $taxType,
            ];

            $meta[] = [
                'purchase_invoice_item_id' => null,
                'product_id' => $productId,
                'inventory_batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'expiration_date' => $batch->expiration_date?->format('Y-m-d'),
                'description' => $product->name,
                'containers_count' => $qty,
                'quantity' => bcadd((string) $qty, '0', 4),
                'base_quantity_per_container' => (string) ($product->packaging_factor ?? '1.0000'),
                'unit_price' => $unitPrice,
                'tax_id' => $tax instanceof Tax ? $tax->id : null,
                'tax_name' => $tax instanceof Tax ? $tax->name : null,
                'tax_type' => $taxType,
                'tax_rate' => $rate,
            ];
        }

        $totals = $this->invoiceCalculator->calculate($calcInput, $discountType, $discountValue);

        $itemsPayload = [];
        foreach ($meta as $idx => $m) {
            $calc = $totals['items'][$idx];
            $lineNet = bcsub($calc['line_total'], $calc['tax_amount'], 4);
            $lineDisc = bcsub($calc['line_subtotal'], $lineNet, 4);
            if (bccomp($lineDisc, '0.0000', 4) < 0) {
                $lineDisc = '0.0000';
            }

            $itemsPayload[] = [
                ...$m,
                'discount_amount' => $lineDisc,
                'tax_amount' => $calc['tax_amount'],
                'line_subtotal' => $calc['line_subtotal'],
                'line_total' => $calc['line_total'],
                'affects_inventory' => true,
            ];
        }

        return [
            'return_mode' => ReturnMode::Standalone,
            'purchase_invoice_id' => null,
            'supplier_id' => (string) $data['supplier_id'],
            'discount_id' => $discountId,
            'discount_type' => $discountType?->value,
            'discount_value' => $discountValue,
            'subtotal' => $totals['subtotal'],
            'discount_amount' => $totals['discount_amount'],
            'tax_amount' => $totals['tax_amount'],
            'total_amount' => $totals['total_amount'],
            'items' => $itemsPayload,
        ];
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
}
