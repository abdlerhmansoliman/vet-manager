<?php

declare(strict_types=1);

namespace App\Http\Requests\CarePlan;

use App\Enums\ClinicServiceCategory;
use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class ManageClinicServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }

        $role = $user->role instanceof StaffRole
            ? $user->role
            : StaffRole::tryFrom((string) $user->role);

        return $role?->canManageStaff() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->isMethod('DELETE')) {
            return [];
        }

        return [
            'name' => ['required', 'string', 'max:191'],
            'code' => ['nullable', 'string', 'max:64'],
            'category' => ['nullable', new Enum(ClinicServiceCategory::class)],
            'default_price' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'tax_id' => ['nullable', 'uuid', 'exists:tenant.taxes,id'],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
