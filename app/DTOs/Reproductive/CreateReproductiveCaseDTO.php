<?php

declare(strict_types=1);

namespace App\DTOs\Reproductive;

use App\Enums\BreedingMethod;
use App\Enums\ReproductiveCaseStatus;
use App\Enums\ReproductiveCycleType;

readonly class CreateReproductiveCaseDTO
{
    public function __construct(
        public string $patientId,
        public ?string $attendingVetId = null,
        public ?string $title = null,
        public ReproductiveCycleType $cycleType = ReproductiveCycleType::BreedingTracking,
        public ReproductiveCaseStatus $status = ReproductiveCaseStatus::Monitoring,
        public ?BreedingMethod $breedingMethod = null,
        public ?string $sirePatientId = null,
        public ?string $sireName = null,
        public ?string $inseminationDate = null,
        public ?string $expectedDeliveryDate = null,
        public ?string $notes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?string $defaultVetId = null): self
    {
        return new self(
            patientId: (string) $data['patient_id'],
            attendingVetId: isset($data['attending_vet_id']) && $data['attending_vet_id'] !== ''
                ? (string) $data['attending_vet_id']
                : $defaultVetId,
            title: isset($data['title']) && $data['title'] !== '' ? (string) $data['title'] : null,
            cycleType: isset($data['cycle_type']) && $data['cycle_type'] !== ''
                ? ReproductiveCycleType::from((string) $data['cycle_type'])
                : ReproductiveCycleType::BreedingTracking,
            status: isset($data['status']) && $data['status'] !== ''
                ? ReproductiveCaseStatus::from((string) $data['status'])
                : ReproductiveCaseStatus::Monitoring,
            breedingMethod: isset($data['breeding_method']) && $data['breeding_method'] !== ''
                ? BreedingMethod::from((string) $data['breeding_method'])
                : null,
            sirePatientId: isset($data['sire_patient_id']) && $data['sire_patient_id'] !== ''
                ? (string) $data['sire_patient_id']
                : null,
            sireName: isset($data['sire_name']) && $data['sire_name'] !== '' ? (string) $data['sire_name'] : null,
            inseminationDate: isset($data['insemination_date']) && $data['insemination_date'] !== ''
                ? (string) $data['insemination_date']
                : null,
            expectedDeliveryDate: isset($data['expected_delivery_date']) && $data['expected_delivery_date'] !== ''
                ? (string) $data['expected_delivery_date']
                : null,
            notes: isset($data['notes']) && $data['notes'] !== '' ? (string) $data['notes'] : null,
        );
    }
}
