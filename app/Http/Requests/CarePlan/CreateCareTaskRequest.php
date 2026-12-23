<?php

declare(strict_types=1);

namespace App\Http\Requests\CarePlan;

use App\Enums\CareTaskRecurrence;
use App\Enums\ClinicServiceCategory;
use App\Http\Requests\CarePlan\Concerns\AuthorizesCareTaskAccess;
use App\Models\ClinicalCase;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class CreateCareTaskRequest extends FormRequest
{
    use AuthorizesCareTaskAccess;

    public function authorize(): bool
    {
        $case = $this->route('case');
        if (! $case instanceof ClinicalCase && $this->filled('case_id')) {
            $case = ClinicalCase::query()->find((string) $this->input('case_id'));
        }

        return $this->canManageCaseCareTasks(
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
            'case_id' => ['nullable', 'string', 'uuid', 'exists:tenant.cases,id'],
            'clinic_service_id' => ['nullable', 'string', 'uuid', 'exists:tenant.clinic_services,id'],
            'title' => ['required_without:clinic_service_id', 'nullable', 'string', 'max:191'],
            'category' => ['nullable', new Enum(ClinicServiceCategory::class)],
            'due_date' => ['required', 'date'],
            'due_time' => ['nullable', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'recurrence' => ['nullable', new Enum(CareTaskRecurrence::class)],
            'occurrences' => ['nullable', 'integer', 'min:1', 'max:90'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'assigned_to_user_id' => ['nullable', 'string', 'uuid', 'exists:tenant.users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
