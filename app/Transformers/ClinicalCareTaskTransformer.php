<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\ClinicalCareTask;
use Illuminate\Support\Collection;

class ClinicalCareTaskTransformer
{
    /**
     * @return array<string, mixed>
     */
    public static function item(ClinicalCareTask $task, ?string $todayDate = null): array
    {
        $status = is_object($task->status) ? $task->status->value : (string) $task->status;

        return [
            'id' => (string) $task->id,
            'case_id' => (string) $task->case_id,
            'case_number' => $task->relationLoaded('clinicalCase') ? $task->clinicalCase?->case_number : null,
            'patient_id' => (string) $task->patient_id,
            'patient_name' => $task->relationLoaded('clinicalCase') && $task->clinicalCase?->relationLoaded('patient')
                ? $task->clinicalCase->patient?->name_or_tag
                : null,
            'clinic_service_id' => $task->clinic_service_id ? (string) $task->clinic_service_id : null,
            'service_name' => $task->relationLoaded('service') ? $task->service?->name : null,
            'assigned_to_user_id' => $task->assigned_to_user_id ? (string) $task->assigned_to_user_id : null,
            'assigned_to_name' => $task->relationLoaded('assignedTo') ? $task->assignedTo?->name : null,
            'created_by_user_id' => $task->created_by_user_id ? (string) $task->created_by_user_id : null,
            'recurrence_group_id' => $task->recurrence_group_id ? (string) $task->recurrence_group_id : null,
            'recurrence' => is_object($task->recurrence) ? $task->recurrence->value : (string) $task->recurrence,
            'sequence_number' => (int) $task->sequence_number,
            'total_occurrences' => (int) $task->total_occurrences,
            'title' => $task->title,
            'category' => is_object($task->category) ? $task->category->value : (string) $task->category,
            'due_date' => $task->due_date?->toDateString(),
            'due_time' => $task->due_time,
            'unit_price' => number_format((float) $task->unit_price, 2, '.', ''),
            'status' => $status,
            'is_overdue' => $task->isOverdue($todayDate),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'completed_by_user_id' => $task->completed_by_user_id ? (string) $task->completed_by_user_id : null,
            'completed_by_name' => $task->relationLoaded('completedBy') ? $task->completedBy?->name : null,
            'completion_notes' => $task->completion_notes,
            'linked_visit_id' => $task->linked_visit_id ? (string) $task->linked_visit_id : null,
            'skipped_at' => $task->skipped_at?->toIso8601String(),
            'skipped_by_user_id' => $task->skipped_by_user_id ? (string) $task->skipped_by_user_id : null,
            'skipped_by_name' => $task->relationLoaded('skippedBy') ? $task->skippedBy?->name : null,
            'skip_reason' => $task->skip_reason,
            'notes' => $task->notes,
            'created_at' => $task->created_at?->toIso8601String(),
            'updated_at' => $task->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, ClinicalCareTask>  $items
     * @return list<array<string, mixed>>
     */
    public static function items(Collection $items, ?string $todayDate = null): array
    {
        return $items->map(fn (ClinicalCareTask $t): array => self::item($t, $todayDate))->values()->all();
    }
}
