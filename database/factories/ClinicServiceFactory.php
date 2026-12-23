<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ClinicServiceCategory;
use App\Models\ClinicService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicService>
 */
class ClinicServiceFactory extends Factory
{
    protected $model = ClinicService::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'code' => 'SRV-'.strtoupper(fake()->bothify('??##')),
            'category' => ClinicServiceCategory::WoundCare,
            'default_price' => '50.00',
            'is_active' => true,
        ];
    }
}
