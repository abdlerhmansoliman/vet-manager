<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Enums\CareTaskStatus;
use App\Models\ClinicalCareTask;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelCareTaskSeriesAction
{
    /**
     * Cancel remaining pending tasks in the same recurrence series (or the single task if standalone),
     * preserving completed and skipped history.
     *
     * @throws ValidationException
     */
    public function execute(ClinicalCareTask $task): int
    {
        return DB::connection('tenant')->transaction(function () use ($task): int {
            $locked = ClinicalCareTask::query()
                ->where('id', $task->id)
                ->lockForUpdate()
                ->firstOrFail();

            $query = ClinicalCareTask::query()->where('status', CareTaskStatus::Pending->value);

            if ($locked->recurrence_group_id !== null) {
                $query->where('recurrence_group_id', $locked->recurrence_group_id);
            } else {
                $query->where('id', $locked->id);
            }

            $cancelledCount = $query->update([
                'status' => CareTaskStatus::Cancelled->value,
                'updated_at' => now()->utc(),
            ]);

            if ($cancelledCount === 0) {
                throw ValidationException::withMessages([
                    'care_task' => __('No pending tasks remain in this series to cancel.'),
                ]);
            }

            return $cancelledCount;
        });
    }
}
