<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CervixState;
use App\Enums\InseminationTimeAdvice;
use App\Enums\PregnancyCheckResult;
use App\Enums\UterineEdemaGrade;
use App\Enums\UterineTone;
use App\Models\ReproductiveCase;
use App\Models\ReproductiveVisit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReproductiveVisit>
 */
class ReproductiveVisitFactory extends Factory
{
    protected $model = ReproductiveVisit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reproductive_case_id' => ReproductiveCase::factory(),
            'visit_number' => 1,
            'visit_date' => now(),
            'pregnancy_check' => PregnancyCheckResult::NonPregnant,
            'right_ovary' => 'Follicle 35mm',
            'left_ovary' => 'Small follicles',
            'uterine_edema' => UterineEdemaGrade::Grade2,
            'cervix' => [CervixState::Open->value, CervixState::Relaxed->value],
            'uterine_tone' => UterineTone::Good,
            'uterus' => 'Normal tone and echogenicity',
            'insemination_time_advice' => [InseminationTimeAdvice::Tonight->value],
            'notes' => fake()->sentence(),
            'next_visit_date' => now()->addDay()->toDateString(),
            'is_signed' => false,
            'is_placeholder' => false,
        ];
    }

    public function signed(): static
    {
        return $this->state(fn (): array => [
            'is_signed' => true,
            'signed_at' => now(),
        ]);
    }
}
