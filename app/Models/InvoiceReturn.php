<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\PaymentDirection;
use App\Enums\PaymentStatus;
use App\Enums\ReturnMode;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Models\Concerns\HasPayments;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class InvoiceReturn extends Model
{
    use HasFactory, HasPayments, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'invoice_returns';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'return_number',
        'return_type',
        'return_mode',
        'purchase_invoice_id',
        'sales_invoice_id',
        'supplier_id',
        'client_id',
        'customer_name',
        'customer_phone',
        'return_date',
        'status',
        'subtotal',
        'discount_id',
        'discount_type',
        'discount_value',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'credit_applied_amount',
        'refundable_amount',
        'paid_amount',
        'payment_status',
        'reason',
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
            'return_type' => ReturnType::class,
            'return_mode' => ReturnMode::class,
            'return_date' => 'date',
            'status' => ReturnStatus::class,
            'discount_type' => DiscountType::class,
            'subtotal' => 'string',
            'discount_value' => 'string',
            'discount_amount' => 'string',
            'tax_amount' => 'string',
            'total_amount' => 'string',
            'credit_applied_amount' => 'string',
            'refundable_amount' => 'string',
            'paid_amount' => 'string',
            'payment_status' => PaymentStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class, 'discount_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceReturnItem::class, 'invoice_return_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by_user_id');
    }

    public function paymentDirection(): PaymentDirection
    {
        return $this->return_type === ReturnType::Purchase
            ? PaymentDirection::In
            : PaymentDirection::Out;
    }

    public function remainingAmount(): string
    {
        $remaining = bcsub((string) $this->refundable_amount, (string) $this->paid_amount, 4);

        return bccomp($remaining, '0.0000', 4) > 0 ? $remaining : '0.0000';
    }

    public function syncPaymentTotals(string $addedAmount): void
    {
        $newPaid = bcadd((string) $this->paid_amount, $addedAmount, 4);
        $newStatus = bccomp($newPaid, (string) $this->refundable_amount, 4) >= 0
            ? PaymentStatus::Paid
            : PaymentStatus::Partial;

        $this->update([
            'paid_amount' => $newPaid,
            'payment_status' => $newStatus,
        ]);
    }

    public function canAcceptPayments(): bool
    {
        return $this->status === ReturnStatus::Posted
            && bccomp((string) $this->refundable_amount, '0.0000', 4) > 0;
    }

    public function cannotAcceptPaymentsMessage(): string
    {
        if ($this->status !== ReturnStatus::Posted) {
            return __('Refund payments can only be recorded for posted returns.');
        }

        return __('This return was fully offset against the original invoice and has no refundable balance.');
    }
}
