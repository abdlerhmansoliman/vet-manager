<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Actions\Visits\CreateVisitAction;
use App\DTOs\Visits\CreateVisitDTO;
use App\Enums\CareTaskStatus;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompleteCareTaskAction
{
    public function __construct(
        private readonly CreateVisitAction $createVisitAction,
    ) {}

    /**
     * Mark a pending care task as completed, optionally overriding unit_price (including 0.00)
     * and/or spawning a linked clinical Visit.
     *
     * @param  array<string, mixed>  $data
     * @return array{care_task: ClinicalCareTask, visit: ?Visit}
     *
     * @throws ValidationException
     */
    public function execute(ClinicalCareTask $task, User $actor, array $data = []): array
    {
        return DB::connection('tenant')->transaction(function () use ($task, $actor, $data): array {
            $locked = ClinicalCareTask::query()
                ->with('clinicalCase')
                ->where('id', $task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== CareTaskStatus::Pending) {
                throw ValidationException::withMessages([
                    'care_task' => __("Care task cannot be completed because its status is ':status'.", [
                        'status' => __(ucfirst($locked->status->value)),
                    ]),
                ]);
            }

            $unitPrice = array_key_exists('unit_price', $data) && $data['unit_price'] !== null && $data['unit_price'] !== ''
                ? number_format(max(0.0, (float) $data['unit_price']), 2, '.', '')
                : $locked->unit_price;

            $completionNotes = isset($data['completion_notes']) && trim((string) $data['completion_notes']) !== ''
                ? trim((string) $data['completion_notes'])
                : null;

            $linkedVisit = null;
            $linkedVisitId = isset($data['linked_visit_id']) && $data['linked_visit_id'] !== ''
                ? (string) $data['linked_visit_id']
                : null;

            if (! empty($data['start_visit']) && $locked->clinicalCase instanceof ClinicalCase) {
                $linkedVisit = $this->createVisitAction->execute(
                    $locked->clinicalCase,
                    CreateVisitDTO::fromArray([
                        'title' => $locked->title.' - '.now()->format('M j, Y'),
                        'visit_type' => 'follow_up',
                        'status' => 'open',
                        'reason_for_visit' => $completionNotes ?? $locked->notes ?? $locked->title,
                        'visit_date' => now()->toIso8601String(),
                    ]),
                );
                $linkedVisitId = (string) $linkedVisit->id;
            }

            $locked->update([
                'status' => CareTaskStatus::Completed,
                'unit_price' => $unitPrice,
                'completed_at' => now()->utc(),
                'completed_by_user_id' => $actor->id,
                'completion_notes' => $completionNotes,
                'linked_visit_id' => $linkedVisitId,
            ]);

            $locked->load([
                'clinicalCase.patient',
                'service',
                'assignedTo',
                'completedBy',
                'linkedVisit',
            ]);

            return [
                'care_task' => $locked,
                'visit' => $linkedVisit,
            ];
        });
    }
}
