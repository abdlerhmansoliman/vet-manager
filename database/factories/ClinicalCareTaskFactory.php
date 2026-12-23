<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CareTaskRecurrence;
use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClinicalCareTask>
 */
class ClinicalCareTaskFactory extends Factory
{
    protected $model = ClinicalCareTask::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $case = ClinicalCase::factory()->create();

        return [
            'case_id' => $case->id,
            'patient_id' => $case->patient_id,
            'assigned_to_user_id' => $case->primary_veterinarian_id,
            'recurrence' => CareTaskRecurrence::Once,
            'sequence_number' => 1,
            'total_occurrences' => 1,
            'title' => 'Wound Check',
            'category' => ClinicServiceCategory::WoundCare,
            'due_date' => now()->toDateString(),
            'unit_price' => '0.00',
            'status' => CareTaskStatus::Pending,
        ];
    }
}
