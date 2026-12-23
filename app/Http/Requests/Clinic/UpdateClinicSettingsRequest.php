<?php

declare(strict_types=1);

namespace App\Http\Requests\Clinic;

use App\Enums\StaffRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClinicSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $role = $user->role instanceof StaffRole
            ? $user->role
            : StaffRole::tryFrom((string) $user->role);

        return $role?->canManageStaff() ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'website' => ['nullable', 'url', 'max:255'],
            'license_number' => ['nullable', 'string', 'max:100'],
            'tax_id' => ['nullable', 'string', 'max:100'],
            'pdf_footer_note' => ['nullable', 'string', 'max:500'],
            'timezone' => [$required, 'string', 'timezone:all'],
            'currency' => [$required, 'string', 'max:10'],
            'weight_unit' => [$required, 'string', Rule::in(['kg', 'lb'])],
            'temperature_unit' => [$required, 'string', Rule::in(['C', 'F'])],
            'default_locale' => [$required, 'string', Rule::in(['en', 'ar'])],
            'require_pin_to_sign' => ['sometimes', 'boolean'],
            'auto_deduct_inventory' => ['sometimes', 'boolean'],
            'allow_negative_stock' => ['sometimes', 'boolean'],
            'default_low_stock_threshold' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'low_stock_threshold' => ['sometimes', 'numeric', 'min:0', 'max:99999999.9999'],
            'notify_on_emergency_triage' => ['sometimes', 'boolean'],
            'notify_on_low_stock' => ['sometimes', 'boolean'],
            'notify_on_visit_signed' => ['sometimes', 'boolean'],
            'notify_on_medication_due' => ['sometimes', 'boolean'],
            'notify_on_care_plan_due' => ['sometimes', 'boolean'],
            'medication_reminder_lead_minutes' => ['sometimes', 'integer', 'min:1', 'max:120'],
            'medication_reminder_times' => ['sometimes', 'array', 'max:6'],
            'medication_reminder_times.*' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/', 'distinct'],
        ];
    }
}
