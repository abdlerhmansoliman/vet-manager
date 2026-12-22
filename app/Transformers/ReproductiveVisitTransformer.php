<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\ReproductiveVisit;

class ReproductiveVisitTransformer extends Transformer
{
    /**
     * @param  ReproductiveVisit  $item
     * @return array<string, mixed>
     */
    public function transform(mixed $item): array
    {
        $data = [
            'id' => $item->id,
            'reproductive_case_id' => $item->reproductive_case_id,
            'visit_number' => (int) $item->visit_number,
            'visit_date' => $item->visit_date?->toIso8601String(),
            'vet_id' => $item->vet_id,
            'pregnancy_check' => $item->pregnancy_check?->value,
            'right_ovary' => $item->right_ovary,
            'left_ovary' => $item->left_ovary,
            'uterine_edema' => $item->uterine_edema?->value,
            'cervix' => $item->cervix ?? [],
            'uterine_tone' => $item->uterine_tone?->value,
            'uterus' => $item->uterus,
            'insemination_time_advice' => $item->insemination_time_advice ?? [],
            'medications_notes' => $item->medications_notes,
            'notes' => $item->notes,
            'next_visit_date' => $item->next_visit_date?->toDateString(),
            'is_signed' => (bool) $item->is_signed,
            'signed_at' => $item->signed_at?->toIso8601String(),
            'signed_by' => $item->signed_by,
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];

        if ($item->relationLoaded('veterinarian') && $item->veterinarian) {
            $data['veterinarian'] = [
                'id' => $item->veterinarian->id,
                'name' => $item->veterinarian->name,
                'email' => $item->veterinarian->email,
            ];
        }

        if ($item->relationLoaded('signedByUser') && $item->signedByUser) {
            $data['signed_by_user'] = [
                'id' => $item->signedByUser->id,
                'name' => $item->signedByUser->name,
            ];
        }

        if ($item->relationLoaded('doseAdministrations')) {
            $data['dose_administrations'] = DoseAdministrationTransformer::items($item->doseAdministrations);
        }

        if ($item->relationLoaded('images')) {
            $data['images'] = ImageTransformer::items($item->images);
        }

        return $data;
    }
}
