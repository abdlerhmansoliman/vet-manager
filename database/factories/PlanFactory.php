<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst($this->faker->unique()->word()).' Plan';

        return [
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.$this->faker->unique()->numberBetween(100, 999),
            'description' => $this->faker->sentence(),
            'price_monthly' => $this->faker->randomFloat(2, 19, 299),
            'price_yearly' => $this->faker->randomFloat(2, 190, 2990),
            'currency' => 'USD',
            'storage_limit_bytes' => 20 * 1024 * 1024 * 1024,
            'max_staff' => 15,
            'features' => ['pdf_reports' => true, 'offline_sync' => true],
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
