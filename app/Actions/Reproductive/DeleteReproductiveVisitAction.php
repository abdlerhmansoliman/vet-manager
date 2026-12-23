<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\Models\ReproductiveVisit;

class DeleteReproductiveVisitAction
{
    public function __construct(
        private readonly RecalculateReproductiveCaseRollupAction $rollupAction
    ) {}

    public function execute(ReproductiveVisit $visit): void
    {
        if ($visit->is_signed) {
            throw new \DomainException(__('Reproductive visit is signed and locked (is_signed=true).'));
        }

        $case = $visit->reproductiveCase;
        $visit->delete();

        if ($case !== null) {
            $this->rollupAction->execute($case);
        }
    }
}
