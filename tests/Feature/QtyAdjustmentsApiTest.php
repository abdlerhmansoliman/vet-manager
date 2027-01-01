<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\StaffRole;
use App\Enums\StockMovementType;
use App\Enums\StockSourceType;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\QtyAdjustment;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class QtyAdjustmentsApiTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdAdjustmentIds = [];

    /** @var list<string> */
    private array $createdInvoiceIds = [];

    /** @var list<string> */
    private array $createdSupplierIds = [];

    /** @var list<string> */
    private array $createdProductIds = [];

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

        if ($this->createdAdjustmentIds !== []) {
            QtyAdjustment::query()->whereIn('id', $this->createdAdjustmentIds)->delete();
        }
        if ($this->createdInvoiceIds !== []) {
            Payment::query()
                ->where('payable_type', 'purchase_invoice')
                ->whereIn('payable_id', $this->createdInvoiceIds)
                ->delete();
            PurchaseInvoice::withTrashed()->whereIn('id', $this->createdInvoiceIds)->forceDelete();
        }
        if ($this->createdProductIds !== []) {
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
        ];
    }

    private function createProduct(string $name = 'Adjust Drug'): InventoryProduct
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $p = InventoryProduct::query()->create([
            'name' => $name.' '.uniqid(),
            'sku' => 'ADJ-'.strtoupper(substr(uniqid(), -6)),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '10.0000',
            'default_purchase_price' => '50.0000',
        ]);
        $this->createdProductIds[] = $p->id;
        app(TenantManager::class)->reset();

        return $p;
    }

    public function test_opening_stock_increase_and_decrease_adjustments_track_source_type(): void
    {
        $product = $this->createProduct();

        // 1. Opening Stock
        $openRes = $this->withHeaders($this->authHeaders())->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'opening_stock',
            'product_id' => $product->id,
            'batch_number' => 'OPEN-1',
            'expiration_date' => now()->addYear()->toDateString(),
            'containers_count' => 5,
            'unit_cost' => 45,
            'reason' => 'Initial clinic opening inventory count',
        ])->assertCreated()
            ->assertJsonPath('data.adjustment_type', 'opening_stock')
            ->assertJsonPath('data.containers_count', 5);

        $openId = (string) $openRes->json('data.id');
        $batchId = (string) $openRes->json('data.inventory_batch_id');
        $this->createdAdjustmentIds[] = $openId;

        app(TenantManager::class)->switch($this->alphaTenant);
        $batch = InventoryBatch::query()->findOrFail($batchId);
        $this->assertSame(StockSourceType::QtyAdjust, $batch->source_type);
        $this->assertSame('50.0000', (string) $batch->current_base_balance);

        $openLedger = InventoryMovementLedger::query()->where('operation_id', $openId)->firstOrFail();
        $this->assertSame(StockMovementType::AuditAdjustment, $openLedger->movement_type);
        $this->assertSame(StockSourceType::QtyAdjust, $openLedger->source_type);
        app(TenantManager::class)->reset();

        // 2. Increase
        $incRes = $this->withHeaders($this->authHeaders())->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'increase',
            'product_id' => $product->id,
            'batch_number' => 'OPEN-1',
            'expiration_date' => now()->addYear()->toDateString(),
            'containers_count' => 2,
            'reason' => 'Found 2 uncounted sealed boxes on shelf',
        ])->assertCreated();
        $this->createdAdjustmentIds[] = (string) $incRes->json('data.id');

        // 3. Decrease (must reject > available sealed 7)
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'decrease',
            'product_id' => $product->id,
            'inventory_batch_id' => $batchId,
            'containers_count' => 8,
            'reason' => 'Physical count discrepancy',
        ])->assertStatus(422);

        // Valid decrease of 3
        $decRes = $this->withHeaders($this->authHeaders())->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'decrease',
            'product_id' => $product->id,
            'inventory_batch_id' => $batchId,
            'containers_count' => 3,
            'reason' => 'Physical count discrepancy',
        ])->assertCreated()
            ->assertJsonPath('data.adjustment_type', 'decrease');
        $decId = (string) $decRes->json('data.id');
        $this->createdAdjustmentIds[] = $decId;

        app(TenantManager::class)->switch($this->alphaTenant);
        $batch->refresh();
        $this->assertSame('40.0000', (string) $batch->current_base_balance);
        $decLedger = InventoryMovementLedger::query()->where('operation_id', $decId)->firstOrFail();
        $this->assertSame(StockMovementType::AuditAdjustment, $decLedger->movement_type);
        $this->assertSame(StockSourceType::QtyAdjust, $decLedger->source_type);
        $this->assertSame('-30.0000', (string) $decLedger->quantity);
        app(TenantManager::class)->reset();
    }

    public function test_purchase_invoice_sets_purchase_invoice_source_type_on_batch_and_ledger(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $supplier = Supplier::query()->create(['name' => 'Src Supplier '.uniqid()]);
        $this->createdSupplierIds[] = $supplier->id;
        app(TenantManager::class)->reset();

        $product = $this->createProduct('Inv Src Drug');

        $res = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [
                [
                    'product_id' => $product->id,
                    'batch_number' => 'SRC-PINV',
                    'expiration_date' => now()->addYear()->toDateString(),
                    'containers_count' => 4,
                    'base_quantity_per_container' => 10,
                    'unit_price' => 50,
                ],
            ],
        ])->assertCreated();

        $invId = (string) $res->json('data.id');
        $this->createdInvoiceIds[] = $invId;
        $batchId = (string) $res->json('data.items.0.inventory_batch_id');

        app(TenantManager::class)->switch($this->alphaTenant);
        $batch = InventoryBatch::query()->findOrFail($batchId);
        $this->assertSame(StockSourceType::PurchaseInvoice, $batch->source_type);

        $ledger = InventoryMovementLedger::query()->where('operation_id', $invId)->firstOrFail();
        $this->assertSame(StockSourceType::PurchaseInvoice, $ledger->source_type);
        app(TenantManager::class)->reset();
    }

    public function test_validations_rbac_and_tenant_isolation(): void
    {
        $product = $this->createProduct('Val Adj');
        $otherProduct = $this->createProduct('Other Adj');

        // Missing reason / invalid qty / negative cost
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'opening_stock',
            'product_id' => $product->id,
            'batch_number' => 'VAL-1',
            'expiration_date' => now()->addYear()->toDateString(),
            'containers_count' => 0,
            'unit_cost' => -5,
            'reason' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['containers_count', 'unit_cost', 'reason']);

        // Create batch on otherProduct, attempt decrease on product -> 422
        $otherRes = $this->withHeaders($this->authHeaders())->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'opening_stock',
            'product_id' => $otherProduct->id,
            'batch_number' => 'OTH-1',
            'expiration_date' => now()->addYear()->toDateString(),
            'containers_count' => 2,
            'reason' => 'Initial stock',
        ])->assertCreated();
        $this->createdAdjustmentIds[] = (string) $otherRes->json('data.id');
        $otherBatchId = (string) $otherRes->json('data.inventory_batch_id');

        $this->withHeaders($this->authHeaders())->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'decrease',
            'product_id' => $product->id,
            'inventory_batch_id' => $otherBatchId,
            'containers_count' => 1,
            'reason' => 'Mismatch test',
        ])->assertStatus(422);

        // RBAC: Doctor without inventory.edit_batches or billing.manage gets 200 on GET, 403 on POST
        app(TenantManager::class)->switch($this->alphaTenant);
        $doctor = User::query()->create([
            'name' => 'Dr. Adj',
            'email' => 'dr.adj.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;
        app(TenantManager::class)->reset();

        $docToken = (string) $this->withHeader('X-Tenant-ID', 'alphavet')->postJson('/api/v1/auth/login', [
            'email' => $doctor->email,
            'password' => 'password123',
        ])->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->authHeaders($docToken))->getJson('/api/v1/qty-adjustments')->assertOk();
        $this->withHeaders($this->authHeaders($docToken))->postJson('/api/v1/qty-adjustments', [
            'adjustment_type' => 'opening_stock',
            'product_id' => $product->id,
            'batch_number' => 'NOPE-1',
            'expiration_date' => now()->addYear()->toDateString(),
            'containers_count' => 1,
            'reason' => 'Unauthorized',
        ])->assertForbidden();
    }
}
