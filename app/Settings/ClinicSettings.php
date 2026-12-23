<?php

declare(strict_types=1);

namespace App\Settings;

use App\Models\Image;
use Spatie\LaravelSettings\Settings;

class ClinicSettings extends Settings
{
    public ?string $website = null;

    public ?string $license_number = null;

    public ?string $tax_id = null;

    public ?string $logo_path = null;

    public ?string $pdf_footer_note = null;

    public string $timezone = 'UTC';

    public string $currency = 'USD';

    public string $weight_unit = 'kg';

    public string $temperature_unit = 'C';

    public string $default_locale = 'en';

    public bool $require_pin_to_sign = false;

    public bool $auto_deduct_inventory = true;

    public bool $allow_negative_stock = false;

    public int $default_low_stock_threshold = 5;

    public string $low_stock_threshold = '5.0000';

    public bool $notify_on_emergency_triage = true;

    public bool $notify_on_low_stock = true;

    public bool $notify_on_visit_signed = true;

    public bool $notify_on_medication_due = true;

    public bool $notify_on_care_plan_due = true;

    public int $medication_reminder_lead_minutes = 5;

    /** @var list<string> */
    public array $medication_reminder_times = ['08:00', '18:00'];

    public static function group(): string
    {
        return 'clinic';
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return Image::buildUrlForKey($this->logo_path);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayloadArray(): array
    {
        return [
            'website' => $this->website,
            'license_number' => $this->license_number,
            'tax_id' => $this->tax_id,
            'logo_path' => $this->logo_path,
            'logo_url' => $this->logoUrl(),
            'pdf_footer_note' => $this->pdf_footer_note,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'weight_unit' => $this->weight_unit,
            'temperature_unit' => $this->temperature_unit,
            'default_locale' => $this->default_locale,
            'require_pin_to_sign' => $this->require_pin_to_sign,
            'auto_deduct_inventory' => $this->auto_deduct_inventory,
            'allow_negative_stock' => $this->allow_negative_stock,
            'default_low_stock_threshold' => $this->default_low_stock_threshold,
            'low_stock_threshold' => $this->low_stock_threshold,
            'notify_on_emergency_triage' => $this->notify_on_emergency_triage,
            'notify_on_low_stock' => $this->notify_on_low_stock,
            'notify_on_visit_signed' => $this->notify_on_visit_signed,
            'notify_on_medication_due' => $this->notify_on_medication_due,
            'notify_on_care_plan_due' => $this->notify_on_care_plan_due,
            'medication_reminder_lead_minutes' => $this->medication_reminder_lead_minutes,
            'medication_reminder_times' => $this->medication_reminder_times,
        ];
    }
}
