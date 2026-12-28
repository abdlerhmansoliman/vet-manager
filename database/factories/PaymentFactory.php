<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payable_type' => 'purchase_invoice',
            'payable_id' => PurchaseInvoice::factory(),
            'direction' => PaymentDirection::Out,
            'amount' => '100.0000',
            'payment_date' => now()->format('Y-m-d'),
            'payment_method' => PaymentMethod::Cash,
            'reference_number' => null,
            'notes' => null,
            'recorded_by_user_id' => User::factory(),
        ];
    }
}
