<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BillingScope;
use App\Models\Tax;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tax>
 */
class TaxFactory extends Factory
{
    protected $model = Tax::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'VAT '.fake()->numberBetween(5, 20).'%',
            'rate' => '14.0000',
            'scope' => BillingScope::Both,
            'is_active' => true,
        ];
    }
}
