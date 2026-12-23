<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicServiceCategory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClinicService extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'clinic_services';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'name',
        'code',
        'category',
        'default_price',
        'is_active',
        'description',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => ClinicServiceCategory::class,
            'default_price' => 'string',
            'is_active' => 'boolean',
        ];
    }

    public function careTasks(): HasMany
    {
        return $this->hasMany(ClinicalCareTask::class, 'clinic_service_id');
    }
}
