<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\DTOs\Reproductive\CreateReproductiveVisitDTO;
use App\Models\ReproductiveCase;
use App\Models\ReproductiveVisit;
use Illuminate\Support\Facades\DB;

class CreateReproductiveVisitAction
{
    public function __construct(
        private readonly RecalculateReproductiveCaseRollupAction $rollupAction
    ) {}

    public function execute(ReproductiveCase $reproductiveCase, CreateReproductiveVisitDTO $dto): ReproductiveVisit
    {
        return DB::connection('tenant')->transaction(function () use ($reproductiveCase, $dto): ReproductiveVisit {
            $maxNumber = (int) ReproductiveVisit::withTrashed()
                ->where('reproductive_case_id', $reproductiveCase->id)
                ->lockForUpdate()
                ->max('visit_number');

            $visitNumber = $dto->visitNumber ?? ($maxNumber + 1);

            $visit = ReproductiveVisit::query()->create([
                'reproductive_case_id' => $reproductiveCase->id,
                'visit_number' => $visitNumber,
                'visit_date' => $dto->visitDate,
                'vet_id' => $dto->vetId,
                'pregnancy_check' => $dto->pregnancyCheck?->value,
                'right_ovary' => $dto->rightOvary,
                'left_ovary' => $dto->leftOvary,
                'uterine_edema' => $dto->uterineEdema?->value,
                'cervix' => $dto->cervix,
                'uterine_tone' => $dto->uterineTone?->value,
                'uterus' => $dto->uterus,
                'insemination_time_advice' => $dto->inseminationTimeAdvice,
                'medications_notes' => $dto->medicationsNotes,
                'notes' => $dto->notes,
                'next_visit_date' => $dto->nextVisitDate,
                'is_signed' => false,
                'is_placeholder' => false,
            ]);

            $this->rollupAction->execute($reproductiveCase);

            return $visit->refresh();
        });
    }
}
