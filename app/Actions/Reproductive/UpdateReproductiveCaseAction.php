<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\DTOs\Reproductive\UpdateReproductiveCaseDTO;
use App\Models\ReproductiveCase;
use App\Services\Reproductive\GestationCalculator;
use Carbon\Carbon;

class UpdateReproductiveCaseAction
{
    public function __construct(
        private readonly GestationCalculator $gestationCalculator
    ) {}

    public function execute(ReproductiveCase $reproductiveCase, UpdateReproductiveCaseDTO $dto): ReproductiveCase
    {
        $attributes = [];

        if ($dto->hasAttendingVetId) {
            $attributes['attending_vet_id'] = $dto->attendingVetId;
        }
        if ($dto->hasTitle) {
            $attributes['title'] = $dto->title;
        }
        if ($dto->cycleType !== null) {
            $attributes['cycle_type'] = $dto->cycleType->value;
        }
        if ($dto->status !== null) {
            $attributes['status'] = $dto->status->value;
        }
        if ($dto->hasBreedingMethod) {
            $attributes['breeding_method'] = $dto->breedingMethod?->value;
        }
        if ($dto->hasSirePatientId) {
            $attributes['sire_patient_id'] = $dto->sirePatientId;
        }
        if ($dto->hasSireName) {
            $attributes['sire_name'] = $dto->sireName;
        }
        if ($dto->hasInseminationDate) {
            $attributes['insemination_date'] = $dto->inseminationDate;
        }
        if ($dto->hasExpectedDeliveryDate) {
            $attributes['expected_delivery_date'] = $dto->expectedDeliveryDate;
        } elseif ($dto->hasInseminationDate && $dto->inseminationDate !== null && $reproductiveCase->expected_delivery_date === null) {
            $patient = $reproductiveCase->patient()->first(['id', 'species']);
            $edd = $this->gestationCalculator->expectedDeliveryDate(
                Carbon::parse($dto->inseminationDate),
                $patient?->species
            );
            if ($edd !== null) {
                $attributes['expected_delivery_date'] = $edd->toDateString();
            }
        }
        if ($dto->hasNotes) {
            $attributes['notes'] = $dto->notes;
        }

        if ($attributes !== []) {
            $reproductiveCase->update($attributes);
        }

        return $reproductiveCase->refresh();
    }
}
