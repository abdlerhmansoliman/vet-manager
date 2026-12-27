<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\BillingScope;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class ManageTaxRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasPermission('billing.manage');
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
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'scope' => ['nullable', new Enum(BillingScope::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
