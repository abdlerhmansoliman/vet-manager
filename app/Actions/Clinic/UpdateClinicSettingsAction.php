<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Models\Tenant;
use App\Settings\ClinicSettings;

class UpdateClinicSettingsAction
{
    /**
     * Update landlord contact fields on Tenant and Spatie ClinicSettings in the active tenant DB.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function execute(Tenant $tenant, ClinicSettings $settings, array $data): array
    {
        $tenant->update([
            'name' => trim((string) $data['name']),
            'phone' => $this->nullableTrim($data['phone'] ?? null),
            'email' => isset($data['email']) && trim((string) $data['email']) !== ''
                ? strtolower(trim((string) $data['email']))
                : null,
            'address' => $this->nullableTrim($data['address'] ?? null),
        ]);

        $settings->website = $this->nullableTrim($data['website'] ?? null);
        $settings->license_number = $this->nullableTrim($data['license_number'] ?? null);
        $settings->tax_id = $this->nullableTrim($data['tax_id'] ?? null);
        $settings->pdf_footer_note = $this->nullableTrim($data['pdf_footer_note'] ?? null);
        $settings->timezone = (string) $data['timezone'];
        $settings->currency = strtoupper(trim((string) $data['currency']));
        $settings->weight_unit = (string) $data['weight_unit'];
        $settings->temperature_unit = (string) $data['temperature_unit'];
        $settings->default_locale = (string) $data['default_locale'];

        if (array_key_exists('require_pin_to_sign', $data)) {
            $settings->require_pin_to_sign = (bool) $data['require_pin_to_sign'];
        }
        if (array_key_exists('auto_deduct_inventory', $data)) {
            $settings->auto_deduct_inventory = (bool) $data['auto_deduct_inventory'];
        }
        if (array_key_exists('allow_negative_stock', $data)) {
            $settings->allow_negative_stock = (bool) $data['allow_negative_stock'];
        }
        if (array_key_exists('default_low_stock_threshold', $data)) {
            $settings->default_low_stock_threshold = (int) $data['default_low_stock_threshold'];
        }
        if (array_key_exists('notify_on_emergency_triage', $data)) {
            $settings->notify_on_emergency_triage = (bool) $data['notify_on_emergency_triage'];
        }
        if (array_key_exists('notify_on_low_stock', $data)) {
            $settings->notify_on_low_stock = (bool) $data['notify_on_low_stock'];
        }
        if (array_key_exists('notify_on_visit_signed', $data)) {
            $settings->notify_on_visit_signed = (bool) $data['notify_on_visit_signed'];
        }

        $settings->save();

        return $this->formatResponse($tenant->fresh() ?? $tenant, $settings);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatResponse(Tenant $tenant, ClinicSettings $settings): array
    {
        return array_merge([
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'phone' => $tenant->phone,
            'email' => $tenant->email,
            'address' => $tenant->address,
            'status' => is_object($tenant->status) ? $tenant->status->value : (string) $tenant->status,
            'plan' => $tenant->planName(),
            'storage_limit_bytes' => (int) $tenant->storage_limit_bytes,
            'storage_used_bytes' => (int) $tenant->storage_used_bytes,
            'storage_used_formatted' => $tenant->formattedStorageUsed(),
            'storage_limit_formatted' => $tenant->formattedStorageLimit(),
            'storage_usage_percentage' => $tenant->storageUsagePercentage(),
        ], $settings->toPayloadArray());
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
