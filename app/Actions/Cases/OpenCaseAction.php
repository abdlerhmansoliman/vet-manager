<?php

declare(strict_types=1);

namespace App\Actions\Cases;

use App\DTOs\Cases\OpenCaseDTO;
use App\Enums\CaseStatus;
use App\Models\ClinicalCase;
use App\Models\User;
use App\Notifications\CaseAssignedNotification;
use App\Services\Notifications\TenantNotificationDispatcher;

class OpenCaseAction
{
    public function __construct(
        private readonly ?TenantNotificationDispatcher $dispatcher = null,
    ) {}

    /**
     * Open a new clinical case for a patient, assigning a unique case number.
     */
    public function execute(OpenCaseDTO $dto, ?User $actor = null): ClinicalCase
    {
        $actor ??= auth()->user();
        $actorId = $actor instanceof User ? (string) $actor->id : '';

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
            'notes' => $dto->notes,
            'admitted_at' => now(),
        ]);

        $additionalIds = array_values(array_filter(
            $dto->assignedVeterinarianIds,
            fn (string $id): bool => $id !== '' && $id !== $dto->primaryVeterinarianId
        ));

        if ($additionalIds !== []) {
            $case->assignedVeterinarians()->sync($additionalIds);
        }

        $this->notifyAssignedVeterinarians($case, $dto->primaryVeterinarianId, $additionalIds, $actorId);

        return $case;
    }

    /**
     * @param  list<string>  $additionalIds
     */
    private function notifyAssignedVeterinarians(
        ClinicalCase $case,
        string $primaryVetId,
        array $additionalIds,
        string $actorId
    ): void {
        $dispatcher = $this->dispatcher ?? app(TenantNotificationDispatcher::class);
        $case->loadMissing('patient');
        $patientName = (string) ($case->patient?->name_or_tag ?? 'Patient');
        $caseNumber = (string) $case->case_number;
        $caseId = (string) $case->id;

        if ($primaryVetId !== '' && $primaryVetId !== $actorId) {
            $primaryVet = User::query()->find($primaryVetId);
            if ($primaryVet instanceof User) {
                $dispatcher->send(
                    $primaryVet,
                    new CaseAssignedNotification($caseId, $caseNumber, $patientName, 'primary')
                );
            }
        }

        $collaboratorIds = array_values(array_filter(
            $additionalIds,
            fn (string $id): bool => $id !== '' && $id !== $actorId && $id !== $primaryVetId
        ));

        if ($collaboratorIds !== []) {
            $collaborators = User::query()->whereIn('id', $collaboratorIds)->get();
            foreach ($collaborators as $collaborator) {
                $dispatcher->send(
                    $collaborator,
                    new CaseAssignedNotification($caseId, $caseNumber, $patientName, 'collaborator')
                );
            }
        }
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
