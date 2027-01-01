<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaxType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceReturnItem extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'tenant';

    protected $table = 'invoice_return_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'invoice_return_id',
        'purchase_invoice_item_id',
        'sales_invoice_item_id',
        'product_id',
        'inventory_batch_id',
        'batch_number',
        'expiration_date',
        'description',
        'containers_count',
        'quantity',
        'base_quantity_per_container',
        'unit_price',
        'discount_amount',
        'tax_id',
        'tax_name',
        'tax_type',
        'tax_rate',
        'tax_amount',
        'line_subtotal',
        'line_total',
        'affects_inventory',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expiration_date' => 'date',
            'containers_count' => 'integer',
            'quantity' => 'string',
            'base_quantity_per_container' => 'string',
            'unit_price' => 'string',
            'discount_amount' => 'string',
            'tax_type' => TaxType::class,
            'tax_rate' => 'string',
            'tax_amount' => 'string',
            'line_subtotal' => 'string',
            'line_total' => 'string',
            'affects_inventory' => 'boolean',
        ];
    }

    public function invoiceReturn(): BelongsTo
    {
        return $this->belongsTo(InvoiceReturn::class, 'invoice_return_id');
    }

    public function purchaseInvoiceItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceItem::class, 'purchase_invoice_item_id');
    }

    public function salesInvoiceItem(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceItem::class, 'sales_invoice_item_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function inventoryBatch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }
}
