<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BillingScope;
use App\Enums\DiscountType;
use App\Models\Discount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Discount>
 */
class DiscountFactory extends Factory
{
    protected $model = Discount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Discount '.fake()->word(),
            'type' => DiscountType::Percentage,
            'value' => '10.0000',
            'scope' => BillingScope::Both,
            'is_active' => true,
        ];
    }
}
