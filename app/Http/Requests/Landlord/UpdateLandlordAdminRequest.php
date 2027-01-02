<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use App\Enums\LandlordRole;
use App\Models\LandlordUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLandlordAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user('landlord');

        return $user instanceof LandlordUser && $user->role->isSuperAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var LandlordUser $admin */
        $admin = $this->route('admin');

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'string',
                'email',
                'max:191',
                Rule::unique('landlord.landlord_users', 'email')->ignore($admin->id),
            ],
            'role' => ['required', Rule::enum(LandlordRole::class)],
            'is_active' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ];
    }
}
