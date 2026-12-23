<?php

declare(strict_types=1);

namespace App\Http\Requests\Medications;

use App\Http\Requests\Medications\Concerns\AuthorizesCaseMedicationAccess;
use App\Models\MedicationOrder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DiscontinueMedicationOrderRequest extends FormRequest
{
    use AuthorizesCaseMedicationAccess;

    public function authorize(): bool
    {
        $medicationOrder = $this->route('medicationOrder');
        $case = $medicationOrder instanceof MedicationOrder ? $medicationOrder->clinicalCase : null;

        return $this->canManageCaseMedications($this->user(), $case);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
