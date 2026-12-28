<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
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

class PurchaseInvoicesPortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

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

    public function test_portal_purchase_invoices_pages_and_actions(): void
    {
        $session = ['active_tenant_id' => $this->alphaTenant->id];

        app(TenantManager::class)->switch($this->alphaTenant);
        $supplier = Supplier::factory()->create(['name' => 'Portal Supplier']);
        $product = InventoryProduct::query()->create([
            'name' => 'Portal Med '.uniqid(),
            'sku' => 'PRT-'.strtoupper(uniqid()),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '10.0000',
        ]);
        $doctor = User::query()->create([
            'name' => 'Portal Doc',
            'email' => 'portal.doc.pinv.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdSupplierIds[] = $supplier->id;
        $this->createdProductIds[] = $product->id;
        $this->createdUserIds[] = $doctor->id;
        app(TenantManager::class)->reset();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/purchases/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Purchases/Create')
                ->has('suppliers')
                ->has('products')
                ->has('taxes')
                ->has('discounts'));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post('/portal/purchases', [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'items' => [
                    [
                        'product_id' => $product->id,
                        'containers_count' => 2,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 50,
                        'batch_number' => 'LOT-PORTAL-1',
                        'expiration_date' => now()->addYear()->toDateString(),
                    ],
                ],
            ])
            ->assertRedirect();

        app(TenantManager::class)->switch($this->alphaTenant);
        $invoice = PurchaseInvoice::query()->where('supplier_id', $supplier->id)->latest('created_at')->firstOrFail();
        $this->createdInvoiceIds[] = $invoice->id;
        app(TenantManager::class)->reset();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/purchases')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Purchases/Index')
                ->has('invoices')
                ->has('pagination')
                ->has('filters'));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/purchases/{$invoice->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Purchases/Edit'));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post("/portal/purchases/{$invoice->id}/post")
            ->assertRedirect();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post("/portal/purchases/{$invoice->id}/payments", [
                'amount' => 100,
                'payment_date' => now()->toDateString(),
                'payment_method' => PaymentMethod::Cash->value,
            ])
            ->assertRedirect();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/purchases/{$invoice->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Purchases/Show')
                ->where('invoice.status', 'posted')
                ->where('invoice.payment_status', 'paid'));

        // Doctor without billing.manage gets 403 on write
        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->post('/portal/purchases', [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'items' => [
                    ['product_id' => $product->id, 'containers_count' => 1, 'base_quantity_per_container' => 1, 'unit_price' => 10],
                ],
            ])
            ->assertStatus(403);
    }
}
