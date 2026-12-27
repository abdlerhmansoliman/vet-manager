<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BillingScope;
use App\Enums\DiscountType;
use App\Models\Discount;
use Illuminate\Support\Str;

class CreateDiscountAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Discount
    {
        return Discount::query()->create([
            'id' => isset($data['id']) && is_string($data['id']) && $data['id'] !== '' ? $data['id'] : (string) Str::uuid(),
            'name' => trim((string) $data['name']),
            'type' => $data['type'] ?? DiscountType::Percentage->value,
            'value' => bcadd((string) $data['value'], '0', 4),
            'scope' => $data['scope'] ?? BillingScope::Both->value,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);
    }
}
