<?php

declare(strict_types=1);

namespace App\Http\Requests\CarePlan;

use App\Http\Requests\CarePlan\Concerns\AuthorizesCareTaskAccess;
use App\Models\ClinicalCareTask;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SkipCareTaskRequest extends FormRequest
{
    use AuthorizesCareTaskAccess;

    public function authorize(): bool
    {
        $task = $this->route('careTask');
        $case = $task instanceof ClinicalCareTask ? $task->clinicalCase : null;

        return $this->canManageCaseCareTasks(
            $this->user(),
            $case,
            $task instanceof ClinicalCareTask ? $task : null
        );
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
