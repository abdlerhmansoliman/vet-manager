<?php

declare(strict_types=1);

namespace App\DTOs\Reproductive;

use App\Enums\PregnancyCheckResult;
use App\Enums\UterineEdemaGrade;
use App\Enums\UterineTone;

readonly class CreateReproductiveVisitDTO
{
    /**
     * @param  list<string>|null  $cervix
     * @param  list<string>|null  $inseminationTimeAdvice
     */
    public function __construct(
        public string $visitDate,
        public ?int $visitNumber = null,
        public ?string $vetId = null,
        public ?PregnancyCheckResult $pregnancyCheck = null,
        public ?string $rightOvary = null,
        public ?string $leftOvary = null,
        public ?UterineEdemaGrade $uterineEdema = null,
        public ?array $cervix = null,
        public ?UterineTone $uterineTone = null,
        public ?string $uterus = null,
        public ?array $inseminationTimeAdvice = null,
        public ?string $medicationsNotes = null,
        public ?string $notes = null,
        public ?string $nextVisitDate = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?string $defaultVetId = null): self
    {
        return new self(
            visitDate: isset($data['visit_date']) && $data['visit_date'] !== '' ? (string) $data['visit_date'] : now()->toDateTimeString(),
            visitNumber: isset($data['visit_number']) ? (int) $data['visit_number'] : null,
            vetId: isset($data['vet_id']) && $data['vet_id'] !== '' ? (string) $data['vet_id'] : $defaultVetId,
            pregnancyCheck: isset($data['pregnancy_check']) && $data['pregnancy_check'] !== ''
                ? PregnancyCheckResult::from((string) $data['pregnancy_check'])
                : null,
            rightOvary: isset($data['right_ovary']) && $data['right_ovary'] !== '' ? (string) $data['right_ovary'] : null,
            leftOvary: isset($data['left_ovary']) && $data['left_ovary'] !== '' ? (string) $data['left_ovary'] : null,
            uterineEdema: isset($data['uterine_edema']) && $data['uterine_edema'] !== ''
                ? UterineEdemaGrade::from((string) $data['uterine_edema'])
                : null,
            cervix: isset($data['cervix']) && is_array($data['cervix']) ? array_values($data['cervix']) : null,
            uterineTone: isset($data['uterine_tone']) && $data['uterine_tone'] !== ''
                ? UterineTone::from((string) $data['uterine_tone'])
                : null,
            uterus: isset($data['uterus']) && $data['uterus'] !== '' ? (string) $data['uterus'] : null,
            inseminationTimeAdvice: isset($data['insemination_time_advice']) && is_array($data['insemination_time_advice'])
                ? array_values($data['insemination_time_advice'])
                : null,
            medicationsNotes: isset($data['medications_notes']) && $data['medications_notes'] !== '' ? (string) $data['medications_notes'] : null,
            notes: isset($data['notes']) && $data['notes'] !== '' ? (string) $data['notes'] : null,
            nextVisitDate: isset($data['next_visit_date']) && $data['next_visit_date'] !== '' ? (string) $data['next_visit_date'] : null,
        );
    }
}
