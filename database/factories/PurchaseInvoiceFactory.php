<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseInvoice>
 */
class PurchaseInvoiceFactory extends Factory
{
    protected $model = PurchaseInvoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_number' => 'PINV-'.now()->format('Y').'-'.fake()->unique()->numerify('####'),
            'supplier_invoice_number' => fake()->optional()->bothify('SUP-####'),
            'supplier_id' => Supplier::factory(),
            'invoice_date' => now()->toDateString(),
            'due_date' => null,
            'status' => PurchaseInvoiceStatus::Draft,
            'subtotal' => '0.0000',
            'discount_id' => null,
            'discount_type' => null,
            'discount_value' => '0.0000',
            'discount_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'total_amount' => '0.0000',
            'paid_amount' => '0.0000',
            'payment_status' => PaymentStatus::Unpaid,
            'notes' => null,
            'created_by_user_id' => User::factory(),
        ];
    }
}
