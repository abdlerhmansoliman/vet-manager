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
use App\Models\InvoiceReturn;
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

class PurchaseReturnsPortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdReturnIds = [];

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

        if ($this->createdReturnIds !== []) {
            Payment::query()
                ->where('payable_type', 'invoice_return')
                ->whereIn('payable_id', $this->createdReturnIds)
                ->delete();
            InvoiceReturn::withTrashed()->whereIn('id', $this->createdReturnIds)->forceDelete();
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
    private function portalHeaders(): array
    {
        return ['X-Tenant-ID' => 'alphavet'];
    }

    public function test_portal_purchase_returns_crud_post_refund_and_purchases_integration(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $supplier = Supplier::query()->create(['name' => 'Portal Ret Supplier '.uniqid()]);
        $this->createdSupplierIds[] = $supplier->id;

        $product = InventoryProduct::query()->create([
            'name' => 'Portal Ret Drug '.uniqid(),
            'sku' => 'PR-'.strtoupper(substr(uniqid(), -6)),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '10.0000',
            'default_purchase_price' => '200.0000',
        ]);
        $this->createdProductIds[] = $product->id;
        app(TenantManager::class)->reset();

        // Create and post a purchase invoice (paid 900 out of 1000 -> 100 remaining)
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->post('/portal/purchases', [
                'supplier_id' => $supplier->id,
                'invoice_date' => now()->toDateString(),
                'save_and_post' => true,
                'initial_payment_amount' => 900,
                'initial_payment_method' => PaymentMethod::Cash->value,
                'items' => [
                    [
                        'product_id' => $product->id,
                        'batch_number' => 'PR-B1',
                        'expiration_date' => now()->addYear()->toDateString(),
                        'containers_count' => 5,
                        'base_quantity_per_container' => 10,
                        'unit_price' => 200,
                    ],
                ],
            ])->assertRedirect();

        app(TenantManager::class)->switch($this->alphaTenant);
        $invoice = PurchaseInvoice::query()->with('items')->latest('created_at')->firstOrFail();
        $this->createdInvoiceIds[] = $invoice->id;
        $item = $invoice->items->first();
        app(TenantManager::class)->reset();

        // Create page with ?purchase_invoice_id
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get("/portal/purchase-returns/create?purchase_invoice_id={$invoice->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseReturns/Create')
                ->where('selectedPurchaseInvoiceId', $invoice->id)
            );

        // Store draft return (2 boxes = 400)
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->post('/portal/purchase-returns', [
                'return_mode' => 'invoice_linked',
                'purchase_invoice_id' => $invoice->id,
                'return_date' => now()->toDateString(),
                'save_and_post' => false,
                'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 2]],
            ])->assertRedirect();

        app(TenantManager::class)->switch($this->alphaTenant);
        $ret = InvoiceReturn::query()->latest('created_at')->firstOrFail();
        $this->createdReturnIds[] = $ret->id;
        app(TenantManager::class)->reset();

        // Edit & Show pages
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get("/portal/purchase-returns/{$ret->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('PurchaseReturns/Edit'));

        // Post via portal (credit_applied = 100, refundable = 300)
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->post("/portal/purchase-returns/{$ret->id}/post")
            ->assertRedirect();

        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get("/portal/purchase-returns/{$ret->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseReturns/Show')
                ->where('invoiceReturn.status', 'posted')
                ->where('invoiceReturn.credit_applied_amount', '100.00')
                ->where('invoiceReturn.refundable_amount', '300.00')
            );

        // Record refund payment via portal
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->post("/portal/purchase-returns/{$ret->id}/payments", [
                'amount' => 300,
                'payment_date' => now()->toDateString(),
                'payment_method' => PaymentMethod::Cash->value,
            ])->assertRedirect();

        // Index page (filtered by return number to stay isolated from any pre-existing returns)
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get("/portal/purchase-returns?search={$ret->return_number}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PurchaseReturns/Index')
                ->has('returns', 1)
            );

        // Purchases/Show reflects return_status = partial and linked returns
        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get("/portal/purchases/{$invoice->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Purchases/Show')
                ->where('invoice.return_status', 'partial')
                ->where('invoice.returned_amount', '400.00')
                ->has('invoice.returns', 1)
            );
    }

    public function test_unauthorized_staff_cannot_mutate_purchase_returns(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $doctor = User::query()->create([
            'name' => 'Dr. Portal Ret',
            'email' => 'dr.portal.ret.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;
        app(TenantManager::class)->reset();

        $this->actingAs($doctor, 'web')
            ->withHeaders($this->portalHeaders())
            ->get('/portal/purchase-returns')
            ->assertOk();

        $this->actingAs($doctor, 'web')
            ->withHeaders($this->portalHeaders())
            ->post('/portal/purchase-returns', [])
            ->assertForbidden();
    }
}
