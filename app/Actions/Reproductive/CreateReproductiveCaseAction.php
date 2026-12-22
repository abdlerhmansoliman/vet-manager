<?php

declare(strict_types=1);

namespace App\Actions\Reproductive;

use App\DTOs\Reproductive\CreateReproductiveCaseDTO;
use App\Models\Patient;
use App\Models\ReproductiveCase;
use App\Services\Reproductive\GestationCalculator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CreateReproductiveCaseAction
{
    public function __construct(
        private readonly GestationCalculator $gestationCalculator
    ) {}

    public function execute(CreateReproductiveCaseDTO $dto): ReproductiveCase
    {
        return DB::connection('tenant')->transaction(function () use ($dto): ReproductiveCase {
            $patient = Patient::query()->findOrFail($dto->patientId);

            $expectedDeliveryDate = $dto->expectedDeliveryDate;
            if ($expectedDeliveryDate === null && $dto->inseminationDate !== null) {
                $calculated = $this->gestationCalculator->expectedDeliveryDate(
                    Carbon::parse($dto->inseminationDate),
                    $patient->species
                );
                $expectedDeliveryDate = $calculated?->toDateString();
            }

            $year = now()->year;
            $prefix = "REP-{$year}-";
            $latestNumber = ReproductiveCase::withTrashed()
                ->whereRaw('case_number REGEXP ?', ["^{$prefix}[0-9]+$"])
                ->orderByRaw('LENGTH(case_number) DESC, case_number DESC')
                ->lockForUpdate()
                ->value('case_number');

            $nextSeq = 1;
            if (is_string($latestNumber) && preg_match('/(\d+)$/', $latestNumber, $matches)) {
                $nextSeq = ((int) $matches[1]) + 1;
            }

            $caseNumber = $prefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

            return ReproductiveCase::query()->create([
                'case_number' => $caseNumber,
                'patient_id' => $patient->id,
                'attending_vet_id' => $dto->attendingVetId,
                'title' => $dto->title,
                'cycle_type' => $dto->cycleType->value,
                'status' => $dto->status->value,
                'breeding_method' => $dto->breedingMethod?->value,
                'sire_patient_id' => $dto->sirePatientId,
                'sire_name' => $dto->sireName,
                'insemination_date' => $dto->inseminationDate,
                'expected_delivery_date' => $expectedDeliveryDate,
                'notes' => $dto->notes,
                'is_placeholder' => false,
            ]);
        });
    }
}
