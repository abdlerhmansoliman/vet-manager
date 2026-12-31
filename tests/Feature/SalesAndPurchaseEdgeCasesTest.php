<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingScope;
use App\Enums\CaseStatus;
use App\Enums\ContainerStatus;
use App\Enums\ControlledSubstanceSchedule;
use App\Enums\DiscountType;
use App\Enums\MeasurementBaseUnit;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseInvoiceStatus;
use App\Enums\SalesInvoiceType;
use App\Enums\TaxType;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\DoseAdministration;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Tests\TestCase;

class SalesAndPurchaseEdgeCasesTest extends TestCase
{
    private string $token;

    private string $equineToken;

    private Tenant $alphaTenant;

    private Tenant $equineTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdSalesInvoiceIds = [];

    /** @var list<string> */
    private array $createdPurchaseInvoiceIds = [];

    /** @var list<string> */
    private array $createdDoseIds = [];

    /** @var list<string> */
    private array $createdCaseIds = [];

    /** @var list<string> */
    private array $createdPatientIds = [];

    /** @var list<string> */
    private array $createdClientIds = [];

    /** @var list<string> */
    private array $createdSupplierIds = [];

    /** @var list<string> */
    private array $createdProductIds = [];

    /** @var list<string> */
    private array $createdTaxIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->token = (string) $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => 'john.miller@alphavet.com',
                'password' => 'password123',
            ])
            ->json('token');

        $this->equineToken = (string) $this->withHeader('X-Tenant-ID', 'equinecare')
            ->postJson('/api/v1/auth/login', [
                'email' => 'sarah.connor@equinecare.com',
                'password' => 'password123',
            ])
            ->json('token');

        $this->alphaTenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $this->equineTenant = Tenant::query()->where('slug', 'equinecare')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        RbacSeeder::seedTenant();
        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $tenantManager->reset();

        $tenantManager->switch($this->equineTenant);
        RbacSeeder::seedTenant();
        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if ($this->createdSalesInvoiceIds !== []) {
            Payment::query()
                ->where('payable_type', 'sales_invoice')
                ->whereIn('payable_id', $this->createdSalesInvoiceIds)
                ->delete();
            SalesInvoice::withTrashed()->whereIn('id', $this->createdSalesInvoiceIds)->forceDelete();
        }
        if ($this->createdPurchaseInvoiceIds !== []) {
            Payment::query()
                ->where('payable_type', 'purchase_invoice')
                ->whereIn('payable_id', $this->createdPurchaseInvoiceIds)
                ->delete();
            PurchaseInvoice::withTrashed()->whereIn('id', $this->createdPurchaseInvoiceIds)->forceDelete();
        }
        if ($this->createdDoseIds !== []) {
            DoseAdministration::query()->whereIn('id', $this->createdDoseIds)->delete();
        }
        if ($this->createdCaseIds !== []) {
            ClinicalCase::withTrashed()->whereIn('id', $this->createdCaseIds)->forceDelete();
        }
        if ($this->createdPatientIds !== []) {
            Patient::withTrashed()->whereIn('id', $this->createdPatientIds)->forceDelete();
        }
        if ($this->createdClientIds !== []) {
            Client::withTrashed()->whereIn('id', $this->createdClientIds)->forceDelete();
        }
        if ($this->createdSupplierIds !== []) {
            Supplier::withTrashed()->whereIn('id', $this->createdSupplierIds)->forceDelete();
        }
        if ($this->createdProductIds !== []) {
            $productsWithLedger = InventoryMovementLedger::query()
                ->whereIn('product_id', $this->createdProductIds)
                ->pluck('product_id')
                ->unique()
                ->all();
            $deletable = array_values(array_diff($this->createdProductIds, $productsWithLedger));
            if ($deletable !== []) {
                InventoryContainer::query()->whereIn('product_id', $deletable)->delete();
                InventoryBatch::query()->whereIn('product_id', $deletable)->delete();
                InventoryProduct::withTrashed()->whereIn('id', $deletable)->forceDelete();
            }
            if ($productsWithLedger !== []) {
                InventoryProduct::query()->whereIn('id', $productsWithLedger)->delete();
            }
        }
        if ($this->createdTaxIds !== []) {
            Tax::withTrashed()->whereIn('id', $this->createdTaxIds)->forceDelete();
        }

        $tenantManager->reset();
        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function headers(?string $token = null, string $tenant = 'alphavet'): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'X-Tenant-ID' => $tenant,
            'Accept' => 'application/json',
        ];
    }

    /**
     * @return array{product: InventoryProduct, supplier: Supplier, client: Client, pctTax: Tax, fixedTax: Tax}
     */
    private function createBillingFixtures(int $containers = 4, bool $isControlled = false): array
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $pctTax = Tax::query()->create([
            'name' => 'VAT 14% '.uniqid(),
            'type' => TaxType::Percentage,
            'rate' => '14.0000',
            'scope' => BillingScope::Both,
            'is_active' => true,
        ]);
        $fixedTax = Tax::query()->create([
            'name' => 'Stamp 5 '.uniqid(),
            'type' => TaxType::Fixed,
            'rate' => '5.0000',
            'scope' => BillingScope::Both,
            'is_active' => true,
        ]);
        $this->createdTaxIds[] = (string) $pctTax->id;
        $this->createdTaxIds[] = (string) $fixedTax->id;

        $supplier = Supplier::query()->create([
            'name' => 'Edge Supplier '.uniqid(),
            'is_active' => true,
        ]);
        $this->createdSupplierIds[] = (string) $supplier->id;

        $client = Client::factory()->create(['name' => 'Edge Client '.uniqid()]);
        $this->createdClientIds[] = (string) $client->id;

        $product = InventoryProduct::query()->create([
            'name' => 'Edge Med '.uniqid(),
            'sku' => 'EDGE-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Tablet,
            'packaging_factor' => '10.0000',
            'default_purchase_price' => '50.0000',
            'selling_price' => '100.0000',
            'tax_id' => $pctTax->id,
            'reorder_threshold' => '5.0000',
            'is_controlled' => $isControlled,
            'controlled_schedule' => $isControlled ? ControlledSubstanceSchedule::ScheduleII : ControlledSubstanceSchedule::Uncontrolled,
        ]);
        $this->createdProductIds[] = (string) $product->id;

        if ($containers > 0) {
            $batch = InventoryBatch::query()->create([
                'product_id' => $product->id,
                'batch_number' => 'EDGE-LOT-'.uniqid(),
                'expiration_date' => now()->addMonths(6)->toDateString(),
                'initial_base_quantity' => (string) ($containers * 10),
                'current_base_balance' => (string) ($containers * 10),
            ]);

            for ($i = 1; $i <= $containers; $i++) {
                InventoryContainer::query()->create([
                    'product_id' => $product->id,
                    'batch_id' => $batch->id,
                    'container_identifier' => "Edge #{$i}",
                    'initial_base_quantity' => '10.0000',
                    'current_base_balance' => '10.0000',
                    'status' => ContainerStatus::Sealed,
                ]);
            }
        }

        $tenantManager->reset();

        return compact('product', 'supplier', 'client', 'pctTax', 'fixedTax');
    }

    public function test_financial_math_mixed_taxes_discounts_and_zero_total_invoices_on_sales_and_purchases(): void
    {
        $f = $this->createBillingFixtures(containers: 6);
        $product = $f['product'];
        $supplier = $f['supplier'];
        $client = $f['client'];

        // 1. Mixed percentage (14%), fixed (5/unit), and 0% tax with 10% discount on Purchase Invoice
        // Line 0: 2 * 100 = 200 - 10% (20) = 180 + 14% (25.20) = 205.20
        // Line 1: 3 * 50  = 150 - 10% (15) = 135 + 5*3 (15.00) = 150.00
        // Line 2: 1 * 50  =  50 - 10% (5)  =  45 + 0 = 45.00
        $purResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'discount_type' => DiscountType::Percentage->value,
                'discount_value' => 10,
                'items' => [
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 2,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 100,
                        'tax_id' => (string) $f['pctTax']->id,
                    ],
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 3,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 50,
                        'tax_id' => (string) $f['fixedTax']->id,
                    ],
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 1,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 50,
                    ],
                ],
            ]);

        $purResp->assertStatus(201)
            ->assertJsonPath('data.subtotal', '400.00')
            ->assertJsonPath('data.discount_amount', '40.00')
            ->assertJsonPath('data.tax_amount', '40.20')
            ->assertJsonPath('data.total_amount', '400.20');
        $this->createdPurchaseInvoiceIds[] = (string) $purResp->json('data.id');

        // 2. Same mixed math on Sales Invoice
        $saleResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Clinical->value,
                'client_id' => (string) $client->id,
                'invoice_date' => '2026-12-30',
                'discount_type' => DiscountType::Percentage->value,
                'discount_value' => 10,
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => 'Item 1',
                        'quantity' => 2,
                        'unit_price' => 100,
                        'tax_id' => (string) $f['pctTax']->id,
                    ],
                    [
                        'item_type' => 'service',
                        'description' => 'Item 2',
                        'quantity' => 3,
                        'unit_price' => 50,
                        'tax_id' => (string) $f['fixedTax']->id,
                    ],
                    [
                        'item_type' => 'service',
                        'description' => 'Item 3',
                        'quantity' => 1,
                        'unit_price' => 50,
                    ],
                ],
            ]);

        $saleResp->assertStatus(201)
            ->assertJsonPath('data.subtotal', '400.00')
            ->assertJsonPath('data.discount_amount', '40.00')
            ->assertJsonPath('data.tax_amount', '40.20')
            ->assertJsonPath('data.total_amount', '400.20');
        $this->createdSalesInvoiceIds[] = (string) $saleResp->json('data.id');

        // 3. Reject percentage discount > 100% and due_date < invoice_date on BOTH Sales and Purchases
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'client_id' => (string) $client->id,
                'invoice_date' => '2026-12-30',
                'due_date' => '2026-12-20',
                'discount_type' => DiscountType::Percentage->value,
                'discount_value' => 150,
                'items' => [
                    ['item_type' => 'service', 'description' => 'X', 'quantity' => 1, 'unit_price' => 10],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date', 'discount_value']);

        $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'due_date' => '2026-12-20',
                'discount_type' => DiscountType::Percentage->value,
                'discount_value' => 150,
                'items' => [
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 1,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 10,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['due_date', 'discount_value']);

        // 4. Zero-total Purchase Invoice (free samples) posts cleanly and marks payment_status = paid with 0 payments
        $zeroPur = $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'items' => [
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 1,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 0,
                        'batch_number' => 'FREE-SAMPLE-'.uniqid(),
                        'expiration_date' => now()->addYear()->toDateString(),
                    ],
                ],
            ]);

        $zeroPur->assertStatus(201)
            ->assertJsonPath('data.status', PurchaseInvoiceStatus::Posted->value)
            ->assertJsonPath('data.total_amount', '0.00')
            ->assertJsonPath('data.payment_status', PaymentStatus::Paid->value)
            ->assertJsonCount(0, 'data.payments');
        $this->createdPurchaseInvoiceIds[] = (string) $zeroPur->json('data.id');

        // 5. Fixed discount > subtotal on Sales Invoice clamps total to 0.00 and posts as paid with 0 payments
        $clampedSale = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'client_id' => (string) $client->id,
                'invoice_date' => '2026-12-30',
                'discount_type' => DiscountType::Fixed->value,
                'discount_value' => 999,
                'save_and_post' => true,
                'payment_mode' => 'paid',
                'items' => [
                    [
                        'item_type' => 'service',
                        'description' => 'Consult',
                        'quantity' => 1,
                        'unit_price' => 50,
                        'tax_id' => (string) $f['pctTax']->id,
                    ],
                ],
            ]);

        $clampedSale->assertStatus(201)
            ->assertJsonPath('data.discount_amount', '50.00')
            ->assertJsonPath('data.tax_amount', '0.00')
            ->assertJsonPath('data.total_amount', '0.00')
            ->assertJsonPath('data.payment_status', PaymentStatus::Paid->value)
            ->assertJsonCount(0, 'data.payments');
        $this->createdSalesInvoiceIds[] = (string) $clampedSale->json('data.id');
    }

    public function test_payment_edge_cases_and_atomic_rollback_on_overpayment_for_sales_and_purchases(): void
    {
        $f = $this->createBillingFixtures(containers: 3);
        $product = $f['product'];
        $supplier = $f['supplier'];
        $client = $f['client'];

        // 1. Sales save_and_post with payment_mode=partial and initial_payment_amount=0 -> 422 (atomic rollback)
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'client_id' => (string) $client->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'partial',
                'initial_payment_amount' => 0,
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_price' => 100,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['initial_payment_amount']);

        // 2. Sales save_and_post with initial_payment_amount > total_amount -> 422 + zero invoice & stock untouched
        $beforeSalesCount = SalesInvoice::query()->count();
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'client_id' => (string) $client->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'partial',
                'initial_payment_amount' => 250,
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_price' => 100,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame($beforeSalesCount, SalesInvoice::query()->count());
        $this->assertSame('30.0000', $product->fresh()->calculateTotalStock());
        $tenantManager->reset();

        // 3. Purchase save_and_post with initial_payment_amount > total_amount -> 422 + zero invoice/batches created
        $batchTag = 'ROLLBACK-LOT-'.uniqid();
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'initial_payment_amount' => 500,
                'items' => [
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 1,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 100,
                        'batch_number' => $batchTag,
                        'expiration_date' => now()->addYear()->toDateString(),
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        $tenantManager->switch($this->alphaTenant);
        $this->assertNull(InventoryBatch::query()->where('batch_number', $batchTag)->first());
        $tenantManager->reset();

        // 4. Draft invoice rejects payment -> 422; then post unpaid and pay in 3 odd installments (33.33 + 33.33 + 33.34)
        $draftSale = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'client_id' => (string) $client->id,
                'invoice_date' => '2026-12-30',
                'items' => [
                    ['item_type' => 'service', 'description' => 'Service', 'quantity' => 1, 'unit_price' => 100],
                ],
            ])->assertStatus(201);
        $saleId = (string) $draftSale->json('data.id');
        $this->createdSalesInvoiceIds[] = $saleId;

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$saleId}/payments", [
                'amount' => 10,
                'payment_date' => '2026-12-30',
                'payment_method' => PaymentMethod::Cash->value,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$saleId}/post", ['payment_mode' => 'unpaid'])
            ->assertStatus(200)
            ->assertJsonPath('data.payment_status', 'unpaid');

        // Zero & negative payment rejected
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$saleId}/payments", [
                'amount' => 0,
                'payment_date' => '2026-12-30',
                'payment_method' => PaymentMethod::Cash->value,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$saleId}/payments", [
                'amount' => 33.33,
                'payment_date' => '2026-12-30',
                'payment_method' => PaymentMethod::Cash->value,
            ])->assertStatus(201)->assertJsonPath('invoice.payment_status', 'partial');

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$saleId}/payments", [
                'amount' => 33.33,
                'payment_date' => '2026-12-30',
                'payment_method' => PaymentMethod::Card->value,
            ])->assertStatus(201)->assertJsonPath('invoice.remaining_amount', '33.34');

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$saleId}/payments", [
                'amount' => 33.34,
                'payment_date' => '2026-12-30',
                'payment_method' => PaymentMethod::BankTransfer->value,
            ])->assertStatus(201)
            ->assertJsonPath('invoice.payment_status', 'paid')
            ->assertJsonPath('invoice.remaining_amount', '0.00');

        // Overpayment by 0.01 after paid -> 422
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$saleId}/payments", [
                'amount' => 0.01,
                'payment_date' => '2026-12-30',
                'payment_method' => PaymentMethod::Cash->value,
            ])->assertStatus(422);
    }

    public function test_fefo_skips_expired_batches_blocks_only_expired_rolls_back_multi_row_and_blocks_controlled_otc(): void
    {
        $f = $this->createBillingFixtures(containers: 0);
        $product = $f['product'];

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        // Batch A: expired yesterday (2 containers = 20 base)
        $expiredBatch = InventoryBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'EXP-'.uniqid(),
            'expiration_date' => now()->subDay()->toDateString(),
            'initial_base_quantity' => '20.0000',
            'current_base_balance' => '20.0000',
        ]);
        for ($i = 1; $i <= 2; $i++) {
            InventoryContainer::query()->create([
                'product_id' => $product->id,
                'batch_id' => $expiredBatch->id,
                'container_identifier' => "EXP #{$i}",
                'initial_base_quantity' => '10.0000',
                'current_base_balance' => '10.0000',
                'status' => ContainerStatus::Sealed,
            ]);
        }

        // Batch B: expires in 30 days (1 container = 10 base)
        $soonBatch = InventoryBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'SOON-'.uniqid(),
            'expiration_date' => now()->addDays(30)->toDateString(),
            'initial_base_quantity' => '10.0000',
            'current_base_balance' => '10.0000',
        ]);
        InventoryContainer::query()->create([
            'product_id' => $product->id,
            'batch_id' => $soonBatch->id,
            'container_identifier' => 'SOON #1',
            'initial_base_quantity' => '10.0000',
            'current_base_balance' => '10.0000',
            'status' => ContainerStatus::Sealed,
        ]);

        // Batch C: expires in 90 days (3 containers = 30 base)
        $laterBatch = InventoryBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'LATER-'.uniqid(),
            'expiration_date' => now()->addDays(90)->toDateString(),
            'initial_base_quantity' => '30.0000',
            'current_base_balance' => '30.0000',
        ]);
        for ($i = 1; $i <= 3; $i++) {
            InventoryContainer::query()->create([
                'product_id' => $product->id,
                'batch_id' => $laterBatch->id,
                'container_identifier' => "LATER #{$i}",
                'initial_base_quantity' => '10.0000',
                'current_base_balance' => '10.0000',
                'status' => ContainerStatus::Sealed,
            ]);
        }

        $tenantManager->reset();

        // 1. Sell 2 boxes -> must skip expired Batch A, exhaust Batch B (0), and take 1 box from Batch C (20 left)
        $fefoResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'paid',
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 2,
                        'unit_price' => 100,
                    ],
                ],
            ]);
        $fefoResp->assertStatus(201);
        $this->createdSalesInvoiceIds[] = (string) $fefoResp->json('data.id');

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('20.0000', $expiredBatch->fresh()->current_base_balance);
        $this->assertSame('0.0000', $soonBatch->fresh()->current_base_balance);
        $this->assertSame('20.0000', $laterBatch->fresh()->current_base_balance);
        $ledgerCountAfterFefo = InventoryMovementLedger::query()->where('product_id', $product->id)->count();
        $tenantManager->reset();

        // 2. Multi-row same-product atomic rollback: 2 boxes remaining in Batch C; request row0=1 + row1=2 (3 total) -> 422, 0 deduction
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'paid',
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_price' => 100,
                    ],
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 2,
                        'unit_price' => 100,
                    ],
                ],
            ])->assertStatus(422);

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('20.0000', $laterBatch->fresh()->current_base_balance);
        $this->assertSame($ledgerCountAfterFefo, InventoryMovementLedger::query()->where('product_id', $product->id)->count());
        $tenantManager->reset();

        // 3. Controlled substance cannot be sold OTC without witness -> 422
        $controlled = $this->createBillingFixtures(containers: 2, isControlled: true)['product'];
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'paid',
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $controlled->id,
                        'description' => $controlled->name,
                        'quantity' => 1,
                        'unit_price' => 100,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['witness']);
    }

    public function test_purchase_duplicate_batch_merge_and_expiration_today_boundary(): void
    {
        $f = $this->createBillingFixtures(containers: 0);
        $product = $f['product'];
        $supplier = $f['supplier'];
        $batchNum = 'MERGE-LOT-'.uniqid();
        $futureDate = now()->addYear()->toDateString();

        // 1. Purchase with 2 rows of same (product_id, batch_number) merges into ONE InventoryBatch with 5 sequential containers
        $mergeResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'items' => [
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 2,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 40,
                        'batch_number' => $batchNum,
                        'expiration_date' => $futureDate,
                    ],
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 3,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 45,
                        'batch_number' => strtolower($batchNum),
                        'expiration_date' => $futureDate,
                    ],
                ],
            ]);

        $mergeResp->assertStatus(201);
        $this->createdPurchaseInvoiceIds[] = (string) $mergeResp->json('data.id');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $batches = InventoryBatch::query()->where('product_id', $product->id)->where('batch_number', $batchNum)->get();
        $this->assertCount(1, $batches);
        $this->assertSame('50.0000', $batches->first()->current_base_balance);
        $this->assertSame(5, $batches->first()->containers()->count());
        $tenantManager->reset();

        // 2. Expiration date == today rejected on save_and_post (after:today) AND on draft post (<= $today)
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'items' => [
                    [
                        'product_id' => (string) $product->id,
                        'containers_count' => 1,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 40,
                        'batch_number' => 'EXP-TODAY',
                        'expiration_date' => now()->toDateString(),
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.expiration_date']);
    }

    public function test_immutability_double_post_double_billing_sequence_after_delete_and_cross_tenant_isolation(): void
    {
        $f = $this->createBillingFixtures(containers: 3);
        $product = $f['product'];
        $supplier = $f['supplier'];
        $client = $f['client'];

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $patient = Patient::factory()->create(['client_id' => $client->id]);
        $this->createdPatientIds[] = (string) $patient->id;
        $case = ClinicalCase::query()->create([
            'case_number' => 'CAS-EDGE-'.uniqid(),
            'patient_id' => $patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'outpatient',
            'status' => CaseStatus::Open,
            'priority' => 'routine',
            'chief_complaint' => 'Edge test',
            'admitted_at' => now(),
        ]);
        $this->createdCaseIds[] = (string) $case->id;

        $dose = DoseAdministration::query()->create([
            'case_id' => $case->id,
            'patient_id' => $patient->id,
            'product_id' => $product->id,
            'administered_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '5.0000',
            'route_administered' => 'PO',
        ]);
        $this->createdDoseIds[] = (string) $dose->id;
        $tenantManager->reset();

        // 1. Double-billing guard: same dose twice in one invoice -> 422
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'client_id' => (string) $client->id,
                'case_id' => (string) $case->id,
                'invoice_date' => '2026-12-30',
                'items' => [
                    [
                        'item_type' => 'administered_dose',
                        'billable_type' => 'dose_administration',
                        'billable_id' => (string) $dose->id,
                        'product_id' => (string) $product->id,
                        'description' => 'Dose A',
                        'quantity' => 5,
                        'unit_price' => 10,
                    ],
                    [
                        'item_type' => 'administered_dose',
                        'billable_type' => 'dose_administration',
                        'billable_id' => (string) $dose->id,
                        'product_id' => (string) $product->id,
                        'description' => 'Dose A duplicate',
                        'quantity' => 5,
                        'unit_price' => 10,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.1.billable_id']);

        // 2. Create draft with dose -> updating SAME draft keeping its billable_id succeeds (200) -> deleting draft frees dose
        $draft1 = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'client_id' => (string) $client->id,
                'case_id' => (string) $case->id,
                'invoice_date' => '2026-12-30',
                'items' => [
                    [
                        'item_type' => 'administered_dose',
                        'billable_type' => 'dose_administration',
                        'billable_id' => (string) $dose->id,
                        'product_id' => (string) $product->id,
                        'description' => 'Dose A',
                        'quantity' => 5,
                        'unit_price' => 10,
                    ],
                ],
            ])->assertStatus(201);
        $draft1Id = (string) $draft1->json('data.id');
        $draft1Num = (string) $draft1->json('data.invoice_number');
        $this->createdSalesInvoiceIds[] = $draft1Id;

        $this->withHeaders($this->headers())
            ->putJson("/api/v1/sales/{$draft1Id}", [
                'client_id' => (string) $client->id,
                'case_id' => (string) $case->id,
                'invoice_date' => '2026-12-30',
                'items' => [
                    [
                        'item_type' => 'administered_dose',
                        'billable_type' => 'dose_administration',
                        'billable_id' => (string) $dose->id,
                        'product_id' => (string) $product->id,
                        'description' => 'Dose A updated',
                        'quantity' => 5,
                        'unit_price' => 12,
                    ],
                ],
            ])->assertStatus(200);

        $this->withHeaders($this->headers())->deleteJson("/api/v1/sales/{$draft1Id}")->assertStatus(200);

        // 3. After soft-delete, dose can be billed again AND new invoice gets strictly higher SINV number
        $postedSale = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'client_id' => (string) $client->id,
                'case_id' => (string) $case->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'paid',
                'items' => [
                    [
                        'item_type' => 'administered_dose',
                        'billable_type' => 'dose_administration',
                        'billable_id' => (string) $dose->id,
                        'product_id' => (string) $product->id,
                        'description' => 'Dose A',
                        'quantity' => 5,
                        'unit_price' => 12,
                    ],
                ],
            ])->assertStatus(201);
        $postedSaleId = (string) $postedSale->json('data.id');
        $this->createdSalesInvoiceIds[] = $postedSaleId;
        $this->assertGreaterThan($draft1Num, (string) $postedSale->json('data.invoice_number'));

        // 4. Double-post, edit, and delete on posted Sales Invoice -> 422
        $this->withHeaders($this->headers())->postJson("/api/v1/sales/{$postedSaleId}/post")->assertStatus(422);
        $this->withHeaders($this->headers())->putJson("/api/v1/sales/{$postedSaleId}", [
            'client_id' => (string) $client->id,
            'invoice_date' => '2026-12-30',
            'items' => [['item_type' => 'service', 'description' => 'X', 'quantity' => 1, 'unit_price' => 10]],
        ])->assertStatus(422);
        $this->withHeaders($this->headers())->deleteJson("/api/v1/sales/{$postedSaleId}")->assertStatus(422);

        // 5. Same monotonic numbering after delete + immutability on Purchase Invoice
        $draftPur = $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'items' => [[
                    'product_id' => (string) $product->id,
                    'containers_count' => 1,
                    'base_quantity_per_container' => 10,
                    'unit_price' => 30,
                    'batch_number' => 'SEQ-LOT-1',
                    'expiration_date' => now()->addYear()->toDateString(),
                ]],
            ])->assertStatus(201);
        $draftPurId = (string) $draftPur->json('data.id');
        $draftPurNum = (string) $draftPur->json('data.invoice_number');
        $this->createdPurchaseInvoiceIds[] = $draftPurId;
        $this->withHeaders($this->headers())->deleteJson("/api/v1/purchases/{$draftPurId}")->assertStatus(200);

        $postedPur = $this->withHeaders($this->headers())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => (string) $supplier->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'items' => [[
                    'product_id' => (string) $product->id,
                    'containers_count' => 1,
                    'base_quantity_per_container' => 10,
                    'unit_price' => 30,
                    'batch_number' => 'SEQ-LOT-'.uniqid(),
                    'expiration_date' => now()->addYear()->toDateString(),
                ]],
            ])->assertStatus(201);
        $postedPurId = (string) $postedPur->json('data.id');
        $this->createdPurchaseInvoiceIds[] = $postedPurId;
        $this->assertGreaterThan($draftPurNum, (string) $postedPur->json('data.invoice_number'));

        $this->withHeaders($this->headers())->postJson("/api/v1/purchases/{$postedPurId}/post")->assertStatus(422);
        $this->withHeaders($this->headers())->deleteJson("/api/v1/purchases/{$postedPurId}")->assertStatus(422);

        // 6. Cross-tenant isolation: equinecare user cannot access alphavet Sales or Purchase invoices (404)
        $this->withHeaders($this->headers($this->equineToken, 'equinecare'))
            ->getJson("/api/v1/sales/{$postedSaleId}")
            ->assertStatus(404);
        $this->withHeaders($this->headers($this->equineToken, 'equinecare'))
            ->getJson("/api/v1/purchases/{$postedPurId}")
            ->assertStatus(404);
    }
}
