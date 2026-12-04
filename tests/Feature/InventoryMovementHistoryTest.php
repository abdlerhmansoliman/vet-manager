<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\StockMovementType;
use App\Models\InventoryBatch;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryMovementHistoryTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        app(TenantManager::class)->switch($this->tenant);

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
    }

    public function test_portal_and_api_return_filtered_inventory_movement_history(): void
    {
        $product = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Amoxicillin History Test',
            'sku' => 'AMOX-HIST-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'is_controlled' => false,
            'reorder_threshold' => '10.0000',
        ]);

        $batch = InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'LOT-HIST-01',
            'expiration_date' => now()->addYear()->format('Y-m-d'),
            'current_base_balance' => '80.0000',
        ]);

        InventoryMovementLedger::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'movement_type' => StockMovementType::Receive,
            'quantity' => '100.0000',
            'balance_after' => '100.0000',
            'reason' => 'Initial supplier delivery',
            'recorded_by_user_id' => $this->owner->id,
            'created_at' => now()->subMinute(),
        ]);

        InventoryMovementLedger::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'movement_type' => StockMovementType::WastageDiscard,
            'quantity' => '20.0000',
            'balance_after' => '80.0000',
            'reason' => 'Broken vial',
            'recorded_by_user_id' => $this->owner->id,
            'created_at' => now(),
        ]);

        // Portal movements page
        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->get('/portal/inventory/movements?product_id='.$product->id)
            ->assertStatus(200);

        // Portal inventory index (includes recentMovements)
        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->get('/portal/inventory')
            ->assertStatus(200);

        // API movements endpoint with filter
        $token = $this->owner->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withToken($token)
            ->getJson('/api/v1/inventory/movements?product_id='.$product->id.'&movement_type=wastage_discard')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.movement_type', 'wastage_discard')
            ->assertJsonPath('data.0.is_deduction', true)
            ->assertJsonPath('data.0.reason', 'Broken vial')
            ->assertJsonPath('data.0.batch.batch_number', 'LOT-HIST-01');
    }
}
