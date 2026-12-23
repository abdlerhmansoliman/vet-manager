<?php

declare(strict_types=1);

namespace App\Http\Requests\Medications\Concerns;

use App\Models\ClinicalCase;
use App\Models\User;

trait AuthorizesCaseMedicationAccess
{
    protected function canManageCaseMedications(?User $user, ?ClinicalCase $case): bool
    {
        if (! $user instanceof User || ! $case instanceof ClinicalCase) {
            return false;
        }

        if (! $user->hasPermission('clinical.prescribe')) {
            return false;
        }

        if ($user->hasPermission('cases.update_any')) {
            return true;
        }

        return $user->hasPermission('cases.update_own') && $case->isAssignedTo($user);
    }
}
