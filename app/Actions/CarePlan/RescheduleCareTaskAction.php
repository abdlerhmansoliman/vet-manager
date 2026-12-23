<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Enums\CareTaskStatus;
use App\Models\ClinicalCareTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RescheduleCareTaskAction
{
    /**
     * @throws ValidationException
     */
    public function execute(ClinicalCareTask $task, string $dueDate, ?string $dueTime = null): ClinicalCareTask
    {
        return DB::connection('tenant')->transaction(function () use ($task, $dueDate, $dueTime): ClinicalCareTask {
            $locked = ClinicalCareTask::query()
                ->where('id', $task->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== CareTaskStatus::Pending) {
                throw ValidationException::withMessages([
                    'care_task' => __("Care task cannot be rescheduled because its status is ':status'.", [
                        'status' => __(ucfirst($locked->status->value)),
                    ]),
                ]);
            }

            $locked->update([
                'due_date' => Carbon::parse($dueDate)->toDateString(),
                'due_time' => $dueTime !== null && trim($dueTime) !== '' ? trim($dueTime) : null,
                'reminder_sent_at' => null,
            ]);

            return $locked->load(['clinicalCase.patient', 'service', 'assignedTo']);
        });
    }
}
