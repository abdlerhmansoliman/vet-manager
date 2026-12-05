<?php

declare(strict_types=1);

namespace App\Http\Requests\Visits;

use App\DTOs\Visits\CreateVisitDTO;
use App\Models\ClinicalCase;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class CreateVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }

        if ($user->hasPermission('visits.create_any')) {
            return true;
        }

        if (! $user->hasPermission('visits.create_own')) {
            return false;
        }

        $case = $this->route('case') ?? ClinicalCase::query()->find($this->input('case_id'));

        return $case instanceof ClinicalCase && $case->isAssignedTo($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'case_id' => ['nullable', 'string', 'uuid', 'exists:tenant.cases,id'],
            'id' => ['nullable', 'string', 'uuid'],
            'title' => ['required', 'string', 'max:191'],
            'visit_type' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'max:32'],
            'reason_for_visit' => ['nullable', 'string', 'max:5000'],
            'visit_date' => ['nullable', 'date'],
        ];
    }

    public function toDTO(): CreateVisitDTO
    {
        return CreateVisitDTO::fromArray($this->validated());
    }
}
