<?php

declare(strict_types=1);

namespace App\Http\Requests\Reproductive;

use Illuminate\Foundation\Http\FormRequest;

class AdministerReproductiveDoseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'uuid', 'exists:tenant.inventory_products,id'],
            'dose_amount_base_units' => ['required', 'numeric', 'gt:0'],
            'route_administered' => ['nullable', 'string', 'max:32'],
            'clinical_notes' => ['nullable', 'string'],
        ];
    }
}
