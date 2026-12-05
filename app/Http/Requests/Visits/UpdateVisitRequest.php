<?php

declare(strict_types=1);

namespace App\Http\Requests\Visits;

use App\DTOs\Visits\UpdateVisitDTO;
use App\Models\ClinicalCase;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Http\FormRequest;

class UpdateVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }

        if ($this->boolean('is_signed') && ! $user->hasPermission('visits.sign')) {
            return false;
        }

        if ($user->hasPermission('visits.update_any')) {
            return true;
        }

        $visit = $this->route('visit');
        if (! $visit instanceof Visit) {
            return false;
        }

        $case = $visit->case;

        return $user->hasPermission('visits.update_own')
            && $case instanceof ClinicalCase
            && $case->isAssignedTo($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:191'],
            'visit_type' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', 'max:32'],
            'reason_for_visit' => ['nullable', 'string', 'max:5000'],
            'visit_date' => ['nullable', 'date'],
            'is_signed' => ['nullable', 'boolean'],
        ];
    }

    public function toDTO(): UpdateVisitDTO
    {
        return UpdateVisitDTO::fromArray($this->validated());
    }
}
