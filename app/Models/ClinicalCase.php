<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\CaseType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClinicalCase extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'cases';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'case_number',
        'patient_id',
        'primary_veterinarian_id',
        'case_type',
        'status',
        'priority',
        'chief_complaint',
        'provisional_diagnosis',
        'final_diagnosis',
        'notes',
        'admitted_at',
        'discharged_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'case_type' => CaseType::class,
            'status' => CaseStatus::class,
            'priority' => CasePriority::class,
            'admitted_at' => 'datetime',
            'discharged_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function primaryVeterinarian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_veterinarian_id');
    }

    /**
     * Additional doctors assigned to collaborate on this clinical case.
     */
    public function assignedVeterinarians(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'case_veterinarians', 'case_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * Determine whether the given user is the primary vet or an assigned doctor on this case.
     */
    public function isAssignedTo(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ((string) $this->primary_veterinarian_id === (string) $user->id) {
            return true;
        }

        if ($this->relationLoaded('assignedVeterinarians')) {
            return $this->assignedVeterinarians->contains('id', $user->id);
        }

        return $this->assignedVeterinarians()->where('users.id', $user->id)->exists();
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(Diagnosis::class, 'case_id');
    }

    public function progressNotes(): HasMany
    {
        return $this->hasMany(ClinicalProgressNote::class, 'clinical_case_id')
            ->orderByDesc('created_at');
    }

    public function doseAdministrations(): HasMany
    {
        return $this->hasMany(DoseAdministration::class, 'case_id')
            ->orderByDesc('created_at');
    }

    public function medicationOrders(): HasMany
    {
        return $this->hasMany(MedicationOrder::class, 'case_id')
            ->orderByDesc('created_at');
    }

    public function careTasks(): HasMany
    {
        return $this->hasMany(ClinicalCareTask::class, 'case_id')
            ->orderBy('due_date')
            ->orderBy('due_time');
    }

    public function scheduledDoses(): HasMany
    {
        return $this->hasMany(ScheduledDose::class, 'case_id')
            ->orderBy('scheduled_at');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class, 'case_id')
            ->orderByDesc('visit_date');
    }

    public function salesInvoices(): HasMany
    {
        return $this->hasMany(SalesInvoice::class, 'case_id')
            ->orderByDesc('invoice_date')
            ->orderByDesc('created_at');
    }

    public function isOpen(): bool
    {
        return $this->status->isActive();
    }
}
