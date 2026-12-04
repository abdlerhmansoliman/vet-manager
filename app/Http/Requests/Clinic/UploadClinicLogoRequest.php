<?php

declare(strict_types=1);

namespace App\Http\Requests\Clinic;

use App\Enums\StaffRole;
use Illuminate\Foundation\Http\FormRequest;

class UploadClinicLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $role = $user->role instanceof StaffRole
            ? $user->role
            : StaffRole::tryFrom((string) $user->role);

        return $role?->canManageStaff() ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ];
    }
}
