<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\StaffRole;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\QtyAdjustment;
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

class QtyAdjustmentsPortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdAdjustmentIds = [];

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

        if ($this->createdAdjustmentIds !== []) {
            QtyAdjustment::query()->whereIn('id', $this->createdAdjustmentIds)->delete();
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

    public function test_portal_qty_adjustments_pages_store_and_movements_source_filter(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $product = InventoryProduct::query()->create([
            'name' => 'Portal Adj Drug '.uniqid(),
            'sku' => 'PAD-'.strtoupper(substr(uniqid(), -6)),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '10.0000',
            'default_purchase_price' => '75.0000',
        ]);
        $this->createdProductIds[] = $product->id;
        app(TenantManager::class)->reset();

        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get('/portal/qty-adjustments/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('QtyAdjustments/Create'));

        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->post('/portal/qty-adjustments', [
                'adjustment_type' => 'opening_stock',
                'product_id' => $product->id,
                'batch_number' => 'PAD-B1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 3,
                'unit_cost' => 75,
                'reason' => 'Initial stock count',
            ])->assertRedirect();

        app(TenantManager::class)->switch($this->alphaTenant);
        $adj = QtyAdjustment::query()->latest('created_at')->firstOrFail();
        $this->createdAdjustmentIds[] = $adj->id;
        app(TenantManager::class)->reset();

        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get('/portal/qty-adjustments?search=PAD-B1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('QtyAdjustments/Index')
                ->has('adjustments', 1)
            );

        $this->actingAs($this->owner, 'web')
            ->withHeaders($this->portalHeaders())
            ->get('/portal/inventory/movements?source_type=qty_adjust')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventory/Movements')
                ->where('filters.source_type', 'qty_adjust')
            );
    }

    public function test_unauthorized_staff_cannot_create_qty_adjustment_via_portal(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $doctor = User::query()->create([
            'name' => 'Dr. Portal Adj',
            'email' => 'dr.portal.adj.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;
        app(TenantManager::class)->reset();

        $this->actingAs($doctor, 'web')
            ->withHeaders($this->portalHeaders())
            ->get('/portal/qty-adjustments')
            ->assertOk();

        $this->actingAs($doctor, 'web')
            ->withHeaders($this->portalHeaders())
            ->post('/portal/qty-adjustments', [])
            ->assertForbidden();
    }
}
