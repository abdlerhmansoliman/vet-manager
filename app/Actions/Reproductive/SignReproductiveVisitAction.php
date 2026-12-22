<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\Models\ReproductiveVisit;
use App\Models\User;

class SignReproductiveVisitAction
{
    public function execute(ReproductiveVisit $visit, User $actor): ReproductiveVisit
    {
        if (! $visit->is_signed) {
            $visit->update([
                'is_signed' => true,
                'signed_at' => now(),
                'signed_by' => $actor->id,
            ]);
        }

        return $visit->refresh();
    }
}
