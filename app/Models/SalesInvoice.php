<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\PaymentDirection;
use App\Enums\PaymentStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesInvoiceType;
use App\Models\Concerns\HasPayments;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SalesInvoice extends Model
{
    use HasFactory, HasPayments, HasUuids, SoftDeletes;

    protected $connection = 'tenant';

    protected $table = 'sales_invoices';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'invoice_number',
        'sale_type',
        'client_id',
        'customer_name',
        'customer_phone',
        'patient_id',
        'case_id',
        'reproductive_case_id',
        'invoice_date',
        'due_date',
        'status',
        'subtotal',
        'discount_id',
        'discount_type',
        'discount_value',
        'discount_amount',
        'tax_amount',
        'total_amount',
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
            'sale_type' => SalesInvoiceType::class,
            'status' => SalesInvoiceStatus::class,
            'discount_type' => DiscountType::class,
            'subtotal' => 'string',
            'discount_value' => 'string',
            'discount_amount' => 'string',
            'tax_amount' => 'string',
            'total_amount' => 'string',
            'paid_amount' => 'string',
            'payment_status' => PaymentStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function clinicalCase(): BelongsTo
    {
        return $this->belongsTo(ClinicalCase::class, 'case_id');
    }

    public function reproductiveCase(): BelongsTo
    {
        return $this->belongsTo(ReproductiveCase::class, 'reproductive_case_id');
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class, 'discount_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class, 'sales_invoice_id');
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
        return PaymentDirection::In;
    }

    public function canAcceptPayments(): bool
    {
        return $this->status === SalesInvoiceStatus::Posted;
    }

    public function cannotAcceptPaymentsMessage(): string
    {
        return __('Payments can only be recorded for posted sales invoices.');
    }

    public function displayCustomerName(): string
    {
        return $this->client?->name ?? ($this->customer_name ?: __('Walk-in Customer'));
    }
}
