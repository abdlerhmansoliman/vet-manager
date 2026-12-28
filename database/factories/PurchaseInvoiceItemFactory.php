<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\InventoryProduct;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseInvoiceItem>
 */
class PurchaseInvoiceItemFactory extends Factory
{
    protected $model = PurchaseInvoiceItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_invoice_id' => PurchaseInvoice::factory(),
            'product_id' => InventoryProduct::factory(),
            'batch_number' => 'LOT-'.fake()->numerify('######'),
            'expiration_date' => now()->addYear()->toDateString(),
            'containers_count' => 2,
            'base_quantity_per_container' => '100.0000',
            'unit_price' => '50.0000',
            'tax_id' => null,
            'tax_name' => null,
            'tax_rate' => '0.0000',
            'tax_amount' => '0.0000',
            'line_subtotal' => '100.0000',
            'line_total' => '100.0000',
        ];
    }
}
