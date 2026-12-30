<?php

declare(strict_types=1);

namespace App\Actions\CarePlan;

use App\Enums\ClinicServiceCategory;
use App\Models\ClinicService;

class UpdateClinicServiceAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(ClinicService $service, array $data): ClinicService
    {
        $updates = [];

        if (array_key_exists('name', $data)) {
            $updates['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('code', $data)) {
            $updates['code'] = $data['code'] !== null && trim((string) $data['code']) !== ''
                ? trim((string) $data['code'])
                : null;
        }
        if (array_key_exists('category', $data) && $data['category'] !== null && $data['category'] !== '') {
            $updates['category'] = ClinicServiceCategory::from((string) $data['category']);
        }
        if (array_key_exists('default_price', $data) && $data['default_price'] !== null && $data['default_price'] !== '') {
            $updates['default_price'] = number_format(max(0.0, (float) $data['default_price']), 2, '.', '');
        }
        if (array_key_exists('tax_id', $data)) {
            $updates['tax_id'] = $data['tax_id'] !== null && $data['tax_id'] !== '' ? (string) $data['tax_id'] : null;
        }
        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = (bool) $data['is_active'];
        }
        if (array_key_exists('description', $data)) {
            $updates['description'] = $data['description'] !== null && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null;
        }

        if ($updates !== []) {
            $service->update($updates);
        }

        return $service->refresh();
    }
}
