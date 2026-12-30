<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Enums\ClinicServiceCategory;
use App\Models\ClinicService;
use Illuminate\Support\Str;

class CreateClinicServiceAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): ClinicService
    {
        $category = isset($data['category']) && $data['category'] !== ''
            ? ClinicServiceCategory::from((string) $data['category'])
            : ClinicServiceCategory::Other;

        $price = number_format(max(0.0, (float) ($data['default_price'] ?? 0)), 2, '.', '');
        $id = isset($data['id']) && Str::isUuid((string) $data['id'])
            ? (string) $data['id']
            : (string) Str::uuid();

        return ClinicService::query()->create([
            'id' => $id,
            'name' => trim((string) $data['name']),
            'code' => isset($data['code']) && trim((string) $data['code']) !== '' ? trim((string) $data['code']) : null,
            'category' => $category,
            'default_price' => $price,
            'tax_id' => isset($data['tax_id']) && $data['tax_id'] !== '' ? (string) $data['tax_id'] : null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
        ]);
    }
}
