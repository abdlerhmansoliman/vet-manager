<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Supplier;

class UpdateSupplierAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Supplier $supplier, array $data): Supplier
    {
        $supplier->update([
            'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $supplier->name,
            'contact_person' => array_key_exists('contact_person', $data)
                ? (trim((string) ($data['contact_person'] ?? '')) ?: null)
                : $supplier->contact_person,
            'phone' => array_key_exists('phone', $data)
                ? (trim((string) ($data['phone'] ?? '')) ?: null)
                : $supplier->phone,
            'email' => array_key_exists('email', $data)
                ? (trim((string) ($data['email'] ?? '')) ?: null)
                : $supplier->email,
            'address' => array_key_exists('address', $data)
                ? (trim((string) ($data['address'] ?? '')) ?: null)
                : $supplier->address,
            'tax_number' => array_key_exists('tax_number', $data)
                ? (trim((string) ($data['tax_number'] ?? '')) ?: null)
                : $supplier->tax_number,
            'notes' => array_key_exists('notes', $data)
                ? (trim((string) ($data['notes'] ?? '')) ?: null)
                : $supplier->notes,
        ]);

        return $supplier->refresh();
    }
}
