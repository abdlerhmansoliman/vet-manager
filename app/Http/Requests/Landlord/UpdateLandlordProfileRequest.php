<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use App\Models\LandlordUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateLandlordProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('landlord') instanceof LandlordUser;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var LandlordUser $user */
        $user = $this->user('landlord');

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'string',
                'email',
                'max:191',
                Rule::unique('landlord.landlord_users', 'email')->ignore($user->id),
            ],
            'current_password' => ['nullable', 'string'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var LandlordUser|null $user */
                $user = $this->user('landlord');
                if (! $user instanceof LandlordUser) {
                    return;
                }

                $newEmail = strtolower(trim((string) $this->input('email', '')));
                if ($newEmail !== strtolower((string) $user->email)) {
                    $currentPassword = (string) $this->input('current_password', '');
                    if ($currentPassword === '' || ! Hash::check($currentPassword, (string) $user->password)) {
                        $validator->errors()->add('current_password', __('The current password is incorrect.'));
                    }
                }
            },
        ];
    }
}
