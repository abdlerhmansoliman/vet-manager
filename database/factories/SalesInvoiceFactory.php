<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Enums\SalesInvoiceStatus;
use App\Models\Client;
use App\Models\SalesInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesInvoice>
 */
class SalesInvoiceFactory extends Factory
{
    protected $model = SalesInvoice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_number' => 'SINV-'.now()->format('Y').'-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'client_id' => Client::factory(),
            'invoice_date' => now()->toDateString(),
            'status' => SalesInvoiceStatus::Draft,
            'subtotal' => '0.0000',
            'discount_value' => '0.0000',
            'discount_amount' => '0.0000',
            'tax_amount' => '0.0000',
            'total_amount' => '0.0000',
            'paid_amount' => '0.0000',
            'payment_status' => PaymentStatus::Unpaid,
            'created_by_user_id' => User::factory(),
        ];
    }
}
