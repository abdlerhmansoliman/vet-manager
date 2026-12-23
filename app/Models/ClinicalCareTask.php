<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CareTaskRecurrence;
use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClinicalCareTask extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'clinical_care_tasks';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'case_id',
        'patient_id',
        'clinic_service_id',
        'assigned_to_user_id',
        'created_by_user_id',
        'recurrence_group_id',
        'recurrence',
        'sequence_number',
        'total_occurrences',
        'title',
        'category',
        'due_date',
        'due_time',
        'unit_price',
        'status',
        'completed_at',
        'completed_by_user_id',
        'completion_notes',
        'linked_visit_id',
        'skipped_at',
        'skipped_by_user_id',
        'skip_reason',
        'notes',
        'reminder_sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ClinicServiceCategory::class,
            'recurrence' => CareTaskRecurrence::class,
            'status' => CareTaskStatus::class,
            'due_date' => 'date',
            'unit_price' => 'string',
            'sequence_number' => 'integer',
            'total_occurrences' => 'integer',
            'completed_at' => 'datetime',
            'skipped_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }

    public function clinicalCase(): BelongsTo
    {
        return $this->belongsTo(ClinicalCase::class, 'case_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ClinicService::class, 'clinic_service_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    public function skippedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'skipped_by_user_id');
    }

    public function linkedVisit(): BelongsTo
    {
        return $this->belongsTo(Visit::class, 'linked_visit_id');
    }

    public function isOverdue(?string $todayDate = null): bool
    {
        if ($this->status !== CareTaskStatus::Pending || $this->due_date === null) {
            return false;
        }

        $today = $todayDate ?? now()->toDateString();

        return $this->due_date->toDateString() < $today;
    }
}
