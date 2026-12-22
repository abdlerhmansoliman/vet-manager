<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\Enums\PregnancyCheckResult;
use App\Enums\ReproductiveCaseStatus;
use App\Models\ReproductiveCase;
use App\Services\Reproductive\GestationCalculator;

class RecalculateReproductiveCaseRollupAction
{
    public function __construct(
        private readonly GestationCalculator $gestationCalculator
    ) {}

    public function execute(ReproductiveCase $reproductiveCase): ReproductiveCase
    {
        $latestVisit = $reproductiveCase->visits()
            ->reorder()
            ->orderByDesc('visit_date')
            ->orderByDesc('visit_number')
            ->first();

        $updates = [
            'latest_pregnancy_status' => $latestVisit?->pregnancy_check?->value,
            'next_visit_date' => $latestVisit?->next_visit_date?->toDateString(),
        ];

        $currentStatus = $reproductiveCase->status instanceof ReproductiveCaseStatus
            ? $reproductiveCase->status
            : ReproductiveCaseStatus::tryFrom((string) $reproductiveCase->status);

        if (
            $latestVisit?->pregnancy_check === PregnancyCheckResult::Pregnant
            && in_array($currentStatus, [ReproductiveCaseStatus::Monitoring, ReproductiveCaseStatus::Inseminated], true)
        ) {
            $updates['status'] = ReproductiveCaseStatus::Pregnant->value;
        }

        if ($reproductiveCase->insemination_date !== null && $reproductiveCase->expected_delivery_date === null) {
            $patient = $reproductiveCase->patient()->first(['id', 'species']);
            $edd = $this->gestationCalculator->expectedDeliveryDate(
                $reproductiveCase->insemination_date,
                $patient?->species
            );
            if ($edd !== null) {
                $updates['expected_delivery_date'] = $edd->toDateString();
            }
        }

        $reproductiveCase->update($updates);

        return $reproductiveCase->refresh();
    }
}
