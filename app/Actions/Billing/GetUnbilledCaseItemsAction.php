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
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->where('sales_invoice_items.billable_type', 'dose_administration')
                    ->whereColumn('sales_invoice_items.billable_id', 'dose_administrations.id');
            })
            ->orderBy('created_at')
            ->get();

        $tasks = ClinicalCareTask::query()
            ->with(['service.tax'])
            ->where('case_id', $case->id)
            ->where('status', CareTaskStatus::Completed->value)
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->where('sales_invoice_items.billable_type', 'care_task')
                    ->whereColumn('sales_invoice_items.billable_id', 'clinical_care_tasks.id');
            })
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
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->where('sales_invoice_items.billable_type', 'dose_administration')
                    ->whereColumn('sales_invoice_items.billable_id', 'dose_administrations.id');
            })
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
     * @param  Collection<int, DoseAdministration>  $doses
     * @return list<array<string, mixed>>
     */
    private function mapDoses($doses): array
    {
        $items = [];

        foreach ($doses as $dose) {
            /** @var InventoryProduct|null $product */
            $product = $dose->product;
            $tax = $product?->tax;
            $unitPrice = '0.0000';

            if ($product instanceof InventoryProduct && $product->selling_price !== null && bccomp((string) $product->selling_price, '0.0000', 4) > 0) {
                $factor = (string) ($product->packaging_factor ?? '1.0000');
                $unitPrice = bccomp($factor, '0.0000', 4) > 0
                    ? bcdiv((string) $product->selling_price, $factor, 4)
                    : bcadd((string) $product->selling_price, '0', 4);
            }

            $baseUnit = $product?->base_unit?->value ?? (string) ($product?->base_unit ?? 'unit');

            $items[] = [
                'item_type' => SalesInvoiceItemType::AdministeredDose->value,
                'billable_type' => 'dose_administration',
                'billable_id' => (string) $dose->id,
                'product_id' => $product ? (string) $product->id : null,
                'clinic_service_id' => null,
                'description' => $product ? $product->name : __('Administered Dose'),
                'quantity' => bcadd((string) $dose->dose_amount_base_units, '0', 4),
                'unit_label' => $baseUnit,
                'unit_price' => $unitPrice,
                'tax_id' => $tax instanceof Tax ? (string) $tax->id : null,
                'tax_name' => $tax instanceof Tax ? $tax->name : null,
                'tax_type' => $tax instanceof Tax ? ($tax->type instanceof TaxType ? $tax->type->value : (string) $tax->type) : TaxType::Percentage->value,
                'tax_rate' => $tax instanceof Tax ? bcadd((string) $tax->rate, '0', 4) : '0.0000',
                'deducts_inventory' => false,
                'administered_at' => $dose->created_at?->toIso8601String(),
            ];
        }

        return $items;
    }

    /**
     * @param  Collection<int, ClinicalCareTask>  $tasks
     * @return list<array<string, mixed>>
     */
    private function mapTasks($tasks): array
    {
        $items = [];

        foreach ($tasks as $task) {
            $service = $task->service;
            $tax = $service?->tax;

            $items[] = [
                'item_type' => SalesInvoiceItemType::Service->value,
                'billable_type' => 'care_task',
                'billable_id' => (string) $task->id,
                'product_id' => null,
                'clinic_service_id' => $task->clinic_service_id ? (string) $task->clinic_service_id : null,
                'description' => $task->title,
                'quantity' => '1.0000',
                'unit_label' => 'service',
                'unit_price' => bcadd((string) ($task->unit_price ?? $service?->default_price ?? '0'), '0', 4),
                'tax_id' => $tax instanceof Tax ? (string) $tax->id : null,
                'tax_name' => $tax instanceof Tax ? $tax->name : null,
                'tax_type' => $tax instanceof Tax ? ($tax->type instanceof TaxType ? $tax->type->value : (string) $tax->type) : TaxType::Percentage->value,
                'tax_rate' => $tax instanceof Tax ? bcadd((string) $tax->rate, '0', 4) : '0.0000',
                'deducts_inventory' => false,
                'completed_at' => $task->completed_at?->toIso8601String(),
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
            ->whereNull('sales_invoices.deleted_at')
            ->where('sales_invoice_items.billable_type', $billableType)
            ->whereColumn('sales_invoice_items.billable_id', $column);
    }
}
