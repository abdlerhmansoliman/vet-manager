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
        $tenantUpdates = [];

        if (array_key_exists('name', $data)) {
            $tenantUpdates['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('phone', $data)) {
            $tenantUpdates['phone'] = $this->nullableTrim($data['phone']);
        }
        if (array_key_exists('email', $data)) {
            $tenantUpdates['email'] = $data['email'] !== null && trim((string) $data['email']) !== ''
                ? strtolower(trim((string) $data['email']))
                : null;
        }
        if (array_key_exists('address', $data)) {
            $tenantUpdates['address'] = $this->nullableTrim($data['address']);
        }

        if ($tenantUpdates !== []) {
            $tenant->update($tenantUpdates);
        }

        if (array_key_exists('website', $data)) {
            $settings->website = $this->nullableTrim($data['website']);
        }
        if (array_key_exists('license_number', $data)) {
            $settings->license_number = $this->nullableTrim($data['license_number']);
        }
        if (array_key_exists('tax_id', $data)) {
            $settings->tax_id = $this->nullableTrim($data['tax_id']);
        }
        if (array_key_exists('pdf_footer_note', $data)) {
            $settings->pdf_footer_note = $this->nullableTrim($data['pdf_footer_note']);
        }
        if (array_key_exists('timezone', $data)) {
            $settings->timezone = (string) $data['timezone'];
        }
        if (array_key_exists('currency', $data)) {
            $settings->currency = strtoupper(trim((string) $data['currency']));
        }
        if (array_key_exists('weight_unit', $data)) {
            $settings->weight_unit = (string) $data['weight_unit'];
        }
        if (array_key_exists('temperature_unit', $data)) {
            $settings->temperature_unit = (string) $data['temperature_unit'];
        }
        if (array_key_exists('default_locale', $data)) {
            $settings->default_locale = (string) $data['default_locale'];
        }

        if (array_key_exists('require_pin_to_sign', $data)) {
            $settings->require_pin_to_sign = (bool) $data['require_pin_to_sign'];
        }
        if (array_key_exists('auto_deduct_inventory', $data)) {
            $settings->auto_deduct_inventory = (bool) $data['auto_deduct_inventory'];
        }
        if (array_key_exists('allow_negative_stock', $data)) {
            $settings->allow_negative_stock = (bool) $data['allow_negative_stock'];
        }

        if (array_key_exists('low_stock_threshold', $data)) {
            $normalizedThreshold = $this->normalizeDecimal($data['low_stock_threshold']);
            $settings->low_stock_threshold = $normalizedThreshold;
            if (! array_key_exists('default_low_stock_threshold', $data)) {
                $settings->default_low_stock_threshold = (int) bcadd($normalizedThreshold, '0', 0);
            }
        } elseif (array_key_exists('default_low_stock_threshold', $data)) {
            $settings->default_low_stock_threshold = (int) $data['default_low_stock_threshold'];
            $settings->low_stock_threshold = $this->normalizeDecimal($data['default_low_stock_threshold']);
        }

        if (array_key_exists('default_low_stock_threshold', $data) && array_key_exists('low_stock_threshold', $data)) {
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
        if (array_key_exists('notify_on_medication_due', $data)) {
            $settings->notify_on_medication_due = (bool) $data['notify_on_medication_due'];
        }
        if (array_key_exists('notify_on_care_plan_due', $data)) {
            $settings->notify_on_care_plan_due = (bool) $data['notify_on_care_plan_due'];
        }
        if (array_key_exists('medication_reminder_lead_minutes', $data)) {
            $settings->medication_reminder_lead_minutes = (int) $data['medication_reminder_lead_minutes'];
        }
        if (array_key_exists('medication_reminder_times', $data) && is_array($data['medication_reminder_times'])) {
            $times = array_values(array_unique(array_map(
                static fn (mixed $time): string => trim((string) $time),
                $data['medication_reminder_times']
            )));
            sort($times);
            $settings->medication_reminder_times = $times;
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

    private function normalizeDecimal(mixed $value): string
    {
        $raw = trim((string) $value);

        if (preg_match('/^\d+(\.\d+)?$/', $raw) === 1) {
            return bcadd($raw, '0', 4);
        }

        return number_format((float) $raw, 4, '.', '');
    }
}
