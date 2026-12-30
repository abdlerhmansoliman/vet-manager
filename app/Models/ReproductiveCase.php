<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BreedingMethod;
use App\Enums\PregnancyCheckResult;
use App\Enums\ReproductiveCaseStatus;
use App\Enums\ReproductiveCycleType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReproductiveCase extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'reproductive_cases';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'case_number',
        'patient_id',
        'attending_vet_id',
        'title',
        'cycle_type',
        'status',
        'breeding_method',
        'sire_patient_id',
        'sire_name',
        'insemination_date',
        'expected_delivery_date',
        'latest_pregnancy_status',
        'next_visit_date',
        'notes',
        'is_placeholder',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cycle_type' => ReproductiveCycleType::class,
            'status' => ReproductiveCaseStatus::class,
            'breeding_method' => BreedingMethod::class,
            'latest_pregnancy_status' => PregnancyCheckResult::class,
            'insemination_date' => 'date',
            'expected_delivery_date' => 'date',
            'next_visit_date' => 'date',
            'is_placeholder' => 'boolean',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function sirePatient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'sire_patient_id');
    }

    public function attendingVet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attending_vet_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(ReproductiveVisit::class, 'reproductive_case_id')
            ->orderBy('visit_number');
    }

    public function doseAdministrations(): HasMany
    {
        return $this->hasMany(DoseAdministration::class, 'reproductive_case_id')
            ->orderByDesc('created_at');
    }

    public function salesInvoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class, 'reproductive_case_id')
            ->orderByDesc('invoice_date')
            ->orderByDesc('created_at');
    }
}
