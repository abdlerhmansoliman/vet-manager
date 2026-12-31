<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesInvoiceItemBillable extends Model
{
    use HasUuids;

    protected $connection = 'tenant';

    protected $table = 'sales_invoice_item_billables';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'sales_invoice_item_id',
        'billable_type',
        'billable_id',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceItem::class, 'sales_invoice_item_id');
    }
}
