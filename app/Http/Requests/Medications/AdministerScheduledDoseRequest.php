<?php

declare(strict_types=1);

namespace App\Http\Requests\Medications;

use App\Http\Requests\Medications\Concerns\AuthorizesCaseMedicationAccess;
use App\Models\ScheduledDose;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AdministerScheduledDoseRequest extends FormRequest
{
    use AuthorizesCaseMedicationAccess;

    public function authorize(): bool
    {
        $scheduledDose = $this->route('scheduledDose');
        $case = $scheduledDose instanceof ScheduledDose ? $scheduledDose->clinicalCase : null;

        return $this->canManageCaseMedications($this->user(), $case);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'visit_id' => ['nullable', 'string', 'uuid', 'exists:tenant.visits,id'],
            'dose_amount_base_units' => ['nullable', 'numeric', 'min:0.0001'],
            'route_administered' => ['nullable', 'string', 'max:32'],
            'administered_at' => ['nullable', 'date'],
            'clinical_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
