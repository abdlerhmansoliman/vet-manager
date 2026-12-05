<?php

declare(strict_types=1);

namespace App\Http\Requests\Patient;

use App\DTOs\Patient\UpdatePatientDTO;
use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Models\Patient;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class UpdatePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ($user?->hasPermission('patients.update_demographics') ?? false)
            || ($user?->hasPermission('patients.update_clinical') ?? false);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('high_risk_allergies') && ! $this->has('allergies')) {
            $input = $this->input('high_risk_allergies');
            if (is_string($input)) {
                $allergies = array_values(array_filter(array_map('trim', explode(',', $input))));
                $this->merge(['allergies' => $allergies]);
            } elseif (is_array($input)) {
                $this->merge(['allergies' => array_values(array_filter($input))]);
            }
        } elseif ($this->has('allergies') && is_string($this->input('allergies'))) {
            $allergies = array_values(array_filter(array_map('trim', explode(',', (string) $this->input('allergies')))));
            $this->merge(['allergies' => $allergies]);
        }

        $user = $this->user();
        $patient = $this->route('patient');
        if ($patient instanceof Patient && $user !== null) {
            if (! $user->hasPermission('patients.update_clinical')) {
                $this->merge([
                    'species' => $patient->species,
                    'microchip_number' => $patient->microchip_number,
                    'ear_tag_id' => $patient->ear_tag_id,
                    'current_weight_kg' => $patient->current_weight_kg,
                    'history' => $patient->history,
                    'allergies' => $patient->allergies ?? [],
                ]);
            }

            if (! $user->hasPermission('patients.update_demographics')) {
                $this->merge([
                    'client_id' => $patient->client_id,
                    'name_or_tag' => $patient->name_or_tag,
                    'species' => $this->input('species', $patient->species),
                    'gender' => is_object($patient->gender) ? $patient->gender->value : $patient->gender,
                    'status' => is_object($patient->status) ? $patient->status->value : $patient->status,
                    'breed' => $patient->breed,
                    'age' => $patient->age,
                    'date_of_birth' => $patient->date_of_birth?->format('Y-m-d'),
                    'is_approximate_age' => $patient->is_approximate_age,
                    'coat_color_markings' => $patient->coat_color_markings,
                    'notes' => $patient->notes,
                ]);
            }
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['nullable', 'string', 'uuid', 'exists:tenant.clients,id'],
            'name_or_tag' => ['required', 'string', 'max:100'],
            'species' => ['required', 'string', 'max:64'],
            'gender' => ['required', new Enum(PatientGender::class)],
            'status' => ['required', new Enum(PatientStatus::class)],
            'breed' => ['nullable', 'string', 'max:100'],
            'age' => ['nullable', 'integer', 'min:0', 'max:100'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'is_approximate_age' => ['nullable', 'boolean'],
            'microchip_number' => ['nullable', 'string', 'max:32'],
            'ear_tag_id' => ['nullable', 'string', 'max:64'],
            'coat_color_markings' => ['nullable', 'string', 'max:191'],
            'current_weight_kg' => ['nullable', 'numeric', 'min:0.001', 'max:9999.999'],
            'history' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allergies' => ['nullable', 'array'],
            'allergies.*' => ['string', 'max:100'],
        ];
    }

    public function toDTO(): UpdatePatientDTO
    {
        return UpdatePatientDTO::fromArray($this->validated());
    }
}
