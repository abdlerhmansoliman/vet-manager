<?php

declare(strict_types=1);

namespace App\Http\Requests\Medications;

use App\Enums\MedicationFrequency;
use App\Http\Requests\Medications\Concerns\AuthorizesCaseMedicationAccess;
use App\Models\ClinicalCase;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class CreateMedicationOrderRequest extends FormRequest
{
    use AuthorizesCaseMedicationAccess;

    public function authorize(): bool
    {
        $case = $this->route('case');

        return $this->canManageCaseMedications(
            $this->user(),
            $case instanceof ClinicalCase ? $case : null
        );
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'string', 'uuid', 'exists:tenant.inventory_products,id'],
            'dose_amount_base_units' => ['required', 'numeric', 'min:0.0001'],
            'route' => ['nullable', 'string', 'max:32'],
            'frequency' => ['required', new Enum(MedicationFrequency::class)],
            'duration_days' => ['required_unless:frequency,once', 'integer', 'min:1', 'max:90'],
            'visit_id' => ['nullable', 'string', 'uuid', 'exists:tenant.visits,id'],
            'started_at' => ['nullable', 'date'],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
