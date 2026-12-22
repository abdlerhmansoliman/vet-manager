<?php

declare(strict_types=1);

namespace App\Transformers;

use App\Models\ReproductiveCase;

class ReproductiveCaseTransformer extends Transformer
{
    /**
     * @param  ReproductiveCase  $item
     * @return array<string, mixed>
     */
    public function transform(mixed $item): array
    {
        $data = [
            'id' => $item->id,
            'case_number' => $item->case_number,
            'patient_id' => $item->patient_id,
            'attending_vet_id' => $item->attending_vet_id,
            'title' => $item->title,
            'cycle_type' => is_object($item->cycle_type) ? $item->cycle_type->value : (string) $item->cycle_type,
            'status' => is_object($item->status) ? $item->status->value : (string) $item->status,
            'breeding_method' => is_object($item->breeding_method) ? $item->breeding_method->value : $item->breeding_method,
            'sire_patient_id' => $item->sire_patient_id,
            'sire_name' => $item->sire_name,
            'insemination_date' => $item->insemination_date?->toDateString(),
            'expected_delivery_date' => $item->expected_delivery_date?->toDateString(),
            'latest_pregnancy_status' => is_object($item->latest_pregnancy_status)
                ? $item->latest_pregnancy_status->value
                : $item->latest_pregnancy_status,
            'next_visit_date' => $item->next_visit_date?->toDateString(),
            'notes' => $item->notes,
            'visits_count' => $item->visits_count ?? ($item->relationLoaded('visits') ? $item->visits->count() : 0),
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];

        if ($item->relationLoaded('patient') && $item->patient) {
            $data['patient'] = [
                'id' => $item->patient->id,
                'name_or_tag' => $item->patient->name_or_tag,
                'species' => $item->patient->species,
                'breed' => $item->patient->breed,
                'gender' => is_object($item->patient->gender) ? $item->patient->gender->value : $item->patient->gender,
                'client' => $item->patient->relationLoaded('client') && $item->patient->client ? [
                    'id' => $item->patient->client->id,
                    'name' => $item->patient->client->name,
                    'phone_primary' => $item->patient->client->phone_primary,
                ] : null,
            ];
        }

        if ($item->relationLoaded('sirePatient') && $item->sirePatient) {
            $data['sire_patient'] = [
                'id' => $item->sirePatient->id,
                'name_or_tag' => $item->sirePatient->name_or_tag,
            ];
        }

        if ($item->relationLoaded('attendingVet') && $item->attendingVet) {
            $data['attending_vet'] = [
                'id' => $item->attendingVet->id,
                'name' => $item->attendingVet->name,
                'email' => $item->attendingVet->email,
            ];
        }

        if ($item->relationLoaded('visits')) {
            $data['visits'] = ReproductiveVisitTransformer::items($item->visits);
        }

        return $data;
    }
}
