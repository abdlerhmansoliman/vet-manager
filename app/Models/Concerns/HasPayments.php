<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\PaymentDirection;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasPayments
{
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable')
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at');
    }

    public function remainingAmount(): string
    {
        $remaining = bcsub((string) $this->total_amount, (string) $this->paid_amount, 4);

        return bccomp($remaining, '0.0000', 4) > 0 ? $remaining : '0.0000';
    }

    public function canAcceptPayments(): bool
    {
        return true;
    }

    public function cannotAcceptPaymentsMessage(): string
    {
        return __('Payments cannot be recorded in the current status.');
    }

    abstract public function paymentDirection(): PaymentDirection;

    public function syncPaymentTotals(string $addedAmount): void
    {
        $newPaid = bcadd((string) $this->paid_amount, $addedAmount, 4);
        $newStatus = bccomp($newPaid, (string) $this->total_amount, 4) >= 0
            ? PaymentStatus::Paid
            : PaymentStatus::Partial;

        $this->update([
            'paid_amount' => $newPaid,
            'payment_status' => $newStatus,
        ]);
    }
}
