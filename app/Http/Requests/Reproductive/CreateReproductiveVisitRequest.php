<?php

declare(strict_types=1);

namespace App\Http\Requests\Reproductive;

use App\DTOs\Reproductive\CreateReproductiveVisitDTO;
use App\Enums\CervixState;
use App\Enums\InseminationTimeAdvice;
use App\Enums\PregnancyCheckResult;
use App\Enums\UterineEdemaGrade;
use App\Enums\UterineTone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateReproductiveVisitRequest extends FormRequest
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
            'visit_number' => ['nullable', 'integer', 'min:1'],
            'visit_date' => ['nullable', 'date'],
            'vet_id' => ['nullable', 'uuid', 'exists:tenant.users,id'],
            'pregnancy_check' => ['nullable', Rule::enum(PregnancyCheckResult::class)],
            'right_ovary' => ['nullable', 'string'],
            'left_ovary' => ['nullable', 'string'],
            'uterine_edema' => ['nullable', Rule::enum(UterineEdemaGrade::class)],
            'cervix' => ['nullable', 'array'],
            'cervix.*' => ['required', 'string', Rule::enum(CervixState::class)],
            'uterine_tone' => ['nullable', Rule::enum(UterineTone::class)],
            'uterus' => ['nullable', 'string'],
            'insemination_time_advice' => ['nullable', 'array'],
            'insemination_time_advice.*' => ['required', 'string', Rule::enum(InseminationTimeAdvice::class)],
            'medications_notes' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'next_visit_date' => ['nullable', 'date'],
        ];
    }

    public function toDTO(): CreateReproductiveVisitDTO
    {
        return CreateReproductiveVisitDTO::fromArray(
            $this->validated(),
            $this->user()?->id ? (string) $this->user()->id : null
        );
    }
}
