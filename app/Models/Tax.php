<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingScope;
use App\Enums\TaxType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tax extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'taxes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'name',
        'type',
        'rate',
        'scope',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TaxType::class,
            'rate' => 'string',
            'scope' => BillingScope::class,
            'is_active' => 'boolean',
        ];
    }
}
