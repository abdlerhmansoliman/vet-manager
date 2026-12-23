<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MedicationFrequency;
use App\Enums\MedicationOrderStatus;
use App\Models\ClinicalCase;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicationOrder>
 */
class MedicationOrderFactory extends Factory
{
    protected $model = MedicationOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'case_id' => ClinicalCase::factory(),
            'patient_id' => Patient::factory(),
            'product_id' => InventoryProduct::factory(),
            'prescribed_by_user_id' => User::factory(),
            'dose_amount_base_units' => '5.0000',
            'route' => 'IM',
            'frequency' => MedicationFrequency::OnceDaily,
            'interval_hours' => 24,
            'duration_days' => 5,
            'total_doses' => 5,
            'started_at' => now(),
            'status' => MedicationOrderStatus::Active,
            'instructions' => null,
        ];
    }
}
