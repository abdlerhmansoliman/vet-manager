<?php

declare(strict_types=1);

namespace App\Http\Requests\Billing;

use App\Enums\BillingScope;
use App\Enums\TaxType;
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

        $isFixed = $this->input('type') === TaxType::Fixed->value;

        return [
            'name' => ['required', 'string', 'max:191'],
            'type' => ['nullable', new Enum(TaxType::class)],
            'rate' => ['required', 'numeric', 'min:0', $isFixed ? 'max:9999999.9999' : 'max:100'],
            'scope' => ['nullable', new Enum(BillingScope::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
