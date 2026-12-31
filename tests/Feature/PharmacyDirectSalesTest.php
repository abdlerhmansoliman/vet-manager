<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingScope;
use App\Enums\ContainerStatus;
use App\Enums\MeasurementBaseUnit;
use App\Enums\PaymentDirection;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesInvoiceType;
use App\Enums\StaffRole;
use App\Enums\StockMovementType;
use App\Enums\TaxType;
use App\Models\Client;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PharmacyDirectSalesTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdInvoiceIds = [];

    /** @var list<string> */
    private array $createdClientIds = [];

    /** @var list<string> */
    private array $createdProductIds = [];

    /** @var list<string> */
    private array $createdTaxIds = [];

    /** @var list<string> */
    private array $createdUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $loginResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => 'john.miller@alphavet.com',
                'password' => 'password123',
            ]);

        $this->token = (string) $loginResponse->json('token');
        $this->alphaTenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        RbacSeeder::seedTenant();
        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if ($this->createdInvoiceIds !== []) {
            Payment::query()
                ->where('payable_type', 'sales_invoice')
                ->whereIn('payable_id', $this->createdInvoiceIds)
                ->forceDelete();
            SalesInvoice::withTrashed()->whereIn('id', $this->createdInvoiceIds)->forceDelete();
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
        if ($this->createdClientIds !== []) {
            Client::withTrashed()->whereIn('id', $this->createdClientIds)->forceDelete();
        }
        if ($this->createdUserIds !== []) {
            User::query()->whereIn('id', $this->createdUserIds)->delete();
        }

        $tenantManager->reset();
        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function headers(?string $token = null): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'X-Tenant-ID' => 'alphavet',
            'Accept' => 'application/json',
        ];
    }

    private function createProductWithStock(int $containers = 5, string $sellingPrice = '100.00'): InventoryProduct
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $tax = Tax::query()->create([
            'name' => 'OTC VAT 10%',
            'type' => TaxType::Percentage,
            'rate' => '10.0000',
            'scope' => BillingScope::Sales,
            'is_active' => true,
        ]);
        $this->createdTaxIds[] = (string) $tax->id;

        $product = InventoryProduct::query()->create([
            'name' => 'OTC Pet Dewormer '.uniqid(),
            'sku' => 'OTC-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Tablet,
            'packaging_factor' => '10.0000',
            'selling_price' => $sellingPrice,
            'tax_id' => $tax->id,
            'reorder_threshold' => '10.0000',
        ]);
        $this->createdProductIds[] = (string) $product->id;

        $batch = InventoryBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'LOT-OTC-'.uniqid(),
            'expiration_date' => now()->addYear()->toDateString(),
            'initial_base_quantity' => (string) ($containers * 10),
            'current_base_balance' => (string) ($containers * 10),
        ]);

        for ($i = 1; $i <= $containers; $i++) {
            InventoryContainer::query()->create([
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'container_identifier' => "Box #{$i}",
                'initial_base_quantity' => '10.0000',
                'current_base_balance' => '10.0000',
                'status' => ContainerStatus::Sealed,
            ]);
        }

        $tenantManager->reset();

        return $product;
    }

    public function test_walk_in_pharmacy_sale_posts_deducts_fefo_stock_and_records_cash_payment(): void
    {
        $product = $this->createProductWithStock(containers: 5, sellingPrice: '100.00');

        // 1. Named walk-in customer
        $resp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'client_id' => null,
                'customer_name' => 'Ahmed Walk-in',
                'customer_phone' => '01099887766',
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'paid',
                'initial_payment_method' => PaymentMethod::Cash->value,
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 2,
                        'unit_label' => 'box',
                        'unit_price' => '100.00',
                        'tax_id' => (string) $product->tax_id,
                    ],
                ],
            ]);

        $resp->assertStatus(201)
            ->assertJsonPath('data.sale_type', 'pharmacy')
            ->assertJsonPath('data.client_id', null)
            ->assertJsonPath('data.customer_name', 'Ahmed Walk-in')
            ->assertJsonPath('data.customer_phone', '01099887766')
            ->assertJsonPath('data.display_customer_name', 'Ahmed Walk-in')
            ->assertJsonPath('data.status', SalesInvoiceStatus::Posted->value)
            ->assertJsonPath('data.payment_status', PaymentStatus::Paid->value)
            ->assertJsonPath('data.total_amount', '220.00')
            ->assertJsonPath('data.paid_amount', '220.00');

        $invoiceId = (string) $resp->json('data.id');
        $this->createdInvoiceIds[] = $invoiceId;

        // Verify FEFO stock deducted (50 - 20 = 30 base units) and PaymentDirection::In recorded
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $this->assertEquals('30.0000', $product->fresh()->calculateTotalStock());
        $this->assertSame(
            2,
            InventoryMovementLedger::query()
                ->where('product_id', $product->id)
                ->where('movement_type', StockMovementType::Dispense->value)
                ->where('quantity', '-10.0000')
                ->count()
        );
        $this->assertDatabaseHas('payments', [
            'payable_type' => 'sales_invoice',
            'payable_id' => $invoiceId,
            'direction' => PaymentDirection::In->value,
            'amount' => '220.0000',
        ], 'tenant');

        $tenantManager->reset();

        // 2. Anonymous walk-in customer defaults display_customer_name to "Walk-in Customer"
        $anonResp = $this->withHeaders($this->headers())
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
                        'unit_label' => 'box',
                        'unit_price' => '100.00',
                    ],
                ],
            ]);

        $anonResp->assertStatus(201)
            ->assertJsonPath('data.display_customer_name', __('Walk-in Customer'))
            ->assertJsonPath('data.client_id', null);
        $this->createdInvoiceIds[] = (string) $anonResp->json('data.id');
    }

    public function test_walk_in_credit_guard_rejects_partial_and_unpaid_without_registered_client(): void
    {
        $product = $this->createProductWithStock(containers: 4, sellingPrice: '50.00');

        // 1. Direct save_and_post with partial/unpaid rejected
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'payment_mode' => 'unpaid',
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_price' => '50.00',
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['client_id']);

        // 2. Saving as draft without client_id succeeds, but posting with partial/unpaid fails
        $draftResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'customer_name' => 'Draft Walk-in',
                'invoice_date' => '2026-12-30',
                'save_and_post' => false,
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_price' => '50.00',
                    ],
                ],
            ])->assertStatus(201);

        $draftId = (string) $draftResp->json('data.id');
        $this->createdInvoiceIds[] = $draftId;

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$draftId}/post", [
                'payment_mode' => 'partial',
                'initial_payment_amount' => '10.00',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_mode']);

        // Posting same walk-in draft as paid succeeds
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/sales/{$draftId}/post", [
                'payment_mode' => 'paid',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.payment_status', 'paid');
    }

    public function test_registered_client_pharmacy_sale_supports_partial_and_unpaid_and_validation_guards(): void
    {
        $product = $this->createProductWithStock(containers: 2, sellingPrice: '100.00');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $client = Client::factory()->create(['name' => 'Registered Pharmacy Client']);
        $this->createdClientIds[] = (string) $client->id;
        $tenantManager->reset();

        // 1. Registered client with partial payment succeeds
        $partialResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'client_id' => (string) $client->id,
                'invoice_date' => '2026-12-30',
                'due_date' => '2027-01-10',
                'save_and_post' => true,
                'payment_mode' => 'partial',
                'initial_payment_amount' => '40.00',
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_price' => '100.00',
                    ],
                ],
            ]);

        $partialResp->assertStatus(201)
            ->assertJsonPath('data.payment_status', 'partial')
            ->assertJsonPath('data.paid_amount', '40.00')
            ->assertJsonPath('data.remaining_amount', '60.00');
        $this->createdInvoiceIds[] = (string) $partialResp->json('data.id');

        // 2. Rejects non-pharmacy items & fractional quantities
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'invoice_date' => '2026-12-30',
                'items' => [
                    [
                        'item_type' => 'service',
                        'description' => 'Consultation',
                        'quantity' => 1,
                        'unit_price' => '50.00',
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.item_type']);

        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'invoice_date' => '2026-12-30',
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1.5,
                        'unit_price' => '100.00',
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity']);

        // 3. Clinical sale still requires client_id
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => SalesInvoiceType::Clinical->value,
                'invoice_date' => '2026-12-30',
                'items' => [
                    [
                        'item_type' => 'service',
                        'description' => 'Exam',
                        'quantity' => 1,
                        'unit_price' => '50.00',
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['client_id']);

        // 4. Insufficient stock returns 422 (only 1 container left)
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
                        'quantity' => 5,
                        'unit_price' => '100.00',
                    ],
                ],
            ])
            ->assertStatus(422);
    }

    public function test_api_and_portal_filter_by_sale_type_and_render_pharmacy_pos_with_rbac(): void
    {
        $product = $this->createProductWithStock(containers: 3, sellingPrice: '75.00');
        $session = ['active_tenant_id' => $this->alphaTenant->id];

        // 1. Portal renders PharmacyCreate page
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/sales/pharmacy/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/PharmacyCreate')
                ->has('products')
                ->has('clients')
            );

        // 2. Store walk-in pharmacy sale via Portal
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post('/portal/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'customer_name' => 'Portal Walkin Customer',
                'customer_phone' => '0122334455',
                'invoice_date' => '2026-12-30',
                'save_and_post' => false,
                'items' => [
                    [
                        'item_type' => 'pharmacy_product',
                        'product_id' => (string) $product->id,
                        'description' => $product->name,
                        'quantity' => 1,
                        'unit_label' => 'box',
                        'unit_price' => '75.00',
                    ],
                ],
            ])->assertRedirect();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $invoice = SalesInvoice::query()->where('customer_name', 'Portal Walkin Customer')->firstOrFail();
        $this->createdInvoiceIds[] = (string) $invoice->id;

        $doctor = User::query()->create([
            'name' => 'Dr. No Billing',
            'email' => 'no-bill-pharm-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $doctor->id;
        RbacSeeder::seedTenant();
        $tenantManager->reset();

        // 3. Edit & Show pages render properly for pharmacy invoice
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/sales/{$invoice->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/Edit')
                ->where('invoice.sale_type', 'pharmacy')
                ->where('invoice.customer_name', 'Portal Walkin Customer')
            );

        // 4. Filter by sale_type=pharmacy & search by customer_name on API & Portal
        $this->withHeaders($this->headers())
            ->getJson('/api/v1/sales?sale_type=pharmacy&search=Portal+Walkin')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (string) $invoice->id);

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/sales?sale_type=pharmacy&search=Portal+Walkin')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/Index')
                ->where('filters.sale_type', 'pharmacy')
                ->has('invoices', 1)
            );

        // 5. RBAC: Doctor without billing.manage gets 403
        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->post('/portal/sales', [
                'sale_type' => SalesInvoiceType::Pharmacy->value,
                'invoice_date' => '2026-12-30',
                'items' => [],
            ])->assertStatus(403);
    }
}
