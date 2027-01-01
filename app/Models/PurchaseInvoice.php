<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\InvoiceReturnStatus;
use App\Enums\PaymentDirection;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Models\Concerns\HasPayments;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseInvoice extends Model
{
    use HasFactory, HasPayments, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'purchase_invoices';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'invoice_number',
        'supplier_invoice_number',
        'supplier_id',
        'invoice_date',
        'due_date',
        'status',
        'return_status',
        'subtotal',
        'discount_id',
        'discount_type',
        'discount_value',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'returned_amount',
        'paid_amount',
        'payment_status',
        'notes',
        'created_by_user_id',
        'posted_by_user_id',
        'posted_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'status' => PurchaseInvoiceStatus::class,
            'return_status' => InvoiceReturnStatus::class,
            'discount_type' => DiscountType::class,
            'subtotal' => 'string',
            'discount_value' => 'string',
            'discount_amount' => 'string',
            'tax_amount' => 'string',
            'total_amount' => 'string',
            'returned_amount' => 'string',
            'paid_amount' => 'string',
            'payment_status' => PaymentStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class, 'discount_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceItem::class, 'purchase_invoice_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(InvoiceReturn::class, 'purchase_invoice_id');
    }

    public function netTotalAmount(): string
    {
        $net = bcsub((string) $this->total_amount, (string) ($this->returned_amount ?? '0.0000'), 4);

        return bccomp($net, '0.0000', 4) > 0 ? $net : '0.0000';
    }

    public function remainingAmount(): string
    {
        $remaining = bcsub($this->netTotalAmount(), (string) $this->paid_amount, 4);

        return bccomp($remaining, '0.0000', 4) > 0 ? $remaining : '0.0000';
    }

    public function syncPaymentTotals(string $addedAmount): void
    {
        $newPaid = bcadd((string) $this->paid_amount, $addedAmount, 4);
        $newStatus = bccomp($newPaid, $this->netTotalAmount(), 4) >= 0
            ? PaymentStatus::Paid
            : PaymentStatus::Partial;

        $this->update([
            'paid_amount' => $newPaid,
            'payment_status' => $newStatus,
        ]);
    }

    public function paymentDirection(): PaymentDirection
    {
        return PaymentDirection::Out;
    }

    public function canAcceptPayments(): bool
    {
        return $this->status === PurchaseInvoiceStatus::Posted;
    }

    public function cannotAcceptPaymentsMessage(): string
    {
        return __('Payments can only be recorded for posted purchase invoices.');
    }
}
