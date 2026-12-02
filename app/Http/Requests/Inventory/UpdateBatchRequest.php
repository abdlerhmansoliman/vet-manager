<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Enums\StaffRole;
use App\Models\InventoryBatch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, [StaffRole::Owner, StaffRole::HeadVet], true);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('batch_number')) {
            $this->merge([
                'batch_number' => strtoupper(trim((string) $this->input('batch_number'))),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var InventoryBatch|null $batch */
        $batch = $this->route('batch');

        return [
            'batch_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('tenant.inventory_batches', 'batch_number')
                    ->where(fn ($query) => $query->where('product_id', $batch?->product_id))
                    ->ignore($batch?->id),
            ],
            'expiration_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'batch_number.unique' => __('This batch number already exists for the selected product.'),
        ];
    }
}
