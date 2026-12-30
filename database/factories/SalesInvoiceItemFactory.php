<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SalesInvoiceItemType;
use App\Enums\TaxType;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesInvoiceItem>
 */
class SalesInvoiceItemFactory extends Factory
{
    protected $model = SalesInvoiceItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sales_invoice_id' => SalesInvoice::factory(),
            'item_type' => SalesInvoiceItemType::Service,
            'description' => fake()->words(3, true),
            'quantity' => '1.0000',
            'unit_label' => 'service',
            'unit_price' => '100.0000',
            'tax_type' => TaxType::Percentage,
            'tax_rate' => '0.0000',
            'tax_amount' => '0.0000',
            'line_subtotal' => '100.0000',
            'line_total' => '100.0000',
            'deducts_inventory' => false,
        ];
    }
}
