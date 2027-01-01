<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockSourceType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InventoryBatch extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'tenant';

    protected $table = 'inventory_batches';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'product_id',
        'source_type',
        'batch_number',
        'expiration_date',
        'cost_per_base_unit',
        'initial_base_quantity',
        'current_base_balance',
        'expiry_notified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_type' => StockSourceType::class,
            'expiration_date' => 'date',
            'cost_per_base_unit' => 'string',
            'initial_base_quantity' => 'string',
            'current_base_balance' => 'string',
            'expiry_notified_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function containers(): HasMany
    {
        return $this->hasMany(InventoryContainer::class, 'batch_id');
    }
}
