<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\DTOs\Reproductive\UpdateReproductiveVisitDTO;
use App\Models\ReproductiveVisit;

class UpdateReproductiveVisitAction
{
    public function __construct(
        private readonly RecalculateReproductiveCaseRollupAction $rollupAction
    ) {}

    public function execute(ReproductiveVisit $visit, UpdateReproductiveVisitDTO $dto): ReproductiveVisit
    {
        if ($visit->is_signed) {
            throw new \DomainException(__('Reproductive visit is signed and locked (is_signed=true).'));
        }

        $attributes = [];

        if ($dto->hasVisitDate) {
            $attributes['visit_date'] = $dto->visitDate;
        }
        if ($dto->hasVetId) {
            $attributes['vet_id'] = $dto->vetId;
        }
        if ($dto->hasPregnancyCheck) {
            $attributes['pregnancy_check'] = $dto->pregnancyCheck?->value;
        }
        if ($dto->hasRightOvary) {
            $attributes['right_ovary'] = $dto->rightOvary;
        }
        if ($dto->hasLeftOvary) {
            $attributes['left_ovary'] = $dto->leftOvary;
        }
        if ($dto->hasUterineEdema) {
            $attributes['uterine_edema'] = $dto->uterineEdema?->value;
        }
        if ($dto->hasCervix) {
            $attributes['cervix'] = $dto->cervix;
        }
        if ($dto->hasUterineTone) {
            $attributes['uterine_tone'] = $dto->uterineTone?->value;
        }
        if ($dto->hasUterus) {
            $attributes['uterus'] = $dto->uterus;
        }
        if ($dto->hasInseminationTimeAdvice) {
            $attributes['insemination_time_advice'] = $dto->inseminationTimeAdvice;
        }
        if ($dto->hasMedicationsNotes) {
            $attributes['medications_notes'] = $dto->medicationsNotes;
        }
        if ($dto->hasNotes) {
            $attributes['notes'] = $dto->notes;
        }
        if ($dto->hasNextVisitDate) {
            $attributes['next_visit_date'] = $dto->nextVisitDate;
        }

        if ($attributes !== []) {
            $visit->update($attributes);
        }

        if ($visit->reproductiveCase !== null) {
            $this->rollupAction->execute($visit->reproductiveCase);
        }

        return $visit->refresh();
    }
}
