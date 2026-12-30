<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\ScheduledDose;

class ScheduledDoseTransformer extends Transformer
{
    /**
     * @param  ScheduledDose  $item
     * @return array<string, mixed>
     */
    public function transform(mixed $item): array
    {
        return [
            'id' => $item->id,
            'medication_order_id' => $item->medication_order_id,
            'case_id' => $item->case_id,
            'patient_id' => $item->patient_id,
            'product_id' => $item->product_id,
            'sequence_number' => (int) $item->sequence_number,
            'scheduled_at' => $item->scheduled_at?->toIso8601String(),
            'status' => $item->status->value,
            'is_overdue' => $item->isOverdue(),
            'dose_administration_id' => $item->dose_administration_id,
            'visit_id' => $item->relationLoaded('doseAdministration') ? $item->doseAdministration?->visit_id : null,
            'visit_title' => $item->relationLoaded('doseAdministration') && $item->doseAdministration?->relationLoaded('visit')
                ? $item->doseAdministration->visit?->title
                : null,
            'administered_at' => $item->administered_at?->toIso8601String(),
            'administered_by_user_id' => $item->administered_by_user_id,
            'administered_by_name' => $item->relationLoaded('administeredBy') ? $item->administeredBy?->name : null,
            'skipped_at' => $item->skipped_at?->toIso8601String(),
            'skipped_by_user_id' => $item->skipped_by_user_id,
            'skipped_by_name' => $item->relationLoaded('skippedBy') ? $item->skippedBy?->name : null,
            'skip_reason' => $item->skip_reason,
            'reminder_sent_at' => $item->reminder_sent_at?->toIso8601String(),
        ];
    }
}
