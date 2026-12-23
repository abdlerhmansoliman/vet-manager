<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MedicationFrequency;
use App\Enums\MedicationOrderStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicationOrder extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'medication_orders';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'case_id',
        'patient_id',
        'product_id',
        'prescribed_by_user_id',
        'dose_amount_base_units',
        'route',
        'frequency',
        'interval_hours',
        'duration_days',
        'total_doses',
        'started_at',
        'status',
        'discontinued_at',
        'discontinued_by_user_id',
        'discontinuation_reason',
        'instructions',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'dose_amount_base_units' => 'string',
            'frequency' => MedicationFrequency::class,
            'status' => MedicationOrderStatus::class,
            'interval_hours' => 'integer',
            'duration_days' => 'integer',
            'total_doses' => 'integer',
            'started_at' => 'datetime',
            'discontinued_at' => 'datetime',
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function prescribedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prescribed_by_user_id');
    }

    public function discontinuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discontinued_by_user_id');
    }

    public function scheduledDoses(): HasMany
    {
        return $this->hasMany(ScheduledDose::class, 'medication_order_id')
            ->orderBy('sequence_number');
    }
}
