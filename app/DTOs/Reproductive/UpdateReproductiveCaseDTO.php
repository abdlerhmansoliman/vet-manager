<?php

declare(strict_types=1);

namespace App\DTOs\Reproductive;

use App\Enums\BreedingMethod;
use App\Enums\ReproductiveCaseStatus;
use App\Enums\ReproductiveCycleType;

readonly class UpdateReproductiveCaseDTO
{
    public function __construct(
        public bool $hasAttendingVetId = false,
        public ?string $attendingVetId = null,
        public bool $hasTitle = false,
        public ?string $title = null,
        public ?ReproductiveCycleType $cycleType = null,
        public ?ReproductiveCaseStatus $status = null,
        public bool $hasBreedingMethod = false,
        public ?BreedingMethod $breedingMethod = null,
        public bool $hasSirePatientId = false,
        public ?string $sirePatientId = null,
        public bool $hasSireName = false,
        public ?string $sireName = null,
        public bool $hasInseminationDate = false,
        public ?string $inseminationDate = null,
        public bool $hasExpectedDeliveryDate = false,
        public ?string $expectedDeliveryDate = null,
        public bool $hasNotes = false,
        public ?string $notes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            hasAttendingVetId: array_key_exists('attending_vet_id', $data),
            attendingVetId: isset($data['attending_vet_id']) && $data['attending_vet_id'] !== '' ? (string) $data['attending_vet_id'] : null,
            hasTitle: array_key_exists('title', $data),
            title: isset($data['title']) && $data['title'] !== '' ? (string) $data['title'] : null,
            cycleType: isset($data['cycle_type']) && $data['cycle_type'] !== '' ? ReproductiveCycleType::from((string) $data['cycle_type']) : null,
            status: isset($data['status']) && $data['status'] !== '' ? ReproductiveCaseStatus::from((string) $data['status']) : null,
            hasBreedingMethod: array_key_exists('breeding_method', $data),
            breedingMethod: isset($data['breeding_method']) && $data['breeding_method'] !== '' ? BreedingMethod::from((string) $data['breeding_method']) : null,
            hasSirePatientId: array_key_exists('sire_patient_id', $data),
            sirePatientId: isset($data['sire_patient_id']) && $data['sire_patient_id'] !== '' ? (string) $data['sire_patient_id'] : null,
            hasSireName: array_key_exists('sire_name', $data),
            sireName: isset($data['sire_name']) && $data['sire_name'] !== '' ? (string) $data['sire_name'] : null,
            hasInseminationDate: array_key_exists('insemination_date', $data),
            inseminationDate: isset($data['insemination_date']) && $data['insemination_date'] !== '' ? (string) $data['insemination_date'] : null,
            hasExpectedDeliveryDate: array_key_exists('expected_delivery_date', $data),
            expectedDeliveryDate: isset($data['expected_delivery_date']) && $data['expected_delivery_date'] !== '' ? (string) $data['expected_delivery_date'] : null,
            hasNotes: array_key_exists('notes', $data),
            notes: isset($data['notes']) && $data['notes'] !== '' ? (string) $data['notes'] : null,
        );
    }
}
