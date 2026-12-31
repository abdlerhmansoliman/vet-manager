<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\CareTaskStatus;
use App\Models\ClinicalCase;
use Illuminate\Support\Facades\DB;

class GetUnbilledCasesAction
{
    /**
     * Return clinical cases that have at least one unbilled administered dose or completed care task.
     *
     * @return list<array<string, mixed>>
     */
    public function execute(): array
    {
        $unbilledDosesSub = DB::connection('tenant')
            ->table('dose_administrations')
            ->selectRaw('case_id, COUNT(*) as cnt')
            ->whereNotNull('case_id')
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->leftJoin('sales_invoice_item_billables', 'sales_invoice_item_billables.sales_invoice_item_id', '=', 'sales_invoice_items.id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->where(function ($sub): void {
                        $sub->where(function ($legacy): void {
                            $legacy->where('sales_invoice_items.billable_type', 'dose_administration')
                                ->whereColumn('sales_invoice_items.billable_id', 'dose_administrations.id');
                        })->orWhere(function ($pivot): void {
                            $pivot->where('sales_invoice_item_billables.billable_type', 'dose_administration')
                                ->whereColumn('sales_invoice_item_billables.billable_id', 'dose_administrations.id');
                        });
                    });
            })
            ->groupBy('case_id');

        $unbilledTasksSub = DB::connection('tenant')
            ->table('clinical_care_tasks')
            ->selectRaw('case_id, COUNT(*) as cnt')
            ->whereNotNull('case_id')
            ->whereNull('deleted_at')
            ->where('status', CareTaskStatus::Completed->value)
            ->whereNotExists(function ($q): void {
                $q->select(DB::raw(1))
                    ->from('sales_invoice_items')
                    ->join('sales_invoices', 'sales_invoices.id', '=', 'sales_invoice_items.sales_invoice_id')
                    ->leftJoin('sales_invoice_item_billables', 'sales_invoice_item_billables.sales_invoice_item_id', '=', 'sales_invoice_items.id')
                    ->whereNull('sales_invoices.deleted_at')
                    ->where(function ($sub): void {
                        $sub->where(function ($legacy): void {
                            $legacy->where('sales_invoice_items.billable_type', 'care_task')
                                ->whereColumn('sales_invoice_items.billable_id', 'clinical_care_tasks.id');
                        })->orWhere(function ($pivot): void {
                            $pivot->where('sales_invoice_item_billables.billable_type', 'care_task')
                                ->whereColumn('sales_invoice_item_billables.billable_id', 'clinical_care_tasks.id');
                        });
                    });
            })
            ->groupBy('case_id');

        $cases = ClinicalCase::query()
            ->with(['patient.client', 'primaryVeterinarian'])
            ->leftJoinSub($unbilledDosesSub, 'ud', 'ud.case_id', '=', 'cases.id')
            ->leftJoinSub($unbilledTasksSub, 'ut', 'ut.case_id', '=', 'cases.id')
            ->select('cases.*')
            ->selectRaw('COALESCE(ud.cnt, 0) as unbilled_doses_count')
            ->selectRaw('COALESCE(ut.cnt, 0) as unbilled_tasks_count')
            ->whereRaw('(COALESCE(ud.cnt, 0) + COALESCE(ut.cnt, 0)) > 0')
            ->orderByDesc('cases.updated_at')
            ->get();

        return $cases->map(function (ClinicalCase $case): array {
            $dosesCount = (int) ($case->getAttribute('unbilled_doses_count') ?? 0);
            $tasksCount = (int) ($case->getAttribute('unbilled_tasks_count') ?? 0);

            return [
                'id' => (string) $case->id,
                'case_number' => $case->case_number,
                'chief_complaint' => $case->chief_complaint,
                'status' => is_object($case->status) ? $case->status->value : (string) $case->status,
                'patient_id' => (string) $case->patient_id,
                'patient_name' => $case->patient?->name_or_tag,
                'client_id' => $case->patient?->client ? (string) $case->patient->client->id : null,
                'client_name' => $case->patient?->client?->name,
                'client_phone' => $case->patient?->client?->phone_primary,
                'veterinarian_name' => $case->primaryVeterinarian?->name,
                'unbilled_doses_count' => $dosesCount,
                'unbilled_tasks_count' => $tasksCount,
                'unbilled_items_count' => $dosesCount + $tasksCount,
                'updated_at' => $case->updated_at?->toIso8601String(),
            ];
        })->values()->all();
    }
}
