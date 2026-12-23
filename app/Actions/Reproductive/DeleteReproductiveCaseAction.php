<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\Models\ReproductiveCase;

class DeleteReproductiveCaseAction
{
    public function execute(ReproductiveCase $reproductiveCase): void
    {
        if ($reproductiveCase->visits()->where('is_signed', true)->exists()) {
            throw new \DomainException(__('Cannot delete a reproductive case that contains signed visits.'));
        }

        $reproductiveCase->visits()->delete();
        $reproductiveCase->delete();
    }
}
