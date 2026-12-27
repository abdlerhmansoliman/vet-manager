<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingScope;
use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Discount extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'discounts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'name',
        'type',
        'value',
        'scope',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DiscountType::class,
            'value' => 'string',
            'scope' => BillingScope::class,
            'is_active' => 'boolean',
        ];
    }
}
