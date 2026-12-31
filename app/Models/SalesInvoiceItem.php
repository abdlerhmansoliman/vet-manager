<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SalesInvoiceItemType;
use App\Enums\TaxType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SalesInvoiceItem extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'tenant';

    protected $table = 'sales_invoice_items';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'sales_invoice_id',
        'item_type',
        'billable_type',
        'billable_id',
        'product_id',
        'clinic_service_id',
        'description',
        'quantity',
        'unit_label',
        'unit_price',
        'tax_id',
        'tax_name',
        'tax_type',
        'tax_rate',
        'tax_amount',
        'line_subtotal',
        'line_total',
        'deducts_inventory',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_type' => SalesInvoiceItemType::class,
            'quantity' => 'string',
            'unit_price' => 'string',
            'tax_type' => TaxType::class,
            'tax_rate' => 'string',
            'tax_amount' => 'string',
            'line_subtotal' => 'string',
            'line_total' => 'string',
            'deducts_inventory' => 'boolean',
        ];
    }

    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function billable(): MorphTo
    {
        return $this->morphTo();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(InventoryProduct::class, 'product_id');
    }

    public function clinicService(): BelongsTo
    {
        return $this->belongsTo(ClinicService::class, 'clinic_service_id');
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    public function billables(): HasMany
    {
        return $this->hasMany(SalesInvoiceItemBillable::class, 'sales_invoice_item_id');
    }
}
