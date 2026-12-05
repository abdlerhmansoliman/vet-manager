<?php

declare(strict_types=1);

namespace App\Actions\Cases;

use App\DTOs\Cases\OpenCaseDTO;
use App\Enums\CaseStatus;
use App\Models\ClinicalCase;

class OpenCaseAction
{
    /**
     * Open a new clinical case for a patient, assigning a unique case number.
     */
    public function execute(OpenCaseDTO $dto): ClinicalCase
    {
        $caseNumber = $this->generateCaseNumber();

        $case = ClinicalCase::create([
            'case_number' => $caseNumber,
            'patient_id' => $dto->patientId,
            'primary_veterinarian_id' => $dto->primaryVeterinarianId,
            'case_type' => $dto->caseType,
            'status' => CaseStatus::Open,
            'priority' => $dto->priority,
            'chief_complaint' => $dto->chiefComplaint,
            'provisional_diagnosis' => $dto->provisionalDiagnosis,
            'admitted_at' => now(),
        ]);

        $additionalIds = array_values(array_filter(
            $dto->assignedVeterinarianIds,
            fn (string $id): bool => $id !== '' && $id !== $dto->primaryVeterinarianId
        ));

        if ($additionalIds !== []) {
            $case->assignedVeterinarians()->sync($additionalIds);
        }

        return $case;
    }

    private function generateCaseNumber(): string
    {
        $prefix = 'C-'.date('Ymd');
        $last = ClinicalCase::query()
            ->where('case_number', 'like', $prefix.'-%')
            ->orderByDesc('case_number')
            ->value('case_number');

        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
