<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingScope;
use App\Enums\DiscountType;
use App\Enums\StaffRole;
use App\Models\Discount;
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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingFoundationsPortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdSupplierIds = [];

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

    public function test_portal_pages_render_and_crud_actions_respect_permissions(): void
    {
        $session = ['active_tenant_id' => $this->alphaTenant->id];

        // 1. Suppliers CRUD via Portal
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/suppliers/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Suppliers/Create'));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post('/portal/suppliers', [
                'name' => 'Portal Supplier Co',
                'phone' => '+201022223333',
            ])
            ->assertRedirect('/portal/suppliers');

        app(TenantManager::class)->switch($this->alphaTenant);
        $supplier = Supplier::query()->where('name', 'Portal Supplier Co')->firstOrFail();
        $this->createdSupplierIds[] = $supplier->id;
        app(TenantManager::class)->reset();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/suppliers')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->where('canManageBilling', true)
                ->has('suppliers'));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/suppliers/{$supplier->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Edit')
                ->where('supplier.id', $supplier->id));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->put("/portal/suppliers/{$supplier->id}", [
                'name' => 'Portal Supplier Co Updated',
            ])
            ->assertRedirect('/portal/suppliers');

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->delete("/portal/suppliers/{$supplier->id}")
            ->assertRedirect();

        // 2. Taxes CRUD via Portal
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post('/portal/taxes', [
                'name' => 'Portal VAT 14%',
                'rate' => 14,
                'scope' => BillingScope::Both->value,
                'is_active' => true,
            ])
            ->assertRedirect();

        app(TenantManager::class)->switch($this->alphaTenant);
        $tax = Tax::query()->where('name', 'Portal VAT 14%')->firstOrFail();
        $this->createdTaxIds[] = $tax->id;
        app(TenantManager::class)->reset();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/taxes')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Taxes/Index')
                ->where('canManageBilling', true)
                ->has('taxes'));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->put("/portal/taxes/{$tax->id}", [
                'name' => 'Portal Fixed Stamp',
                'type' => 'fixed',
                'rate' => 150,
                'scope' => BillingScope::Both->value,
                'is_active' => false,
            ])
            ->assertRedirect();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->delete("/portal/taxes/{$tax->id}")
            ->assertRedirect();

        // 3. Discounts CRUD via Portal
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post('/portal/discounts', [
                'name' => 'Portal Discount 10%',
                'type' => DiscountType::Percentage->value,
                'value' => 10,
                'scope' => BillingScope::Sales->value,
                'is_active' => true,
            ])
            ->assertRedirect();

        app(TenantManager::class)->switch($this->alphaTenant);
        $discount = Discount::query()->where('name', 'Portal Discount 10%')->firstOrFail();
        $this->createdDiscountIds[] = $discount->id;

        $doctor = User::query()->create([
            'name' => 'Portal Doc',
            'email' => 'portal.doc.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;
        app(TenantManager::class)->reset();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/discounts')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Discounts/Index')
                ->where('canManageBilling', true)
                ->has('currency')
                ->has('discounts'));

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->put("/portal/discounts/{$discount->id}", [
                'name' => 'Portal Discount 12%',
                'type' => DiscountType::Percentage->value,
                'value' => 12,
                'scope' => BillingScope::Both->value,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->delete("/portal/discounts/{$discount->id}")
            ->assertRedirect();

        // 4. Doctor without billing.manage can view (canManageBilling=false) but gets 403 on write
        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->get('/portal/suppliers')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Suppliers/Index')
                ->where('canManageBilling', false));

        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->get('/portal/suppliers/create')
            ->assertStatus(403);

        app(TenantManager::class)->switch($this->alphaTenant);
        $activeSupplier = Supplier::query()->create(['name' => 'Active Supplier For Auth Test']);
        $this->createdSupplierIds[] = $activeSupplier->id;
        app(TenantManager::class)->reset();

        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->get("/portal/suppliers/{$activeSupplier->id}/edit")
            ->assertStatus(403);

        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->post('/portal/suppliers', ['name' => 'Unauthorized'])
            ->assertStatus(403);

        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->post('/portal/taxes', ['name' => 'Unauthorized', 'rate' => 5])
            ->assertStatus(403);

        $this->actingAs($doctor, 'web')
            ->withSession($session)
            ->post('/portal/discounts', ['name' => 'Unauthorized', 'type' => 'percentage', 'value' => 5])
            ->assertStatus(403);
    }
}
