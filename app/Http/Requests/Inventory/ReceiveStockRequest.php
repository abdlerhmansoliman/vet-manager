<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\DTOs\Inventory\ReceiveStockDTO;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReceiveStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('initial_base_quantity') && ! $this->has('containers_count')) {
            $this->merge([
                'containers_count' => 1,
                'base_quantity_per_container' => (string) $this->input('initial_base_quantity'),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->has('items') && is_array($this->input('items'))) {
            return [
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*.product_id' => ['required', 'string', 'uuid', 'exists:tenant.inventory_products,id'],
                'items.*.batch_number' => ['required', 'string', 'max:100'],
                'items.*.expiration_date' => ['required', 'date', 'after:today'],
                'items.*.cost_per_base_unit' => ['nullable', 'numeric', 'min:0'],
                'items.*.package_buy_price' => ['nullable', 'numeric', 'min:0'],
                'items.*.containers_count' => ['required', 'integer', 'min:1', 'max:1000'],
                'items.*.base_quantity_per_container' => ['nullable', 'numeric', 'min:0.0001'],
            ];
        }

        return [
            'product_id' => ['required', 'string', 'uuid', 'exists:tenant.inventory_products,id'],
            'batch_number' => ['required', 'string', 'max:100'],
            'expiration_date' => ['required', 'date', 'after:today'],
            'cost_per_base_unit' => ['nullable', 'numeric', 'min:0'],
            'package_buy_price' => ['nullable', 'numeric', 'min:0'],
            'containers_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'base_quantity_per_container' => ['nullable', 'numeric', 'min:0.0001'],
        ];
    }

    public function toDTO(): ReceiveStockDTO
    {
        return ReceiveStockDTO::fromArray($this->validated());
    }

    /**
     * @return array<int, ReceiveStockDTO>
     */
    public function toDTOs(): array
    {
        $validated = $this->validated();

        if (isset($validated['items']) && is_array($validated['items'])) {
            return array_map(
                fn (array $item): ReceiveStockDTO => ReceiveStockDTO::fromArray($item),
                $validated['items']
            );
        }

        return [ReceiveStockDTO::fromArray($validated)];
    }
}
