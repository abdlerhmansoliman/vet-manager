<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\BillingScope;
use App\Enums\TaxType;
use App\Models\Tax;
use Illuminate\Support\Str;

class CreateTaxAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Tax
    {
        return Tax::query()->create([
            'id' => isset($data['id']) && is_string($data['id']) && $data['id'] !== '' ? $data['id'] : (string) Str::uuid(),
            'name' => trim((string) $data['name']),
            'type' => $data['type'] ?? TaxType::Percentage->value,
            'rate' => bcadd((string) $data['rate'], '0', 4),
            'scope' => $data['scope'] ?? BillingScope::Both->value,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
        ]);
    }
}
