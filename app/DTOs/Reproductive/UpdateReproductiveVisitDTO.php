<?php

declare(strict_types=1);

namespace App\DTOs\Reproductive;

use App\Enums\PregnancyCheckResult;
use App\Enums\UterineEdemaGrade;
use App\Enums\UterineTone;

readonly class UpdateReproductiveVisitDTO
{
    /**
     * @param  list<string>|null  $cervix
     * @param  list<string>|null  $inseminationTimeAdvice
     */
    public function __construct(
        public bool $hasVisitDate = false,
        public ?string $visitDate = null,
        public bool $hasVetId = false,
        public ?string $vetId = null,
        public bool $hasPregnancyCheck = false,
        public ?PregnancyCheckResult $pregnancyCheck = null,
        public bool $hasRightOvary = false,
        public ?string $rightOvary = null,
        public bool $hasLeftOvary = false,
        public ?string $leftOvary = null,
        public bool $hasUterineEdema = false,
        public ?UterineEdemaGrade $uterineEdema = null,
        public bool $hasCervix = false,
        public ?array $cervix = null,
        public bool $hasUterineTone = false,
        public ?UterineTone $uterineTone = null,
        public bool $hasUterus = false,
        public ?string $uterus = null,
        public bool $hasInseminationTimeAdvice = false,
        public ?array $inseminationTimeAdvice = null,
        public bool $hasMedicationsNotes = false,
        public ?string $medicationsNotes = null,
        public bool $hasNotes = false,
        public ?string $notes = null,
        public bool $hasNextVisitDate = false,
        public ?string $nextVisitDate = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            hasVisitDate: array_key_exists('visit_date', $data) && $data['visit_date'] !== null && $data['visit_date'] !== '',
            visitDate: isset($data['visit_date']) && $data['visit_date'] !== '' ? (string) $data['visit_date'] : null,
            hasVetId: array_key_exists('vet_id', $data),
            vetId: isset($data['vet_id']) && $data['vet_id'] !== '' ? (string) $data['vet_id'] : null,
            hasPregnancyCheck: array_key_exists('pregnancy_check', $data),
            pregnancyCheck: isset($data['pregnancy_check']) && $data['pregnancy_check'] !== ''
                ? PregnancyCheckResult::from((string) $data['pregnancy_check'])
                : null,
            hasRightOvary: array_key_exists('right_ovary', $data),
            rightOvary: isset($data['right_ovary']) && $data['right_ovary'] !== '' ? (string) $data['right_ovary'] : null,
            hasLeftOvary: array_key_exists('left_ovary', $data),
            leftOvary: isset($data['left_ovary']) && $data['left_ovary'] !== '' ? (string) $data['left_ovary'] : null,
            hasUterineEdema: array_key_exists('uterine_edema', $data),
            uterineEdema: isset($data['uterine_edema']) && $data['uterine_edema'] !== ''
                ? UterineEdemaGrade::from((string) $data['uterine_edema'])
                : null,
            hasCervix: array_key_exists('cervix', $data),
            cervix: isset($data['cervix']) && is_array($data['cervix']) ? array_values($data['cervix']) : null,
            hasUterineTone: array_key_exists('uterine_tone', $data),
            uterineTone: isset($data['uterine_tone']) && $data['uterine_tone'] !== ''
                ? UterineTone::from((string) $data['uterine_tone'])
                : null,
            hasUterus: array_key_exists('uterus', $data),
            uterus: isset($data['uterus']) && $data['uterus'] !== '' ? (string) $data['uterus'] : null,
            hasInseminationTimeAdvice: array_key_exists('insemination_time_advice', $data),
            inseminationTimeAdvice: isset($data['insemination_time_advice']) && is_array($data['insemination_time_advice'])
                ? array_values($data['insemination_time_advice'])
                : null,
            hasMedicationsNotes: array_key_exists('medications_notes', $data),
            medicationsNotes: isset($data['medications_notes']) && $data['medications_notes'] !== '' ? (string) $data['medications_notes'] : null,
            hasNotes: array_key_exists('notes', $data),
            notes: isset($data['notes']) && $data['notes'] !== '' ? (string) $data['notes'] : null,
            hasNextVisitDate: array_key_exists('next_visit_date', $data),
            nextVisitDate: isset($data['next_visit_date']) && $data['next_visit_date'] !== '' ? (string) $data['next_visit_date'] : null,
        );
    }
}
