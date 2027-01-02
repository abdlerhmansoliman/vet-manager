<?php

declare(strict_types=1);

namespace App\DTOs\Cases;

use App\Enums\CasePriority;
use App\Enums\CaseType;

final readonly class OpenCaseDTO
{
    /**
     * @param  list<string>  $assignedVeterinarianIds
     */
    public function __construct(
        public string $patientId,
        public string $primaryVeterinarianId,
        public string $chiefComplaint,
        public CaseType $caseType = CaseType::Outpatient,
        public CasePriority $priority = CasePriority::Routine,
        public ?string $provisionalDiagnosis = null,
        public ?string $notes = null,
        public array $assignedVeterinarianIds = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $caseType = isset($data['case_type'])
            ? ($data['case_type'] instanceof CaseType
                ? $data['case_type']
                : CaseType::from((string) $data['case_type']))
            : CaseType::Outpatient;

        $priority = isset($data['priority'])
            ? ($data['priority'] instanceof CasePriority
                ? $data['priority']
                : CasePriority::from((string) $data['priority']))
            : CasePriority::Routine;

        $assignedIds = isset($data['assigned_veterinarian_ids']) && is_array($data['assigned_veterinarian_ids'])
            ? array_values(array_unique(array_map('strval', $data['assigned_veterinarian_ids'])))
            : [];

        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        $notes = $notes === '' ? null : $notes;

        return new self(
            patientId: (string) $data['patient_id'],
            primaryVeterinarianId: (string) $data['primary_veterinarian_id'],
            chiefComplaint: trim((string) $data['chief_complaint']),
            caseType: $caseType,
            priority: $priority,
            provisionalDiagnosis: isset($data['provisional_diagnosis']) ? trim((string) $data['provisional_diagnosis']) : null,
            notes: $notes,
            assignedVeterinarianIds: $assignedIds,
        );
    }
}
