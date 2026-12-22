<?php

declare(strict_types=1);

namespace App\Http\Requests\Reproductive;

use App\DTOs\Reproductive\UpdateReproductiveCaseDTO;
use App\Enums\BreedingMethod;
use App\Enums\ReproductiveCaseStatus;
use App\Enums\ReproductiveCycleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReproductiveCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'attending_vet_id' => ['nullable', 'uuid', 'exists:tenant.users,id'],
            'title' => ['nullable', 'string', 'max:160'],
            'cycle_type' => ['nullable', Rule::enum(ReproductiveCycleType::class)],
            'status' => ['nullable', Rule::enum(ReproductiveCaseStatus::class)],
            'breeding_method' => ['nullable', Rule::enum(BreedingMethod::class)],
            'sire_patient_id' => ['nullable', 'uuid', 'exists:tenant.patients,id'],
            'sire_name' => ['nullable', 'string', 'max:160'],
            'insemination_date' => ['nullable', 'date'],
            'expected_delivery_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function toDTO(): UpdateReproductiveCaseDTO
    {
        return UpdateReproductiveCaseDTO::fromArray($this->validated());
    }
}
