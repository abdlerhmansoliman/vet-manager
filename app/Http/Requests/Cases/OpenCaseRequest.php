<?php

declare(strict_types=1);

namespace App\Http\Requests\Cases;

use App\DTOs\Cases\OpenCaseDTO;
use App\Enums\CasePriority;
use App\Enums\CaseType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class OpenCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('cases.create') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $user = $this->user();
        $userId = $user?->id ? (string) $user->id : null;
        $canAssignDoctor = $user?->hasPermission('cases.assign_doctor') ?? false;

        if (! $canAssignDoctor && $userId !== null) {
            $this->merge(['primary_veterinarian_id' => $userId]);
            $this->request->remove('assigned_veterinarian_ids');

            return;
        }

        if (! $this->has('primary_veterinarian_id') || empty($this->input('primary_veterinarian_id'))) {
            if ($userId !== null) {
                $this->merge(['primary_veterinarian_id' => $userId]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'string', 'uuid', 'exists:tenant.patients,id'],
            'primary_veterinarian_id' => ['required', 'string', 'uuid', 'exists:tenant.users,id'],
            'assigned_veterinarian_ids' => ['sometimes', 'array'],
            'assigned_veterinarian_ids.*' => ['string', 'uuid', 'exists:tenant.users,id'],
            'chief_complaint' => ['required', 'string', 'max:255'],
            'case_type' => ['nullable', new Enum(CaseType::class)],
            'priority' => ['nullable', new Enum(CasePriority::class)],
            'provisional_diagnosis' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toDTO(): OpenCaseDTO
    {
        return OpenCaseDTO::fromArray($this->validated());
    }
}
