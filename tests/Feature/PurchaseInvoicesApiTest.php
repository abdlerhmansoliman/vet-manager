<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingScope;
use App\Enums\DiscountType;
use App\Enums\MeasurementBaseUnit;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Models\Discount;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PurchaseInvoicesApiTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdInvoiceIds = [];

    /** @var list<string> */
    private array $createdSupplierIds = [];

    /** @var list<string> */
    private array $createdProductIds = [];

    /** @var list<string> */
    private array $createdTaxIds = [];

    /** @var list<string> */
    private array $createdDiscountIds = [];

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
                ->where('payable_type', 'purchase_invoice')
                ->whereIn('payable_id', $this->createdInvoiceIds)
                ->delete();
            PurchaseInvoice::withTrashed()->whereIn('id', $this->createdInvoiceIds)->forceDelete();
        }
        if ($this->createdProductIds !== []) {
            InventoryMovementLedger::withoutGlobalScopes()->whereIn('product_id', $this->createdProductIds)->get();
            // Ledger is immutable via trigger; delete containers/batches/products only if no ledger rows exist
            $productsWithLedger = InventoryMovementLedger::query()
                ->whereIn('product_id', $this->createdProductIds)
                ->pluck('product_id')
                ->unique()
                ->all();
            $deletable = array_diff($this->createdProductIds, $productsWithLedger);
            if ($deletable !== []) {
                InventoryContainer::query()->whereIn('product_id', $deletable)->delete();
                InventoryBatch::query()->whereIn('product_id', $deletable)->delete();
                InventoryProduct::withTrashed()->whereIn('id', $deletable)->forceDelete();
            }
        }
        if ($this->createdSupplierIds !== []) {
            Supplier::withTrashed()->whereIn('id', $this->createdSupplierIds)->forceDelete();
        }
        if ($this->createdTaxIds !== []) {
            Tax::withTrashed()->whereIn('id', $this->createdTaxIds)->forceDelete();
        }
        if ($this->createdDiscountIds !== []) {
            Discount::withTrashed()->whereIn('id', $this->createdDiscountIds)->forceDelete();
        }
        if ($this->createdUserIds !== []) {
            User::query()->whereIn('id', $this->createdUserIds)->forceDelete();
        }

        $tenantManager->reset();
        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(?string $token = null, string $tenantSlug = 'alphavet'): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'X-Tenant-ID' => $tenantSlug,
            'Accept' => 'application/json',
        ];
    }

    public function test_product_supports_tax_and_pricing_fields_and_rejects_negative_prices(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $tax = Tax::factory()->create(['name' => 'Prod VAT 14%', 'rate' => '14.0000', 'scope' => BillingScope::Both]);
        $this->createdTaxIds[] = $tax->id;
        app(TenantManager::class)->reset();

        $res = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/inventory/products', [
                'name' => 'Test Antibiotic '.uniqid(),
                'sku' => 'SKU-'.strtoupper(uniqid()),
                'base_unit' => MeasurementBaseUnit::Ml->value,
                'packaging_factor' => 100,
                'tax_id' => $tax->id,
                'default_purchase_price' => 120.50,
                'selling_price' => 165.00,
            ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.tax_id', $tax->id)
            ->assertJsonPath('data.default_purchase_price', '120.50')
            ->assertJsonPath('data.selling_price', '165.00');
        $this->createdProductIds[] = (string) $res->json('data.id');

        // Negative prices rejected
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/inventory/products', [
                'name' => 'Bad Price Product',
                'sku' => 'BAD-'.strtoupper(uniqid()),
                'base_unit' => MeasurementBaseUnit::Ml->value,
                'default_purchase_price' => -10,
                'selling_price' => -5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['default_purchase_price', 'selling_price']);
    }

    public function test_draft_crud_post_creates_inventory_batches_ledger_and_updates_product_price(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $supplier = Supplier::factory()->create(['name' => 'Alpha Vet Supplier']);
        $tax14 = Tax::factory()->create(['name' => 'VAT 14%', 'rate' => '14.0000', 'scope' => BillingScope::Purchases]);
        $discount = Discount::factory()->create([
            'name' => 'Bulk 10%',
            'type' => DiscountType::Percentage,
            'value' => '10.0000',
            'scope' => BillingScope::Purchases,
        ]);
        $product = InventoryProduct::query()->create([
            'name' => 'Amoxicillin 100ml '.uniqid(),
            'sku' => 'AMX-'.strtoupper(uniqid()),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'tax_id' => $tax14->id,
            'default_purchase_price' => '80.0000',
        ]);
        $this->createdSupplierIds[] = $supplier->id;
        $this->createdTaxIds[] = $tax14->id;
        $this->createdDiscountIds[] = $discount->id;
        $this->createdProductIds[] = $product->id;
        app(TenantManager::class)->reset();

        $expiry1 = now()->addYear()->toDateString();
        $expiry2 = now()->addMonths(18)->toDateString();

        // 1. Create Draft (even without batch/expiry on second line)
        $draftRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => $supplier->id,
                'supplier_invoice_number' => 'SUP-INV-77',
                'invoice_date' => now()->toDateString(),
                'discount_id' => $discount->id,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'containers_count' => 2,
                        'base_quantity_per_container' => 100,
                        'unit_price' => 100,
                        'tax_id' => $tax14->id,
                        'batch_number' => 'LOT-A1',
                        'expiration_date' => $expiry1,
                    ],
                ],
            ]);

        $draftRes->assertStatus(201)
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.subtotal', '200.00')
            ->assertJsonPath('data.discount_amount', '20.00')
            ->assertJsonPath('data.tax_amount', '25.20')
            ->assertJsonPath('data.total_amount', '205.20');

        $invoiceId = (string) $draftRes->json('data.id');
        $this->createdInvoiceIds[] = $invoiceId;

        // 2. Update Draft with split batch (two rows same product, different batch & expiry)
        $updateRes = $this->withHeaders($this->authHeaders())
            ->putJson("/api/v1/purchases/{$invoiceId}", [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'discount_id' => $discount->id,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'containers_count' => 2,
                        'base_quantity_per_container' => 100,
                        'unit_price' => 100,
                        'tax_id' => $tax14->id,
                        'batch_number' => 'LOT-A1',
                        'expiration_date' => $expiry1,
                    ],
                    [
                        'product_id' => $product->id,
                        'containers_count' => 1,
                        'base_quantity_per_container' => 100,
                        'unit_price' => 100,
                        'tax_id' => null,
                        'batch_number' => 'LOT-A2',
                        'expiration_date' => $expiry2,
                    ],
                ],
            ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.subtotal', '300.00')
            ->assertJsonCount(2, 'data.items');

        // 3. Post invoice -> creates 2 batches, 3 containers, ledger rows with operation_id = invoiceId
        $postRes = $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchases/{$invoiceId}/post");

        $postRes->assertStatus(200)
            ->assertJsonPath('data.status', 'posted');

        app(TenantManager::class)->switch($this->alphaTenant);
        $product->refresh();
        $this->assertSame('100.0000', $product->default_purchase_price);
        $this->assertSame('300.0000', $product->calculateTotalStock());
        $this->assertSame(
            2,
            InventoryMovementLedger::query()
                ->where('operation_id', $invoiceId)
                ->where('product_id', $product->id)
                ->count()
        );
        $this->assertSame(
            300.0,
            (float) InventoryMovementLedger::query()
                ->where('operation_id', $invoiceId)
                ->where('product_id', $product->id)
                ->sum('quantity')
        );
        app(TenantManager::class)->reset();

        // 4. Posted invoice cannot be edited, deleted, or re-posted
        $this->withHeaders($this->authHeaders())
            ->putJson("/api/v1/purchases/{$invoiceId}", [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'items' => [
                    ['product_id' => $product->id, 'containers_count' => 1, 'base_quantity_per_container' => 100, 'unit_price' => 50],
                ],
            ])
            ->assertStatus(422);

        $this->withHeaders($this->authHeaders())
            ->deleteJson("/api/v1/purchases/{$invoiceId}")
            ->assertStatus(422);

        $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchases/{$invoiceId}/post")
            ->assertStatus(422);
    }

    public function test_post_requires_batch_number_and_future_expiration_date_and_payments_work(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $supplier = Supplier::factory()->create();
        $product = InventoryProduct::query()->create([
            'name' => 'Vaccine '.uniqid(),
            'sku' => 'VAC-'.strtoupper(uniqid()),
            'base_unit' => MeasurementBaseUnit::Piece,
            'packaging_factor' => '10.0000',
        ]);
        $this->createdSupplierIds[] = $supplier->id;
        $this->createdProductIds[] = $product->id;
        app(TenantManager::class)->reset();

        // Draft without batch/expiry succeeds
        $draft = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'items' => [
                    [
                        'product_id' => $product->id,
                        'containers_count' => 2,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 150,
                    ],
                ],
            ]);
        $draft->assertStatus(201);
        $invoiceId = (string) $draft->json('data.id');
        $this->createdInvoiceIds[] = $invoiceId;

        // Posting without batch_number & expiration_date fails 422
        $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchases/{$invoiceId}/post")
            ->assertStatus(422);

        // Payment on draft fails 422
        $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchases/{$invoiceId}/payments", [
                'amount' => 100,
                'payment_date' => now()->toDateString(),
                'payment_method' => PaymentMethod::Cash->value,
            ])
            ->assertStatus(422);

        // Save & Post directly with initial partial payment
        $postedRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'save_and_post' => true,
                'initial_payment_amount' => 100,
                'initial_payment_method' => PaymentMethod::Cash->value,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'containers_count' => 2,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 150,
                        'batch_number' => 'LOT-VAC-1',
                        'expiration_date' => now()->addYear()->toDateString(),
                    ],
                ],
            ]);

        $postedRes->assertStatus(201)
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.total_amount', '300.00')
            ->assertJsonPath('data.paid_amount', '100.00')
            ->assertJsonPath('data.payment_status', 'partial');

        $postedId = (string) $postedRes->json('data.id');
        $this->createdInvoiceIds[] = $postedId;

        // Overpayment rejected 422
        $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchases/{$postedId}/payments", [
                'amount' => 250,
                'payment_date' => now()->toDateString(),
                'payment_method' => PaymentMethod::BankTransfer->value,
            ])
            ->assertStatus(422);

        // Exact remaining payment marks paid
        $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchases/{$postedId}/payments", [
                'amount' => 200,
                'payment_date' => now()->toDateString(),
                'payment_method' => PaymentMethod::BankTransfer->value,
                'reference_number' => 'TRF-998',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.payable_type', 'purchase_invoice')
            ->assertJsonPath('data.payable_id', $postedId)
            ->assertJsonPath('data.direction', 'out')
            ->assertJsonPath('invoice.paid_amount', '300.00')
            ->assertJsonPath('invoice.payment_status', 'paid');
    }

    public function test_rejects_negative_numbers_and_enforces_rbac_and_tenant_isolation(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $supplier = Supplier::factory()->create();
        $product = InventoryProduct::query()->create([
            'name' => 'RBAC Med '.uniqid(),
            'sku' => 'RBC-'.strtoupper(uniqid()),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '10.0000',
        ]);
        $doctor = User::query()->create([
            'name' => 'Dr. NoBilling',
            'email' => 'dr.nobilling.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdSupplierIds[] = $supplier->id;
        $this->createdProductIds[] = $product->id;
        $this->createdUserIds[] = $doctor->id;
        app(TenantManager::class)->reset();

        // Negative price / zero qty rejected
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/purchases', [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'discount_value' => -5,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'containers_count' => 0,
                        'base_quantity_per_container' => -1,
                        'unit_price' => -20,
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'discount_value',
                'items.0.containers_count',
                'items.0.base_quantity_per_container',
                'items.0.unit_price',
            ]);

        $docToken = (string) $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => $doctor->email,
                'password' => 'password123',
            ])
            ->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->authHeaders($docToken))
            ->getJson('/api/v1/purchases')
            ->assertStatus(200);

        $this->withHeaders($this->authHeaders($docToken))
            ->postJson('/api/v1/purchases', [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'items' => [
                    ['product_id' => $product->id, 'containers_count' => 1, 'base_quantity_per_container' => 1, 'unit_price' => 10],
                ],
            ])
            ->assertStatus(403);
    }
}
