<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Enums\QtyAdjustmentType;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreQtyAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && ($user->hasPermission('inventory.edit_batches') || $user->hasPermission('billing.manage'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = (string) $this->input('adjustment_type', '');
        $isDecrease = $type === QtyAdjustmentType::Decrease->value;
        $isIntake = in_array($type, [QtyAdjustmentType::OpeningStock->value, QtyAdjustmentType::Increase->value], true);

        return [
            'adjustment_type' => ['required', new Enum(QtyAdjustmentType::class)],
            'product_id' => ['required', 'string', 'uuid', 'exists:tenant.inventory_products,id'],
            'inventory_batch_id' => [
                Rule::requiredIf($isDecrease),
                'nullable',
                'string',
                'uuid',
                'exists:tenant.inventory_batches,id',
            ],
            'batch_number' => [
                Rule::requiredIf($isIntake),
                'nullable',
                'string',
                'max:100',
            ],
            'expiration_date' => [
                Rule::requiredIf($isIntake),
                'nullable',
                'date',
                'after:today',
            ],
            'containers_count' => ['required', 'integer', 'min:1', 'max:10000'],
            'base_quantity_per_container' => ['nullable', 'numeric', 'min:0.0001', 'max:9999999.9999'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999.9999'],
            'reason' => ['required', 'string', 'min:2', 'max:2000'],
        ];
    }
}
