<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaxType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseInvoiceItem extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'tenant';

    protected $table = 'purchase_invoice_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'purchase_invoice_id',
        'product_id',
        'batch_number',
        'expiration_date',
        'containers_count',
        'base_quantity_per_container',
        'unit_price',
        'tax_id',
        'tax_name',
        'tax_type',
        'tax_rate',
        'tax_amount',
        'line_subtotal',
        'line_total',
        'inventory_batch_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'containers_count' => 'integer',
            'base_quantity_per_container' => 'string',
            'unit_price' => 'string',
            'tax_type' => TaxType::class,
            'tax_rate' => 'string',
            'tax_amount' => 'string',
            'line_subtotal' => 'string',
            'line_total' => 'string',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function inventoryBatch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(InvoiceReturnItem::class, 'purchase_invoice_item_id');
    }
}
