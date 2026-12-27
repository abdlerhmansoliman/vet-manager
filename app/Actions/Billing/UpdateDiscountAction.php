<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Discount;

class UpdateDiscountAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Discount $discount, array $data): Discount
    {
        $discount->update([
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $discount->name,
            'type' => $data['type'] ?? $discount->type,
            'value' => array_key_exists('value', $data) ? bcadd((string) $data['value'], '0', 4) : $discount->value,
            'scope' => $data['scope'] ?? $discount->scope,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $discount->is_active,
        ]);

        return $discount->refresh();
    }
}
