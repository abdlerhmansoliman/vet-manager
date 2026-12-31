<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\CareTaskStatus;
use App\Enums\SalesInvoiceItemType;
use App\Enums\TaxType;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\DoseAdministration;
use App\Models\InventoryProduct;
use App\Models\ReproductiveCase;
use App\Models\Tax;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GetUnbilledCaseItemsAction
{
    /**
     * Return all unbilled administered doses and completed care tasks for a clinical case.
     *
     * @return list<array<string, mixed>>
     */
    public function forClinicalCase(ClinicalCase $case): array
    {
        $doses = DoseAdministration::query()
            ->with(['product.tax', 'administeredBy'])
            ->where('case_id', $case->id)
            ->whereNotExists(fn ($q) => $this->unbilledSubquery($q, 'dose_administration', 'dose_administrations.id'))
            ->orderBy('created_at')
            ->get();

        $tasks = ClinicalCareTask::query()
            ->with(['service.tax'])
            ->where('case_id', $case->id)
            ->where('status', CareTaskStatus::Completed->value)
            ->whereNotExists(fn ($q) => $this->unbilledSubquery($q, 'care_task', 'clinical_care_tasks.id'))
            ->orderBy('due_date')
            ->orderBy('due_time')
            ->get();

        return [
            ...$this->mapDoses($doses),
            ...$this->mapTasks($tasks),
        ];
    }

    /**
     * Return all unbilled administered doses for a reproductive case.
     *
     * @return list<array<string, mixed>>
     */
    public function forReproductiveCase(ReproductiveCase $reproductiveCase): array
    {
        $doses = DoseAdministration::query()
            ->with(['product.tax', 'administeredBy'])
            ->where('reproductive_case_id', $reproductiveCase->id)
            ->whereNotExists(fn ($q) => $this->unbilledSubquery($q, 'dose_administration', 'dose_administrations.id'))
            ->orderBy('created_at')
            ->get();

        return $this->mapDoses($doses);
    }

    /**
     * Count unbilled items for a clinical case efficiently.
     */
    public function countForClinicalCase(string $caseId): int
    {
        $dosesCount = DoseAdministration::query()
            ->where('case_id', $caseId)
            ->whereNotExists(fn ($q) => $this->unbilledSubquery($q, 'dose_administration', 'dose_administrations.id'))
            ->count();

        $tasksCount = ClinicalCareTask::query()
            ->where('case_id', $caseId)
            ->where('status', CareTaskStatus::Completed->value)
            ->whereNotExists(fn ($q) => $this->unbilledSubquery($q, 'care_task', 'clinical_care_tasks.id'))
            ->count();

        return $dosesCount + $tasksCount;
    }

    /**
     * Group unbilled doses by product_id so repeated administrations of the same medication
     * appear as a single summarized invoice line with total quantity and all billable_ids.
     *
     * @param  Collection<int, DoseAdministration>  $doses
     * @return list<array<string, mixed>>
     */
    private function mapDoses($doses): array
    {
        $items = [];
        $grouped = $doses->groupBy(fn (DoseAdministration $dose): string => $dose->product_id ? (string) $dose->product_id : 'none');

        foreach ($grouped as $group) {
            /** @var DoseAdministration $first */
            $first = $group->first();
            /** @var InventoryProduct|null $product */
            $product = $first->product;
            $tax = $product?->tax;
            $unitPrice = '0.0000';

            if ($product instanceof InventoryProduct && $product->selling_price !== null && bccomp((string) $product->selling_price, '0.0000', 4) > 0) {
                $factor = (string) ($product->packaging_factor ?? '1.0000');
                $unitPrice = bccomp($factor, '0.0000', 4) > 0
                    ? bcdiv((string) $product->selling_price, $factor, 4)
                    : bcadd((string) $product->selling_price, '0', 4);
            }

            $baseUnit = $product?->base_unit?->value ?? (string) ($product?->base_unit ?? 'unit');
            $totalQty = '0.0000';
            $billableIds = [];

            foreach ($group as $dose) {
                $totalQty = bcadd($totalQty, (string) $dose->dose_amount_base_units, 4);
                $billableIds[] = (string) $dose->id;
            }

            $count = count($billableIds);
            $baseName = $product ? $product->name : __('Administered Dose');
            $description = $count > 1
                ? __(':name (:count doses)', ['name' => $baseName, 'count' => $count])
                : $baseName;

            $items[] = [
                'item_type' => SalesInvoiceItemType::AdministeredDose->value,
                'billable_type' => 'dose_administration',
                'billable_id' => $billableIds[0],
                'billable_ids' => $billableIds,
                'grouped_count' => $count,
                'product_id' => $product ? (string) $product->id : null,
                'clinic_service_id' => null,
                'description' => $description,
                'quantity' => $totalQty,
                'unit_label' => $baseUnit,
                'unit_price' => $unitPrice,
                'tax_id' => $tax instanceof Tax ? (string) $tax->id : null,
                'tax_name' => $tax instanceof Tax ? $tax->name : null,
                'tax_type' => $tax instanceof Tax ? ($tax->type instanceof TaxType ? $tax->type->value : (string) $tax->type) : TaxType::Percentage->value,
                'tax_rate' => $tax instanceof Tax ? bcadd((string) $tax->rate, '0', 4) : '0.0000',
                'deducts_inventory' => false,
                'administered_at' => $first->created_at?->toIso8601String(),
            ];
        }

        return $items;
    }

    /**
     * Group identical completed care tasks (same service, title, and unit_price) into one line item.
     *
     * @param  Collection<int, ClinicalCareTask>  $tasks
     * @return list<array<string, mixed>>
     */
    private function mapTasks($tasks): array
    {
        $items = [];
        $grouped = $tasks->groupBy(function (ClinicalCareTask $task): string {
            $service = $task->service;
            $price = bcadd((string) ($task->unit_price ?? $service?->default_price ?? '0'), '0', 4);

            return ($task->clinic_service_id ? (string) $task->clinic_service_id : 'custom').'|'.$task->title.'|'.$price;
        });

        foreach ($grouped as $group) {
            /** @var ClinicalCareTask $first */
            $first = $group->first();
            $service = $first->service;
            $tax = $service?->tax;
            $billableIds = $group->map(fn (ClinicalCareTask $t): string => (string) $t->id)->values()->all();
            $count = count($billableIds);

            $items[] = [
                'item_type' => SalesInvoiceItemType::Service->value,
                'billable_type' => 'care_task',
                'billable_id' => $billableIds[0],
                'billable_ids' => $billableIds,
                'grouped_count' => $count,
                'product_id' => null,
                'clinic_service_id' => $first->clinic_service_id ? (string) $first->clinic_service_id : null,
                'description' => $first->title,
                'quantity' => bcadd((string) $count, '0', 4),
                'unit_label' => 'service',
                'unit_price' => bcadd((string) ($first->unit_price ?? $service?->default_price ?? '0'), '0', 4),
                'tax_id' => $tax instanceof Tax ? (string) $tax->id : null,
                'tax_name' => $tax instanceof Tax ? $tax->name : null,
                'tax_type' => $tax instanceof Tax ? ($tax->type instanceof TaxType ? $tax->type->value : (string) $tax->type) : TaxType::Percentage->value,
                'tax_rate' => $tax instanceof Tax ? bcadd((string) $tax->rate, '0', 4) : '0.0000',
                'deducts_inventory' => false,
                'completed_at' => $first->completed_at?->toIso8601String(),
            ];
        }

        return $items;
    }

    /**
     * @param  \Illuminate\Database\Query\Builder|Builder  $query
     */
    private function unbilledSubquery($query, string $billableType, string $column): void
    {
        $query->select(DB::raw(1))
            ->from('sales_invoice_items')
            ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
            ->leftJoin('sales_invoice_item_billables', 'sales_invoice_item_billables.sales_invoice_item_id', '=', 'sales_invoice_items.id')
            ->whereNull('sales_invoices.deleted_at')
            ->where(function ($sub) use ($billableType, $column): void {
                $sub->where(function ($legacy) use ($billableType, $column): void {
                    $legacy->where('sales_invoice_items.billable_type', $billableType)
                        ->whereColumn('sales_invoice_items.billable_id', $column);
                })->orWhere(function ($pivot) use ($billableType, $column): void {
                    $pivot->where('sales_invoice_item_billables.billable_type', $billableType)
                        ->whereColumn('sales_invoice_item_billables.billable_id', $column);
                });
            });
    }
}
