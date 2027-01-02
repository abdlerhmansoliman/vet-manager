<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Enums\ScheduledDoseStatus;
use App\Models\MedicationOrder;

class MedicationOrderTransformer extends Transformer
{
    /**
     * @param  MedicationOrder  $item
     * @return array<string, mixed>
     */
    public function transform(mixed $item): array
    {
        $doses = $item->relationLoaded('scheduledDoses') ? $item->scheduledDoses : collect();

        $endsAt = $doses->isNotEmpty()
            ? $doses->max('scheduled_at')?->toIso8601String()
            : $item->started_at?->copy()->addDays(max(0, (int) $item->duration_days - 1))?->toIso8601String();

        $nextDueAt = $doses
            ->where('status', ScheduledDoseStatus::Pending)
            ->sortBy('scheduled_at')
            ->first()?->scheduled_at?->toIso8601String();

        $caseStatus = $item->relationLoaded('clinicalCase')
            ? ($item->clinicalCase?->status instanceof \BackedEnum
                ? $item->clinicalCase->status->value
                : $item->clinicalCase?->status)
            : null;

        return [
            'id' => $item->id,
            'case_id' => $item->case_id,
            'case_number' => $item->relationLoaded('clinicalCase') ? $item->clinicalCase?->case_number : null,
            'case_status' => $caseStatus,
            'patient_id' => $item->patient_id,
            'patient_name' => $item->relationLoaded('patient') ? $item->patient?->name_or_tag : null,
            'patient_species' => $item->relationLoaded('patient') ? $item->patient?->species : null,
            'product_id' => $item->product_id,
            'product_name' => $item->relationLoaded('product') ? $item->product?->name : null,
            'base_unit' => $item->relationLoaded('product') ? $item->product?->base_unit?->value : null,
            'prescribed_by_user_id' => $item->prescribed_by_user_id,
            'prescribed_by_name' => $item->relationLoaded('prescribedBy') ? $item->prescribedBy?->name : null,
            'dose_amount_base_units' => (string) $item->dose_amount_base_units,
            'route' => $item->route,
            'frequency' => $item->frequency->value,
            'interval_hours' => (int) $item->interval_hours,
            'duration_days' => (int) $item->duration_days,
            'total_doses' => (int) $item->total_doses,
            'started_at' => $item->started_at?->toIso8601String(),
            'ends_at' => $endsAt,
            'next_due_at' => $nextDueAt,
            'status' => $item->status->value,
            'discontinued_at' => $item->discontinued_at?->toIso8601String(),
            'discontinued_by_user_id' => $item->discontinued_by_user_id,
            'discontinued_by_name' => $item->relationLoaded('discontinuedBy') ? $item->discontinuedBy?->name : null,
            'discontinuation_reason' => $item->discontinuation_reason,
            'instructions' => $item->instructions,
            'pending_count' => $doses->where('status', ScheduledDoseStatus::Pending)->count(),
            'administered_count' => $doses->where('status', ScheduledDoseStatus::Administered)->count(),
            'skipped_count' => $doses->where('status', ScheduledDoseStatus::Skipped)->count(),
            'overdue_count' => $doses->filter(fn ($dose): bool => $dose->isOverdue())->count(),
            'scheduled_doses' => $item->relationLoaded('scheduledDoses')
                ? ScheduledDoseTransformer::items($doses)
                : [],
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];
    }
}
