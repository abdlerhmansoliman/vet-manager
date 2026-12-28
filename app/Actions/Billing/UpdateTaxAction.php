<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Tax;

class UpdateTaxAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Tax $tax, array $data): Tax
    {
        $tax->update([
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $tax->name,
            'type' => $data['type'] ?? $tax->type,
            'rate' => array_key_exists('rate', $data) ? bcadd((string) $data['rate'], '0', 4) : $tax->rate,
            'scope' => $data['scope'] ?? $tax->scope,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $tax->is_active,
        ]);

        return $tax->refresh();
    }
}
