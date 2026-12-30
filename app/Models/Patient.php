<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CaseStatus;
use App\Enums\CaseType;
use App\Enums\MedicationOrderStatus;
use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'patients';

    protected $appends = ['high_risk_allergies'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'client_id',
        'name_or_tag',
        'species',
        'breed',
        'gender',
        'age',
        'date_of_birth',
        'is_approximate_age',
        'microchip_number',
        'ear_tag_id',
        'coat_color_markings',
        'current_weight_kg',
        'weight_recorded_at',
        'history',
        'notes',
        'status',
        'deceased_at',
        'allergies',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => PatientGender::class,
            'status' => PatientStatus::class,
            'age' => 'integer',
            'date_of_birth' => 'date',
            'is_approximate_age' => 'boolean',
            'weight_recorded_at' => 'datetime',
            'deceased_at' => 'datetime',
            'allergies' => 'array',
            'current_weight_kg' => 'string',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function cases(): HasMany
    {
        return $this->hasMany(ClinicalCase::class, 'patient_id');
    }

    public function reproductiveCases(): HasMany
    {
        return $this->hasMany(ReproductiveCase::class, 'patient_id');
    }

    public function activeCases(): HasMany
    {
        return $this->hasMany(ClinicalCase::class, 'patient_id')
            ->whereIn('status', [
                CaseStatus::Open,
                CaseStatus::UnderObservation,
                CaseStatus::CriticalCare,
            ]);
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(Diagnosis::class, 'patient_id');
    }

    public function doseAdministrations(): HasMany
    {
        return $this->hasMany(DoseAdministration::class, 'patient_id')
            ->orderByDesc('created_at');
    }

    public function medicationOrders(): HasMany
    {
        return $this->hasMany(MedicationOrder::class, 'patient_id')
            ->orderByDesc('created_at');
    }

    public function careTasks(): HasMany
    {
        return $this->hasMany(ClinicalCareTask::class, 'patient_id')
            ->orderBy('due_date')
            ->orderBy('due_time');
    }

    public function activeMedicationOrders(): HasMany
    {
        return $this->hasMany(MedicationOrder::class, 'patient_id')
            ->where('status', MedicationOrderStatus::Active)
            ->whereHas('clinicalCase')
            ->orderByDesc('created_at');
    }

    public function salesInvoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class, 'patient_id')
            ->orderByDesc('invoice_date')
            ->orderByDesc('created_at');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function image(): MorphOne
    {
        return $this->morphOne(Image::class, 'imageable')->latestOfMany();
    }

    public function isActive(): bool
    {
        return $this->status === PatientStatus::Active;
    }

    public function isDeceased(): bool
    {
        return $this->status === PatientStatus::Deceased;
    }

    public function isFemale(): bool
    {
        return in_array($this->gender, [
            PatientGender::IntactFemale,
            PatientGender::SpayedFemale,
        ], true);
    }

    /**
     * Derive the patient's current care setting from active clinical cases
     * (prioritizes inpatient > field_farm_visit > outpatient).
     */
    public function currentCareSetting(): ?string
    {
        $activeCases = $this->relationLoaded('cases')
            ? $this->cases->filter(fn (ClinicalCase $c): bool => $c->isOpen())
            : $this->activeCases()->get(['id', 'case_type', 'status']);

        if ($activeCases->isEmpty()) {
            return null;
        }

        $types = $activeCases->map(
            fn (ClinicalCase $c): string => $c->case_type instanceof CaseType
                ? $c->case_type->value
                : (string) $c->case_type
        );

        if ($types->contains(CaseType::Inpatient->value)) {
            return CaseType::Inpatient->value;
        }

        if ($types->contains(CaseType::FieldFarmVisit->value)) {
            return CaseType::FieldFarmVisit->value;
        }

        return CaseType::Outpatient->value;
    }

    public function getHighRiskAllergiesAttribute(): ?string
    {
        if (is_array($this->allergies)) {
            return implode(', ', $this->allergies);
        }

        return is_string($this->allergies) ? $this->allergies : null;
    }

    public function setHighRiskAllergiesAttribute(mixed $value): void
    {
        if (is_string($value) && trim($value) !== '') {
            $this->attributes['allergies'] = json_encode(array_values(array_filter(array_map('trim', explode(',', $value)))));
        } elseif (is_array($value)) {
            $this->attributes['allergies'] = json_encode(array_values(array_filter($value)));
        } else {
            $this->attributes['allergies'] = null;
        }
    }
}
