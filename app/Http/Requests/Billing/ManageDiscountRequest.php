<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\BillingScope;
use App\Enums\DiscountType;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class ManageDiscountRequest extends FormRequest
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

        $isPercentage = $this->input('type', DiscountType::Percentage->value) === DiscountType::Percentage->value;

        return [
            'name' => ['required', 'string', 'max:191'],
            'type' => ['required', new Enum(DiscountType::class)],
            'value' => ['required', 'numeric', 'min:0', $isPercentage ? 'max:100' : 'max:9999999.9999'],
            'scope' => ['nullable', new Enum(BillingScope::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
