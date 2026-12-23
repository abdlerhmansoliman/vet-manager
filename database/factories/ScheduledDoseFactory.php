<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ScheduledDoseStatus;
use App\Models\ClinicalCase;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\ScheduledDose;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduledDose>
 */
class ScheduledDoseFactory extends Factory
{
    protected $model = ScheduledDose::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'medication_order_id' => MedicationOrder::factory(),
            'case_id' => ClinicalCase::factory(),
            'patient_id' => Patient::factory(),
            'product_id' => InventoryProduct::factory(),
            'sequence_number' => 1,
            'scheduled_at' => now(),
            'status' => ScheduledDoseStatus::Pending,
        ];
    }
}
