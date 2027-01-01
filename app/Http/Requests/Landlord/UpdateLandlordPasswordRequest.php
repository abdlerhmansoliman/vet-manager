<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord;

use App\Models\LandlordUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

class UpdateLandlordPasswordRequest extends FormRequest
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
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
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

                $currentPassword = (string) $this->input('current_password', '');
                if ($currentPassword !== '' && ! Hash::check($currentPassword, (string) $user->password)) {
                    $validator->errors()->add('current_password', __('The current password is incorrect.'));
                }
            },
        ];
    }
}
