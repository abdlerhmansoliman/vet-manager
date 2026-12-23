<?php

declare(strict_types=1);

namespace App\Http\Requests\CarePlan\Concerns;

use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\User;

trait AuthorizesCareTaskAccess
{
    protected function canManageCaseCareTasks(?User $user, ?ClinicalCase $case, ?ClinicalCareTask $task = null): bool
    {
        if (! $user instanceof User || ! $case instanceof ClinicalCase) {
            return false;
        }

        if ($user->hasPermission('cases.update_any')) {
            return true;
        }

        if (! $user->hasPermission('cases.update_own')) {
            return false;
        }

        if ($case->isAssignedTo($user)) {
            return true;
        }

        return $task instanceof ClinicalCareTask
            && (string) $task->assigned_to_user_id === (string) $user->id;
    }
}
