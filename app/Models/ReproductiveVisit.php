<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PregnancyCheckResult;
use App\Enums\UterineEdemaGrade;
use App\Enums\UterineTone;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReproductiveVisit extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'reproductive_visits';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'reproductive_case_id',
        'visit_number',
        'visit_date',
        'vet_id',
        'pregnancy_check',
        'right_ovary',
        'left_ovary',
        'uterine_edema',
        'cervix',
        'uterine_tone',
        'uterus',
        'insemination_time_advice',
        'medications_notes',
        'notes',
        'next_visit_date',
        'is_signed',
        'signed_at',
        'signed_by',
        'is_placeholder',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visit_number' => 'integer',
            'visit_date' => 'datetime',
            'pregnancy_check' => PregnancyCheckResult::class,
            'uterine_edema' => UterineEdemaGrade::class,
            'cervix' => 'array',
            'uterine_tone' => UterineTone::class,
            'insemination_time_advice' => 'array',
            'next_visit_date' => 'date',
            'is_signed' => 'boolean',
            'signed_at' => 'datetime',
            'is_placeholder' => 'boolean',
        ];
    }

    public function reproductiveCase(): BelongsTo
    {
        return $this->belongsTo(ReproductiveCase::class, 'reproductive_case_id');
    }

    public function veterinarian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function signedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function doseAdministrations(): HasMany
    {
        return $this->hasMany(DoseAdministration::class, 'reproductive_visit_id')
            ->orderByDesc('created_at');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }
}
