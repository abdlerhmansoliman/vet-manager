<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BreedingMethod;
use App\Enums\PregnancyCheckResult;
use App\Enums\ReproductiveCaseStatus;
use App\Enums\ReproductiveCycleType;
use App\Models\Patient;
use App\Models\ReproductiveCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReproductiveCase>
 */
class ReproductiveCaseFactory extends Factory
{
    protected $model = ReproductiveCase::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'case_number' => 'REP-'.now()->year.'-'.str_pad((string) fake()->unique()->numberBetween(1, 99999), 5, '0', STR_PAD_LEFT),
            'patient_id' => Patient::factory(),
            'title' => 'Breeding Cycle '.fake()->word(),
            'cycle_type' => ReproductiveCycleType::BreedingTracking,
            'status' => ReproductiveCaseStatus::Monitoring,
            'breeding_method' => BreedingMethod::Natural,
            'sire_name' => fake()->name(),
            'notes' => fake()->sentence(),
            'is_placeholder' => false,
        ];
    }

    public function pregnant(): static
    {
        return $this->state(fn (): array => [
            'status' => ReproductiveCaseStatus::Pregnant,
            'latest_pregnancy_status' => PregnancyCheckResult::Pregnant,
            'insemination_date' => now()->subDays(30)->toDateString(),
            'expected_delivery_date' => now()->addDays(310)->toDateString(),
        ]);
    }

    public function dueToday(): static
    {
        return $this->state(fn (): array => [
            'status' => ReproductiveCaseStatus::Monitoring,
            'next_visit_date' => now()->toDateString(),
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => [
            'status' => ReproductiveCaseStatus::Monitoring,
            'next_visit_date' => now()->subDays(2)->toDateString(),
        ]);
    }
}
