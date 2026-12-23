<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Enums\CareTaskStatus;
use App\Models\ClinicalCareTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SkipCareTaskAction
{
    /**
     * @throws ValidationException
     */
    public function execute(ClinicalCareTask $task, User $actor, string $reason): ClinicalCareTask
    {
        return DB::connection('tenant')->transaction(function () use ($task, $actor, $reason): ClinicalCareTask {
            $locked = ClinicalCareTask::query()
                ->where('id', $task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== CareTaskStatus::Pending) {
                throw ValidationException::withMessages([
                    'care_task' => __("Care task cannot be skipped because its status is ':status'.", [
                        'status' => __(ucfirst($locked->status->value)),
                    ]),
                ]);
            }

            $locked->update([
                'status' => CareTaskStatus::Skipped,
                'skipped_at' => now()->utc(),
                'skipped_by_user_id' => $actor->id,
                'skip_reason' => trim($reason),
            ]);

            return $locked->load(['clinicalCase.patient', 'service', 'assignedTo', 'skippedBy']);
        });
    }
}
