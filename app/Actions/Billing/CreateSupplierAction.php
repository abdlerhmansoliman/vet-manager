<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Supplier;
use Illuminate\Support\Str;

class CreateSupplierAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): Supplier
    {
        return Supplier::query()->create([
            'id' => isset($data['id']) && is_string($data['id']) && $data['id'] !== '' ? $data['id'] : (string) Str::uuid(),
            'name' => trim((string) $data['name']),
            'contact_person' => isset($data['contact_person']) && trim((string) $data['contact_person']) !== ''
                ? trim((string) $data['contact_person'])
                : null,
            'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                ? trim((string) $data['phone'])
                : null,
            'email' => isset($data['email']) && trim((string) $data['email']) !== ''
                ? trim((string) $data['email'])
                : null,
            'address' => isset($data['address']) && trim((string) $data['address']) !== ''
                ? trim((string) $data['address'])
                : null,
            'tax_number' => isset($data['tax_number']) && trim((string) $data['tax_number']) !== ''
                ? trim((string) $data['tax_number'])
                : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                ? trim((string) $data['notes'])
                : null,
        ]);
    }
}
