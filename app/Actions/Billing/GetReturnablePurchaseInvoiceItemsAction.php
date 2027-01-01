<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\ContainerStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\ReturnStatus;
use App\Enums\TaxType;
use App\Models\InventoryContainer;
use App\Models\InvoiceReturnItem;
use App\Models\PurchaseInvoice;
use Illuminate\Validation\ValidationException;

class GetReturnablePurchaseInvoiceItemsAction
{
    /**
     * @return array{
     *   purchase_invoice_id: string,
     *   invoice_number: string,
     *   supplier_id: string,
     *   supplier_name: ?string,
     *   invoice_date: ?string,
     *   total_amount: string,
     *   returned_amount: string,
     *   paid_amount: string,
     *   remaining_amount: string,
     *   items: list<array<string, mixed>>
     * }
     */
    public function execute(PurchaseInvoice $invoice): array
    {
        if ($invoice->status !== PurchaseInvoiceStatus::Posted) {
            throw ValidationException::withMessages([
                'purchase_invoice_id' => [__('Returns can only be created for posted purchase invoices.')],
            ]);
        }

        $invoice->load(['supplier', 'items.product', 'items.tax', 'items.inventoryBatch']);

        $itemIds = $invoice->items->pluck('id')->all();

        $postedStats = $itemIds !== []
            ? InvoiceReturnItem::query()
                ->join('invoice_returns', 'invoice_return_items.invoice_return_id', '=', 'invoice_returns.id')
                ->whereNull('invoice_returns.deleted_at')
                ->where('invoice_returns.status', ReturnStatus::Posted->value)
                ->whereIn('invoice_return_items.purchase_invoice_item_id', $itemIds)
                ->groupBy('invoice_return_items.purchase_invoice_item_id')
                ->selectRaw('invoice_return_items.purchase_invoice_item_id as item_id')
                ->selectRaw('COALESCE(SUM(invoice_return_items.containers_count), 0) as returned_containers')
                ->selectRaw('COALESCE(SUM(invoice_return_items.discount_amount), 0) as returned_discount')
                ->selectRaw('COALESCE(SUM(invoice_return_items.tax_amount), 0) as returned_tax')
                ->selectRaw('COALESCE(SUM(invoice_return_items.line_total), 0) as returned_total')
                ->get()
                ->keyBy('item_id')
            : collect();

        $batchIds = $invoice->items->pluck('inventory_batch_id')->filter()->unique()->values()->all();
        $sealedCountsByBatch = $batchIds !== []
            ? InventoryContainer::query()
                ->whereIn('batch_id', $batchIds)
                ->where('status', ContainerStatus::Sealed->value)
                ->where('current_base_balance', '>', 0)
                ->groupBy('batch_id')
                ->selectRaw('batch_id, COUNT(*) as sealed_count')
                ->pluck('sealed_count', 'batch_id')
            : collect();

        $itemsPayload = [];
        foreach ($invoice->items as $item) {
            $stat = $postedStats->get($item->id);
            $purchased = (int) $item->containers_count;
            $prevReturned = $stat ? (int) $stat->returned_containers : 0;
            $remainingInvoice = max(0, $purchased - $prevReturned);
            $sealedInBatch = $item->inventory_batch_id
                ? (int) ($sealedCountsByBatch->get($item->inventory_batch_id) ?? 0)
                : 0;

            $maxReturnable = min($remainingInvoice, $sealedInBatch);

            $origSub = bcadd((string) $item->line_subtotal, '0', 4);
            $origTax = bcadd((string) $item->tax_amount, '0', 4);
            $origTotal = bcadd((string) $item->line_total, '0', 4);
            $origNet = bcsub($origTotal, $origTax, 4);
            $origDiscount = bcsub($origSub, $origNet, 4);
            if (bccomp($origDiscount, '0.0000', 4) < 0) {
                $origDiscount = '0.0000';
            }

            $itemsPayload[] = [
                'purchase_invoice_item_id' => (string) $item->id,
                'product_id' => (string) $item->product_id,
                'product_name' => $item->product?->name,
                'product_sku' => $item->product?->sku,
                'base_unit' => $item->product?->base_unit instanceof \BackedEnum
                    ? $item->product->base_unit->value
                    : $item->product?->base_unit,
                'inventory_batch_id' => $item->inventory_batch_id ? (string) $item->inventory_batch_id : null,
                'batch_number' => $item->batch_number,
                'expiration_date' => $item->expiration_date?->format('Y-m-d'),
                'is_expired' => $item->expiration_date !== null && $item->expiration_date->lt(today()),
                'purchased_containers' => $purchased,
                'previously_returned_containers' => $prevReturned,
                'remaining_invoice_containers' => $remainingInvoice,
                'available_sealed_containers' => $sealedInBatch,
                'max_returnable_containers' => $maxReturnable,
                'base_quantity_per_container' => (string) $item->base_quantity_per_container,
                'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
                'raw_unit_price' => bcadd((string) $item->unit_price, '0', 4),
                'tax_id' => $item->tax_id ? (string) $item->tax_id : null,
                'tax_name' => $item->tax_name,
                'tax_type' => $item->tax_type instanceof \BackedEnum
                    ? $item->tax_type->value
                    : (string) ($item->tax_type ?: TaxType::Percentage->value),
                'tax_rate' => bcadd((string) $item->tax_rate, '0', 4),
                'orig_line_subtotal' => $origSub,
                'orig_line_discount' => $origDiscount,
                'orig_line_tax' => $origTax,
                'orig_line_total' => $origTotal,
                'previously_returned_discount' => $stat ? bcadd((string) $stat->returned_discount, '0', 4) : '0.0000',
                'previously_returned_tax' => $stat ? bcadd((string) $stat->returned_tax, '0', 4) : '0.0000',
                'previously_returned_total' => $stat ? bcadd((string) $stat->returned_total, '0', 4) : '0.0000',
            ];
        }

        return [
            'purchase_invoice_id' => (string) $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'supplier_id' => (string) $invoice->supplier_id,
            'supplier_name' => $invoice->supplier?->name,
            'invoice_date' => $invoice->invoice_date?->format('Y-m-d'),
            'total_amount' => number_format((float) $invoice->total_amount, 2, '.', ''),
            'returned_amount' => number_format((float) ($invoice->returned_amount ?? 0), 2, '.', ''),
            'paid_amount' => number_format((float) $invoice->paid_amount, 2, '.', ''),
            'remaining_amount' => number_format((float) $invoice->remainingAmount(), 2, '.', ''),
            'items' => $itemsPayload,
        ];
    }
}
