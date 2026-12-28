<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPaymentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Model $payable, array $data, User $actor): Payment
    {
        return DB::connection('tenant')->transaction(function () use ($payable, $data, $actor): Payment {
            $locked = $payable::query()
                ->whereKey($payable->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->canAcceptPayments()) {
                throw ValidationException::withMessages([
                    'status' => [$locked->cannotAcceptPaymentsMessage()],
                ]);
            }

            $amount = bcadd((string) $data['amount'], '0', 4);
            if (bccomp($amount, '0.0000', 4) <= 0) {
                throw ValidationException::withMessages([
                    'amount' => [__('Payment amount must be greater than zero.')],
                ]);
            }

            $remaining = $locked->remainingAmount();
            if (bccomp($amount, $remaining, 4) > 0) {
                throw ValidationException::withMessages([
                    'amount' => [__('Payment amount exceeds remaining invoice balance (:remaining).', [
                        'remaining' => number_format((float) $remaining, 2, '.', ''),
                    ])],
                ]);
            }

            /** @var Payment $payment */
            $payment = $locked->payments()->create([
                'direction' => $locked->paymentDirection()->value,
                'amount' => $amount,
                'payment_date' => $data['payment_date'],
                'payment_method' => $data['payment_method'],
                'reference_number' => isset($data['reference_number']) && trim((string) $data['reference_number']) !== ''
                    ? trim((string) $data['reference_number'])
                    : null,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
                'recorded_by_user_id' => $actor->id,
            ]);

            $locked->syncPaymentTotals($amount);

            return $payment->load('recordedBy');
        });
    }
}
