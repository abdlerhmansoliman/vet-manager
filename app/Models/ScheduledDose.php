<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScheduledDoseStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledDose extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'tenant';

    protected $table = 'scheduled_doses';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'medication_order_id',
        'case_id',
        'patient_id',
        'product_id',
        'sequence_number',
        'scheduled_at',
        'status',
        'dose_administration_id',
        'administered_at',
        'administered_by_user_id',
        'skipped_at',
        'skipped_by_user_id',
        'skip_reason',
        'reminder_sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ScheduledDoseStatus::class,
            'sequence_number' => 'integer',
            'scheduled_at' => 'datetime',
            'administered_at' => 'datetime',
            'skipped_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }

    public function medicationOrder(): BelongsTo
    {
        return $this->belongsTo(MedicationOrder::class, 'medication_order_id');
    }

    public function clinicalCase(): BelongsTo
    {
        return $this->belongsTo(ClinicalCase::class, 'case_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function doseAdministration(): BelongsTo
    {
        return $this->belongsTo(DoseAdministration::class, 'dose_administration_id');
    }

    public function administeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administered_by_user_id');
    }

    public function skippedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'skipped_by_user_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === ScheduledDoseStatus::Pending
            && $this->scheduled_at !== null
            && $this->scheduled_at->isPast();
    }
}
