<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Inventory\ConsumeStockAction;
use App\Actions\Inventory\ReceiveStockAction;
use App\DTOs\Inventory\ConsumeStockDTO;
use App\DTOs\Inventory\ReceiveStockDTO;
use App\Enums\BillingScope;
use App\Enums\ContainerStatus;
use App\Enums\DiscountType;
use App\Enums\MeasurementBaseUnit;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Enums\StockMovementType;
use App\Enums\TaxType;
use App\Models\Discount;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\InvoiceReturn;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\LowStockDetectedNotification;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PurchaseReturnsApiTest extends TestCase
{
    private string $token;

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
        ];
    }

    private function createSupplier(string $name = 'Return Supplier'): Supplier
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $s = Supplier::query()->create(['name' => $name.' '.uniqid()]);
        $this->createdSupplierIds[] = $s->id;
        app(TenantManager::class)->reset();

        return $s;
    }

    private function createProduct(string $name = 'Return Drug', string $factor = '10.0000', string $reorder = '0.0000'): InventoryProduct
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $p = InventoryProduct::query()->create([
            'name' => $name.' '.uniqid(),
            'sku' => 'RET-'.strtoupper(substr(uniqid(), -6)),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => $factor,
            'reorder_threshold' => $reorder,
            'default_purchase_price' => '100.0000',
        ]);
        $this->createdProductIds[] = $p->id;
        app(TenantManager::class)->reset();

        return $p;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     */
    private function postPurchaseInvoice(Supplier $supplier, array $items, array $overrides = []): PurchaseInvoice
    {
        $payload = array_merge([
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => $items,
        ], $overrides);

        $res = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchases', $payload);
        $res->assertCreated();
        $id = (string) $res->json('data.id');
        $this->createdInvoiceIds[] = $id;

        app(TenantManager::class)->switch($this->alphaTenant);
        $inv = PurchaseInvoice::query()->with('items')->findOrFail($id);
        app(TenantManager::class)->reset();

        return $inv;
    }

    public function test_invoice_linked_partial_and_full_returns_update_invoice_status_and_block_further_returns(): void
    {
        $supplier = $this->createSupplier();
        $prodA = $this->createProduct('Drug A');
        $prodB = $this->createProduct('Drug B');

        $invoice = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $prodA->id,
                'batch_number' => 'RET-A1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 10,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
            [
                'product_id' => $prodB->id,
                'batch_number' => 'RET-B1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 20,
                'base_quantity_per_container' => 10,
                'unit_price' => 50,
            ],
        ]);

        $itemA = $invoice->items->firstWhere('product_id', $prodA->id);
        $itemB = $invoice->items->firstWhere('product_id', $prodB->id);

        // Scenario 1: Partial return 4 of A
        $res1 = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [
                ['purchase_invoice_item_id' => $itemA->id, 'containers_count' => 4],
            ],
        ]);
        $res1->assertCreated()
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.total_amount', '400.00');
        $this->createdReturnIds[] = (string) $res1->json('data.id');

        // Verify original invoice return_status = partial
        $this->withHeaders($this->authHeaders())
            ->getJson("/api/v1/purchases/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.return_status', 'partial')
            ->assertJsonPath('data.returned_amount', '400.00');

        // Check returnable items endpoint shows 6 remaining for A and 20 for B
        $returnableRes = $this->withHeaders($this->authHeaders())
            ->getJson("/api/v1/purchase-returns/invoices/{$invoice->id}/returnable-items");
        $returnableRes->assertOk();
        $returnableItems = collect($returnableRes->json('data.items'));
        $this->assertSame(6, $returnableItems->firstWhere('purchase_invoice_item_id', $itemA->id)['max_returnable_containers']);
        $this->assertSame(20, $returnableItems->firstWhere('purchase_invoice_item_id', $itemB->id)['max_returnable_containers']);

        // Scenario 2: Second return finishes remaining 6 of A + 20 of B -> full
        $res2 = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [
                ['purchase_invoice_item_id' => $itemA->id, 'containers_count' => 6],
                ['purchase_invoice_item_id' => $itemB->id, 'containers_count' => 20],
            ],
        ]);
        $res2->assertCreated()->assertJsonPath('data.total_amount', '1600.00');
        $this->createdReturnIds[] = (string) $res2->json('data.id');

        $this->withHeaders($this->authHeaders())
            ->getJson("/api/v1/purchases/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.return_status', 'full')
            ->assertJsonPath('data.returned_amount', '2000.00');

        // 3rd return attempt rejected
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'items' => [
                ['purchase_invoice_item_id' => $itemA->id, 'containers_count' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_overlapping_drafts_concurrency_guard_blocks_second_post(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct('Overlap Drug');

        $invoice = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'OVLP-1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 10,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
        ]);
        $item = $invoice->items->first();

        // Draft 1 requests 7
        $d1 = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 7]],
        ])->assertCreated();
        $d1Id = (string) $d1->json('data.id');
        $this->createdReturnIds[] = $d1Id;

        // Draft 2 also requests 7 (allowed as draft while Draft 1 is unposted)
        $d2 = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 7]],
        ])->assertCreated();
        $d2Id = (string) $d2->json('data.id');
        $this->createdReturnIds[] = $d2Id;

        // Post Draft 1 -> succeeds
        $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchase-returns/{$d1Id}/post")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        // Post Draft 2 -> fails 422 because only 3 remain
        $this->withHeaders($this->authHeaders())
            ->postJson("/api/v1/purchase-returns/{$d2Id}/post")
            ->assertStatus(422);
    }

    public function test_rejects_exceeding_qty_foreign_item_duplicate_item_and_draft_invoice(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct('Val Drug');

        $postedInv = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'VAL-1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 5,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
        ]);
        $postedItem = $postedInv->items->first();

        $otherInv = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'VAL-2',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 5,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
        ]);
        $otherItem = $otherInv->items->first();

        // Draft invoice
        $draftRes = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'save_and_post' => false,
            'items' => [
                ['product_id' => $product->id, 'containers_count' => 3, 'base_quantity_per_container' => 10, 'unit_price' => 100],
            ],
        ])->assertCreated();
        $draftInvId = (string) $draftRes->json('data.id');
        $this->createdInvoiceIds[] = $draftInvId;

        // Scenario 4: Qty > remaining
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $postedInv->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $postedItem->id, 'containers_count' => 6]],
        ])->assertStatus(422);

        // Scenario 5: Item from another invoice
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $postedInv->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $otherItem->id, 'containers_count' => 1]],
        ])->assertStatus(422);

        // Scenario 6: Duplicate purchase_invoice_item_id in same return
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $postedInv->id,
            'return_date' => now()->toDateString(),
            'items' => [
                ['purchase_invoice_item_id' => $postedItem->id, 'containers_count' => 2],
                ['purchase_invoice_item_id' => $postedItem->id, 'containers_count' => 2],
            ],
        ])->assertStatus(422);

        // Scenario 7: Return against draft invoice
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $draftInvId,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $postedItem->id, 'containers_count' => 1]],
        ])->assertStatus(422);
    }

    public function test_partially_consumed_batch_caps_return_at_sealed_containers_and_protects_open_containers(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct('Partial Batch Drug', '10.0000');

        $invoice = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'PART-1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 10,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
        ]);
        $item = $invoice->items->first();

        // Consume 65 ml -> depletes 6 containers and opens 1 container (35 ml left in Open), leaving 3 Sealed
        app(TenantManager::class)->switch($this->alphaTenant);
        app(ConsumeStockAction::class)->execute(
            new ConsumeStockDTO(productId: $product->id, quantity: '65.0000', reason: 'Clinical usage'),
            $this->owner,
        );
        app(TenantManager::class)->reset();

        // Requesting 4 fails (only 3 Sealed left)
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 4]],
        ])->assertStatus(422);

        // Requesting 3 succeeds and leaves the Open container untouched
        $res = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 3]],
        ])->assertCreated();
        $this->createdReturnIds[] = (string) $res->json('data.id');

        app(TenantManager::class)->switch($this->alphaTenant);
        $openCount = InventoryContainer::query()
            ->where('batch_id', $item->inventory_batch_id)
            ->where('status', ContainerStatus::Open)
            ->count();
        $sealedCount = InventoryContainer::query()
            ->where('batch_id', $item->inventory_batch_id)
            ->where('status', ContainerStatus::Sealed)
            ->count();
        $this->assertSame(1, $openCount);
        $this->assertSame(0, $sealedCount);
        app(TenantManager::class)->reset();
    }

    public function test_expired_batch_return_is_allowed_and_split_batch_targets_exact_batch_with_ledger_and_alert(): void
    {
        Notification::fake();

        $supplier = $this->createSupplier();
        $product = $this->createProduct('Split & Expired Drug', '10.0000', '25.0000');

        // Receive an already-expired batch via ReceiveStockAction (e.g. aged inventory)
        app(TenantManager::class)->switch($this->alphaTenant);
        $expiredReceive = app(ReceiveStockAction::class)->execute(
            new ReceiveStockDTO(
                productId: $product->id,
                batchNumber: 'EXP-OLD',
                expirationDate: now()->subDays(10)->toDateString(),
                packageBuyPrice: '80.0000',
                containersCount: 2,
                baseQuantityPerContainer: '10.0000',
            ),
            $this->owner,
        );
        $expiredBatch = $expiredReceive['batch'];
        app(TenantManager::class)->reset();

        // Scenario 10: Standalone return of expired batch succeeds
        $expRes = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'standalone',
            'supplier_id' => $supplier->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [
                [
                    'product_id' => $product->id,
                    'inventory_batch_id' => $expiredBatch->id,
                    'containers_count' => 2,
                    'unit_price' => 80,
                ],
            ],
        ])->assertCreated();
        $this->createdReturnIds[] = (string) $expRes->json('data.id');

        // Scenario 11 & 12: Split batch invoice -> returning B2 leaves B1 untouched, writes ledger + triggers low stock alert
        $invoice = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'SPLT-B1',
                'expiration_date' => now()->addMonths(6)->toDateString(),
                'containers_count' => 2,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
            [
                'product_id' => $product->id,
                'batch_number' => 'SPLT-B2',
                'expiration_date' => now()->addMonths(12)->toDateString(),
                'containers_count' => 3,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
        ]);
        $b1Item = $invoice->items->firstWhere('batch_number', 'SPLT-B1');
        $b2Item = $invoice->items->firstWhere('batch_number', 'SPLT-B2');

        $splitRes = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [['purchase_invoice_item_id' => $b2Item->id, 'containers_count' => 3]],
        ])->assertCreated();
        $retId = (string) $splitRes->json('data.id');
        $this->createdReturnIds[] = $retId;

        app(TenantManager::class)->switch($this->alphaTenant);
        $b1 = InventoryBatch::query()->findOrFail($b1Item->inventory_batch_id);
        $b2 = InventoryBatch::query()->findOrFail($b2Item->inventory_batch_id);
        $this->assertSame('20.0000', (string) $b1->current_base_balance);
        $this->assertSame('0.0000', (string) $b2->current_base_balance);

        $ledger = InventoryMovementLedger::query()
            ->where('operation_id', $retId)
            ->where('batch_id', $b2->id)
            ->first();
        $this->assertNotNull($ledger);
        $this->assertSame(StockMovementType::PurchaseReturn, $ledger->movement_type);
        $this->assertSame('-30.0000', (string) $ledger->quantity);
        app(TenantManager::class)->reset();

        Notification::assertSentTo($this->owner, LowStockDetectedNotification::class);
    }

    public function test_rejects_invalid_numeric_quantities_and_prices(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct('Num Drug');
        $invoice = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'NUM-1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 5,
                'base_quantity_per_container' => 10,
                'unit_price' => 100,
            ],
        ]);
        $item = $invoice->items->first();

        foreach ([0, -2, 1.5, 'abc'] as $badQty) {
            $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
                'return_mode' => 'invoice_linked',
                'purchase_invoice_id' => $invoice->id,
                'return_date' => now()->toDateString(),
                'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => $badQty]],
            ])->assertStatus(422);
        }

        // Negative price in standalone
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'standalone',
            'supplier_id' => $supplier->id,
            'return_date' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $product->id,
                    'inventory_batch_id' => $item->inventory_batch_id,
                    'containers_count' => 1,
                    'unit_price' => -10,
                ],
            ],
        ])->assertStatus(422);
    }

    public function test_standalone_validations_and_editable_price_tax_discount(): void
    {
        $supplier = $this->createSupplier();
        $prodA = $this->createProduct('Stand A');
        $prodB = $this->createProduct('Stand B');

        app(TenantManager::class)->switch($this->alphaTenant);
        $tax = Tax::query()->create([
            'name' => 'VAT 14',
            'type' => TaxType::Percentage,
            'rate' => '14.0000',
            'scope' => BillingScope::Purchases,
            'is_active' => true,
        ]);
        $this->createdTaxIds[] = $tax->id;

        $batchA = app(ReceiveStockAction::class)->execute(
            new ReceiveStockDTO(
                productId: $prodA->id,
                batchNumber: 'STND-A1',
                expirationDate: now()->addYear()->toDateString(),
                packageBuyPrice: '100.0000',
                containersCount: 5,
                baseQuantityPerContainer: '10.0000',
            ),
            $this->owner,
        )['batch'];
        app(TenantManager::class)->reset();

        // Scenario 15: Batch belongs to prodA, sent with prodB -> 422
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'standalone',
            'supplier_id' => $supplier->id,
            'return_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $prodB->id, 'inventory_batch_id' => $batchA->id, 'containers_count' => 1, 'unit_price' => 100],
            ],
        ])->assertStatus(422);

        // Scenario 16: Duplicate batch in same standalone return -> 422
        $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'standalone',
            'supplier_id' => $supplier->id,
            'return_date' => now()->toDateString(),
            'items' => [
                ['product_id' => $prodA->id, 'inventory_batch_id' => $batchA->id, 'containers_count' => 1, 'unit_price' => 100],
                ['product_id' => $prodA->id, 'inventory_batch_id' => $batchA->id, 'containers_count' => 1, 'unit_price' => 100],
            ],
        ])->assertStatus(422);

        // Scenario 14 & 17: Valid standalone return with custom price, tax, and discount
        $res = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'standalone',
            'supplier_id' => $supplier->id,
            'return_date' => now()->toDateString(),
            'discount_type' => DiscountType::Fixed->value,
            'discount_value' => 20,
            'save_and_post' => true,
            'items' => [
                [
                    'product_id' => $prodA->id,
                    'inventory_batch_id' => $batchA->id,
                    'containers_count' => 2,
                    'unit_price' => 110,
                    'tax_id' => $tax->id,
                ],
            ],
        ]);
        // 2 * 110 = 220; -20 discount = 200 net; +14% tax (28) = 228.00
        $res->assertCreated()
            ->assertJsonPath('data.credit_applied_amount', '0.00')
            ->assertJsonPath('data.refundable_amount', '228.00')
            ->assertJsonPath('data.total_amount', '228.00');
        $this->createdReturnIds[] = (string) $res->json('data.id');
    }

    public function test_financial_settlement_credit_offset_and_refund_cases(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct('Settle Drug');

        // Case (a): Invoice 5000, paid 2000 (remaining 3000), return 1000 -> credit=1000, refundable=0, auto-paid
        $invA = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'SET-A',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 5,
                'base_quantity_per_container' => 10,
                'unit_price' => 1000,
            ],
        ], ['initial_payment_amount' => 2000, 'initial_payment_method' => PaymentMethod::Cash->value]);

        $retA = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invA->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [['purchase_invoice_item_id' => $invA->items->first()->id, 'containers_count' => 1]],
        ])->assertCreated();
        $retAId = (string) $retA->json('data.id');
        $this->createdReturnIds[] = $retAId;

        $retA->assertJsonPath('data.credit_applied_amount', '1000.00')
            ->assertJsonPath('data.refundable_amount', '0.00')
            ->assertJsonPath('data.payment_status', 'paid');

        // Scenario 20: Prevent overpayment on original invoice after return (only 2000 remaining now)
        $this->withHeaders($this->authHeaders())->postJson("/api/v1/purchases/{$invA->id}/payments", [
            'amount' => 2500,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::Cash->value,
        ])->assertStatus(422);

        // Scenario 21: Prevent refund payment when refundable_amount == 0
        $this->withHeaders($this->authHeaders())->postJson("/api/v1/purchase-returns/{$retAId}/payments", [
            'amount' => 100,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::Cash->value,
        ])->assertStatus(422);

        // Case (b): Invoice 5000, paid 4500 (remaining 500), return 1000 -> credit=500, refundable=500, invoice becomes paid
        $invB = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'SET-B',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 5,
                'base_quantity_per_container' => 10,
                'unit_price' => 1000,
            ],
        ], ['initial_payment_amount' => 4500, 'initial_payment_method' => PaymentMethod::Cash->value]);

        $retB = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invB->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [['purchase_invoice_item_id' => $invB->items->first()->id, 'containers_count' => 1]],
        ])->assertCreated();
        $retBId = (string) $retB->json('data.id');
        $this->createdReturnIds[] = $retBId;

        $retB->assertJsonPath('data.credit_applied_amount', '500.00')
            ->assertJsonPath('data.refundable_amount', '500.00')
            ->assertJsonPath('data.payment_status', 'unpaid');

        $this->withHeaders($this->authHeaders())
            ->getJson("/api/v1/purchases/{$invB->id}")
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.remaining_amount', '0.00');

        // Over-refund rejected
        $this->withHeaders($this->authHeaders())->postJson("/api/v1/purchase-returns/{$retBId}/payments", [
            'amount' => 600,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::Cash->value,
        ])->assertStatus(422);

        // Valid refund 500 recorded with direction = in
        $this->withHeaders($this->authHeaders())->postJson("/api/v1/purchase-returns/{$retBId}/payments", [
            'amount' => 500,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::BankTransfer->value,
        ])->assertCreated()
            ->assertJsonPath('data.direction', 'in')
            ->assertJsonPath('invoice_return.payment_status', 'paid');
    }

    public function test_zero_total_return_posts_cleanly_without_zero_payment_row(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct('Free Drug');

        $invoice = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'FREE-1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 2,
                'base_quantity_per_container' => 10,
                'unit_price' => 0,
            ],
        ]);

        $res = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'save_and_post' => true,
            'items' => [['purchase_invoice_item_id' => $invoice->items->first()->id, 'containers_count' => 1]],
        ])->assertCreated();

        $retId = (string) $res->json('data.id');
        $this->createdReturnIds[] = $retId;

        $res->assertJsonPath('data.total_amount', '0.00')
            ->assertJsonPath('data.payment_status', 'paid');

        app(TenantManager::class)->switch($this->alphaTenant);
        $this->assertSame(0, Payment::query()->where('payable_type', 'invoice_return')->where('payable_id', $retId)->count());
        app(TenantManager::class)->reset();
    }

    public function test_draft_crud_posted_immutability_rbac_and_tenant_isolation(): void
    {
        $supplier = $this->createSupplier();
        $product = $this->createProduct('Life Drug');
        $invoice = $this->postPurchaseInvoice($supplier, [
            [
                'product_id' => $product->id,
                'batch_number' => 'LIFE-1',
                'expiration_date' => now()->addYear()->toDateString(),
                'containers_count' => 4,
                'base_quantity_per_container' => 10,
                'unit_price' => 50,
            ],
        ]);
        $item = $invoice->items->first();

        // Draft create, update, delete
        $draft = $this->withHeaders($this->authHeaders())->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 1]],
        ])->assertCreated();
        $draftId = (string) $draft->json('data.id');
        $this->createdReturnIds[] = $draftId;

        // Refund on draft rejected
        $this->withHeaders($this->authHeaders())->postJson("/api/v1/purchase-returns/{$draftId}/payments", [
            'amount' => 10,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::Cash->value,
        ])->assertStatus(422);

        $this->withHeaders($this->authHeaders())->putJson("/api/v1/purchase-returns/{$draftId}", [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 2]],
        ])->assertOk()->assertJsonPath('data.total_amount', '100.00');

        // Post
        $this->withHeaders($this->authHeaders())->postJson("/api/v1/purchase-returns/{$draftId}/post")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        // Posted immutability
        $this->withHeaders($this->authHeaders())->putJson("/api/v1/purchase-returns/{$draftId}", [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 1]],
        ])->assertStatus(422);
        $this->withHeaders($this->authHeaders())->deleteJson("/api/v1/purchase-returns/{$draftId}")->assertStatus(422);
        $this->withHeaders($this->authHeaders())->postJson("/api/v1/purchase-returns/{$draftId}/post")->assertStatus(422);

        // RBAC: Doctor without billing.manage can GET, gets 403 on mutations
        app(TenantManager::class)->switch($this->alphaTenant);
        $doctor = User::query()->create([
            'name' => 'Dr. Ret',
            'email' => 'dr.ret.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;
        app(TenantManager::class)->reset();

        $docLogin = $this->withHeader('X-Tenant-ID', 'alphavet')->postJson('/api/v1/auth/login', [
            'email' => $doctor->email,
            'password' => 'password123',
        ]);
        $docToken = (string) $docLogin->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->authHeaders($docToken))->getJson('/api/v1/purchase-returns')->assertOk();
        $this->withHeaders($this->authHeaders($docToken))->postJson('/api/v1/purchase-returns', [
            'return_mode' => 'invoice_linked',
            'purchase_invoice_id' => $invoice->id,
            'return_date' => now()->toDateString(),
            'items' => [['purchase_invoice_item_id' => $item->id, 'containers_count' => 1]],
        ])->assertForbidden();

        // Tenant isolation: equinecare cannot see alphavet return
        $eqLogin = $this->withHeader('X-Tenant-ID', 'equinecare')->postJson('/api/v1/auth/login', [
            'email' => 'sarah.jenkins@equinecare.com',
            'password' => 'password123',
        ]);
        $eqToken = (string) $eqLogin->json('token');
        $this->withHeaders($this->authHeaders($eqToken, 'equinecare'))
            ->getJson("/api/v1/purchase-returns/{$draftId}")
            ->assertNotFound();
    }
}
