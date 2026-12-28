<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Inventory\ReceiveStockAction;
use App\DTOs\Inventory\ReceiveStockDTO;
use App\Enums\MeasurementBaseUnit;
use App\Enums\TaxType;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryProductPortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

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

        if ($this->createdProductIds !== []) {
            $productsWithLedger = InventoryMovementLedger::query()
                ->whereIn('product_id', $this->createdProductIds)
                ->pluck('product_id')
                ->unique()
                ->all();
            $deletable = array_diff($this->createdProductIds, $productsWithLedger);
            if ($deletable !== []) {
                InventoryProduct::query()->whereIn('id', $deletable)->delete();
            }
        }
        if ($this->createdTaxIds !== []) {
            Tax::withTrashed()->whereIn('id', $this->createdTaxIds)->forceDelete();
        }

        $tenantManager->reset();
        parent::tearDown();
    }

    public function test_product_show_displays_details_batches_and_recent_movements_and_edit_updates_product(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $tax = Tax::query()->create([
            'name' => 'Test VAT',
            'type' => TaxType::Percentage,
            'rate' => '14.0000',
            'scope' => 'both',
            'is_active' => true,
        ]);
        $this->createdTaxIds[] = $tax->id;

        $product = InventoryProduct::query()->create([
            'name' => 'Amoxicillin Portal Test',
            'sku' => 'AMX-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'reorder_threshold' => '20.0000',
        ]);
        $this->createdProductIds[] = $product->id;

        $receive = app(ReceiveStockAction::class);
        for ($i = 1; $i <= 6; $i++) {
            $receive->execute(new ReceiveStockDTO(
                productId: $product->id,
                batchNumber: "LOT-00{$i}",
                expirationDate: now()->addYear()->toDateString(),
                containersCount: 1,
                baseQuantityPerContainer: '100.0000',
            ), $this->owner);
        }
        app(TenantManager::class)->reset();

        $session = ['active_tenant_id' => $this->alphaTenant->id];

        // Show page renders product, 6 batches, and at least 5 movements (up to 10)
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/inventory/{$product->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventory/Show')
                ->where('product.id', $product->id)
                ->has('product.batches', 6)
                ->has('movements', 6));

        // Edit page renders
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/inventory/{$product->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Inventory/Edit')
                ->where('product.id', $product->id)
                ->has('taxes'));

        // Update product redirects to show
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->put("/portal/inventory/{$product->id}", [
                'name' => 'Amoxicillin Updated',
                'sku' => $product->sku,
                'base_unit' => MeasurementBaseUnit::Ml->value,
                'packaging_factor' => 50,
                'reorder_threshold' => 15,
                'tax_id' => $tax->id,
                'default_purchase_price' => 85.5,
                'selling_price' => 120,
            ])
            ->assertRedirect(route('portal.inventory.show', $product->id));

        app(TenantManager::class)->switch($this->alphaTenant);
        $product->refresh();
        $this->assertSame('Amoxicillin Updated', $product->name);
        $this->assertSame($tax->id, $product->tax_id);
        $this->assertSame('85.5000', $product->default_purchase_price);
        $this->assertSame('120.0000', $product->selling_price);
        app(TenantManager::class)->reset();
    }
}
