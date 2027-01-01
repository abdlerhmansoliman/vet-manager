<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QtyAdjustmentType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QtyAdjustment extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'tenant';

    protected $table = 'qty_adjustments';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'product_id',
        'inventory_batch_id',
        'adjustment_type',
        'batch_number',
        'expiration_date',
        'containers_count',
        'base_quantity_per_container',
        'total_base_quantity',
        'unit_cost',
        'reason',
        'recorded_by_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'adjustment_type' => QtyAdjustmentType::class,
            'expiration_date' => 'date',
            'containers_count' => 'integer',
            'base_quantity_per_container' => 'string',
            'total_base_quantity' => 'string',
            'unit_cost' => 'string',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function inventoryBatch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
