<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Enums\CareTaskRecurrence;
use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateCareTasksAction
{
    /**
     * Create one or more (recurring) clinical care tasks under a case,
     * snapshotting unit_price & category from the optional ClinicService.
     *
     * @param  array<string, mixed>  $data
     * @return Collection<int, ClinicalCareTask>
     *
     * @throws ValidationException
     */
    public function execute(ClinicalCase $case, User $actor, array $data): Collection
    {
        $serviceId = isset($data['clinic_service_id']) && $data['clinic_service_id'] !== ''
            ? (string) $data['clinic_service_id']
            : null;
        $service = $serviceId !== null ? ClinicService::query()->find($serviceId) : null;

        if ($serviceId !== null && ! $service instanceof ClinicService) {
            throw ValidationException::withMessages([
                'clinic_service_id' => [__('The selected clinic service does not exist.')],
            ]);
        }

        $title = isset($data['title']) && trim((string) $data['title']) !== ''
            ? trim((string) $data['title'])
            : ($service instanceof ClinicService ? $service->name : '');

        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => [__('Task title is required.')],
            ]);
        }

        $category = isset($data['category']) && $data['category'] !== ''
            ? ClinicServiceCategory::from((string) $data['category'])
            : ($service instanceof ClinicService ? $service->category : ClinicServiceCategory::Other);

        $unitPrice = array_key_exists('unit_price', $data) && $data['unit_price'] !== null && $data['unit_price'] !== ''
            ? number_format(max(0.0, (float) $data['unit_price']), 2, '.', '')
            : ($service instanceof ClinicService ? number_format((float) $service->default_price, 2, '.', '') : '0.00');

        $recurrence = isset($data['recurrence']) && $data['recurrence'] !== ''
            ? CareTaskRecurrence::from((string) $data['recurrence'])
            : CareTaskRecurrence::Once;

        $occurrences = $recurrence === CareTaskRecurrence::Once
            ? 1
            : max(1, min(90, (int) ($data['occurrences'] ?? 1)));

        $intervalDays = $recurrence->intervalDays();
        $startDate = Carbon::parse((string) $data['due_date'])->startOfDay();
        $dueTime = isset($data['due_time']) && trim((string) $data['due_time']) !== ''
            ? trim((string) $data['due_time'])
            : null;
        $notes = isset($data['notes']) && trim((string) $data['notes']) !== ''
            ? trim((string) $data['notes'])
            : null;

        $assignedToUserId = isset($data['assigned_to_user_id']) && $data['assigned_to_user_id'] !== ''
            ? (string) $data['assigned_to_user_id']
            : ($case->primary_veterinarian_id ? (string) $case->primary_veterinarian_id : (string) $actor->id);

        $recurrenceGroupId = $recurrence === CareTaskRecurrence::Once && $occurrences === 1
            ? null
            : (isset($data['recurrence_group_id']) && Str::isUuid((string) $data['recurrence_group_id'])
                ? (string) $data['recurrence_group_id']
                : (string) Str::uuid());

        $clientTaskIds = is_array($data['task_ids'] ?? null) ? array_values($data['task_ids']) : [];

        return DB::connection('tenant')->transaction(function () use (
            $case,
            $actor,
            $service,
            $title,
            $category,
            $unitPrice,
            $recurrence,
            $occurrences,
            $intervalDays,
            $startDate,
            $dueTime,
            $notes,
            $assignedToUserId,
            $recurrenceGroupId,
            $clientTaskIds,
        ): Collection {
            $created = collect();

            for ($seq = 1; $seq <= $occurrences; $seq++) {
                $dueDate = $seq === 1
                    ? $startDate->copy()
                    : $startDate->copy()->addDays(($seq - 1) * $intervalDays);

                $clientId = $clientTaskIds[$seq - 1] ?? null;
                $taskId = is_string($clientId) && Str::isUuid($clientId)
                    ? $clientId
                    : (string) Str::uuid();

                $task = ClinicalCareTask::query()->create([
                    'id' => $taskId,
                    'case_id' => $case->id,
                    'patient_id' => $case->patient_id,
                    'clinic_service_id' => $service?->id,
                    'assigned_to_user_id' => $assignedToUserId,
                    'created_by_user_id' => $actor->id,
                    'recurrence_group_id' => $recurrenceGroupId,
                    'recurrence' => $recurrence,
                    'sequence_number' => $seq,
                    'total_occurrences' => $occurrences,
                    'title' => $title,
                    'category' => $category,
                    'due_date' => $dueDate->toDateString(),
                    'due_time' => $dueTime,
                    'unit_price' => $unitPrice,
                    'status' => CareTaskStatus::Pending,
                    'notes' => $notes,
                ]);

                $task->load(['clinicalCase.patient', 'service', 'assignedTo', 'createdBy']);
                $created->push($task);
            }

            return $created;
        });
    }
}
