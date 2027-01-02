<?php

declare(strict_types=1);

namespace App\Actions\Cases;

use App\DTOs\Cases\UpdateCaseDTO;
use App\Enums\CareTaskStatus;
use App\Enums\CaseStatus;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\User;
use App\Notifications\CaseAssignedNotification;
use App\Services\Notifications\TenantNotificationDispatcher;
use Illuminate\Support\Facades\Schema;

class UpdateCaseAction
{
    public function __construct(
        private readonly ?TenantNotificationDispatcher $dispatcher = null,
    ) {}

    /**
     * Update clinical case details, status, and assigned veterinarian.
     */
    public function execute(ClinicalCase $case, UpdateCaseDTO $dto, ?User $actor = null): ClinicalCase
    {
        $actor ??= auth()->user();
        $actorId = $actor instanceof User ? (string) $actor->id : '';

        $previousPrimaryId = (string) ($case->primary_veterinarian_id ?? '');
        $previousCollaboratorIds = $case->assignedVeterinarians()
            ->pluck('users.id')
            ->map(fn ($id): string => (string) $id)
            ->all();

        $changes = [
            'primary_veterinarian_id' => $dto->primaryVeterinarianId,
            'chief_complaint' => $dto->chiefComplaint,
            'case_type' => $dto->caseType,
            'status' => $dto->status,
            'priority' => $dto->priority,
            'provisional_diagnosis' => $dto->provisionalDiagnosis,
            'final_diagnosis' => $dto->finalDiagnosis,
            'notes' => $dto->notes,
        ];

        $isDischarging = $dto->status === CaseStatus::Discharged
            && ! in_array($case->status, [CaseStatus::Discharged, CaseStatus::Closed], true);

        if ($isDischarging) {
            $changes['discharged_at'] = now();
        }

        $case->update($changes);

        if (
            in_array($dto->status, [CaseStatus::Discharged, CaseStatus::Closed], true)
            && Schema::connection('tenant')->hasTable('clinical_care_tasks')
        ) {
            ClinicalCareTask::query()
                ->where('case_id', $case->id)
                ->where('status', CareTaskStatus::Pending->value)
                ->update([
                    'status' => CareTaskStatus::Cancelled->value,
                    'updated_at' => now()->utc(),
                ]);
        }

        $newlyAddedCollaboratorIds = [];
        if ($dto->assignedVeterinarianIds !== null) {
            $additionalIds = array_values(array_filter(
                $dto->assignedVeterinarianIds,
                fn (string $id): bool => $id !== '' && $id !== $dto->primaryVeterinarianId
            ));
            $case->assignedVeterinarians()->sync($additionalIds);
            $newlyAddedCollaboratorIds = array_values(array_diff($additionalIds, $previousCollaboratorIds));
        }

        $updated = $case->refresh()->load(['patient.client', 'primaryVeterinarian', 'assignedVeterinarians', 'diagnoses']);

        $this->notifyReassignedVeterinarians(
            $updated,
            $previousPrimaryId,
            $dto->primaryVeterinarianId,
            $newlyAddedCollaboratorIds,
            $actorId
        );

        return $updated;
    }

    /**
     * @param  list<string>  $newlyAddedCollaboratorIds
     */
    private function notifyReassignedVeterinarians(
        ClinicalCase $case,
        string $previousPrimaryId,
        string $newPrimaryId,
        array $newlyAddedCollaboratorIds,
        string $actorId
    ): void {
        $dispatcher = $this->dispatcher ?? app(TenantNotificationDispatcher::class);
        $patientName = (string) ($case->patient?->name_or_tag ?? 'Patient');
        $caseNumber = (string) $case->case_number;
        $caseId = (string) $case->id;

        $notifiedIds = [];

        if ($newPrimaryId !== '' && $newPrimaryId !== $previousPrimaryId && $newPrimaryId !== $actorId) {
            $primaryVet = User::query()->find($newPrimaryId);
            if ($primaryVet instanceof User) {
                $dispatcher->send(
                    $primaryVet,
                    new CaseAssignedNotification($caseId, $caseNumber, $patientName, 'primary')
                );
                $notifiedIds[] = $newPrimaryId;
            }
        }

        $collaboratorIds = array_values(array_filter(
            $newlyAddedCollaboratorIds,
            fn (string $id): bool => $id !== '' && $id !== $actorId && ! in_array($id, $notifiedIds, true)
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
}
