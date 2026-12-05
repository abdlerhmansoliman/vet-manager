<?php

declare(strict_types=1);

namespace App\Http\Requests\Cases;

use App\DTOs\Cases\UpdateCaseDTO;
use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\CaseType;
use App\Models\ClinicalCase;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdateCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        $case = $this->route('case');
        $canAssignDoctor = $user?->hasPermission('cases.assign_doctor') ?? false;

        if (! $canAssignDoctor) {
            if ($case instanceof ClinicalCase && $case->primary_veterinarian_id) {
                $this->merge(['primary_veterinarian_id' => (string) $case->primary_veterinarian_id]);
            } elseif ($user?->id) {
                $this->merge(['primary_veterinarian_id' => (string) $user->id]);
            }

            return;
        }

        if (! $this->has('primary_veterinarian_id') || empty($this->input('primary_veterinarian_id'))) {
            if ($case instanceof ClinicalCase && $case->primary_veterinarian_id) {
                $this->merge(['primary_veterinarian_id' => (string) $case->primary_veterinarian_id]);
            } elseif ($user?->id) {
                $this->merge(['primary_veterinarian_id' => (string) $user->id]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'primary_veterinarian_id' => ['required', 'string', 'uuid', 'exists:tenant.users,id'],
            'chief_complaint' => ['required', 'string', 'max:255'],
            'case_type' => ['required', new Enum(CaseType::class)],
            'status' => ['required', new Enum(CaseStatus::class)],
            'priority' => ['required', new Enum(CasePriority::class)],
            'provisional_diagnosis' => ['nullable', 'string', 'max:2000'],
            'final_diagnosis' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toDTO(): UpdateCaseDTO
    {
        return UpdateCaseDTO::fromArray($this->validated());
    }
}
