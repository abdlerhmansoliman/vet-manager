<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\DoseAdministration;
use App\Models\InventoryBatch;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\ScheduledDose;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Str;
use Tests\TestCase;

class MedicationScheduleSyncTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private User $owner;

    private Client $client;

    private Patient $patient;

    private ClinicalCase $case;

    /** @var list<string> */
    private array $createdProductIds = [];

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
        $this->client = Client::factory()->create();
        $this->patient = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Breeze',
        ]);

        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-SYNC-MED-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Respiratory infection',
            'admitted_at' => now(),
        ]);

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if (class_exists(ScheduledDose::class)) {
            ScheduledDose::query()->where('case_id', $this->case->id)->delete();
        }
        if (class_exists(MedicationOrder::class)) {
            MedicationOrder::withTrashed()->where('case_id', $this->case->id)->forceDelete();
        }
        DoseAdministration::query()->where('case_id', $this->case->id)->delete();
        ClinicalCase::withTrashed()->where('id', $this->case->id)->forceDelete();

        if ($this->createdProductIds !== []) {
            InventoryBatch::query()->whereIn('product_id', $this->createdProductIds)->update(['current_base_balance' => '0.0000']);
        }

        $this->patient->forceDelete();
        $this->client->forceDelete();
        $tenantManager->reset();

        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'X-Tenant-ID' => 'alphavet',
            'Authorization' => "Bearer {$this->token}",
        ];
    }

    private function createProductWithStock(string $name, string $stock = '100.0000'): string
    {
        $productResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/inventory/products', [
                'name' => $name,
                'sku' => 'MSYNC-'.uniqid(),
                'base_unit' => MeasurementBaseUnit::Ml->value,
                'packaging_factor' => '100.0000',
            ]);

        $productResp->assertStatus(201);
        $productId = (string) $productResp->json('data.id');
        $this->createdProductIds[] = $productId;

        $this->withHeaders($this->headers())
            ->postJson('/api/v1/inventory/receive', [
                'product_id' => $productId,
                'batch_number' => 'LOT-'.uniqid(),
                'expiration_date' => '2028-12-31',
                'containers_count' => 1,
                'base_quantity_per_container' => $stock,
            ])->assertStatus(201);

        return $productId;
    }

    public function test_sync_pull_returns_medication_orders_scheduled_doses_and_reminder_settings(): void
    {
        $productId = $this->createProductWithStock('Tylosin', '100.0000');

        $createResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 3,
            ])->assertStatus(201);

        $orderId = $createResp->json('data.id');

        $pullResp = $this->withHeaders($this->headers())
            ->getJson('/api/v1/sync/pull');

        $pullResp->assertStatus(200)
            ->assertJsonStructure([
                'clinic_settings' => [
                    'notify_on_medication_due',
                    'medication_reminder_lead_minutes',
                    'medication_reminder_times',
                ],
                'deltas' => [
                    'medication_orders',
                    'scheduled_doses',
                ],
            ]);

        $orders = collect($pullResp->json('deltas.medication_orders'));
        $doses = collect($pullResp->json('deltas.scheduled_doses'));

        $this->assertTrue($orders->contains('id', $orderId));
        $this->assertCount(3, $doses->where('medication_order_id', $orderId));
    }

    public function test_sync_push_ingests_medication_order_create_administer_skip_and_discontinue_idempotently(): void
    {
        $productId = $this->createProductWithStock('Tulathromycin', '100.0000');

        $orderId = (string) Str::uuid();
        $doseIds = [
            (string) Str::uuid(),
            (string) Str::uuid(),
            (string) Str::uuid(),
            (string) Str::uuid(),
        ];
        $createIdempotency = (string) Str::uuid();

        $pushCreatePayload = [
            'mutations' => [
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => $createIdempotency,
                    'entity_type' => 'medication_order',
                    'entity_id' => $orderId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $orderId,
                        'case_id' => $this->case->id,
                        'product_id' => $productId,
                        'dose_amount_base_units' => '10.0000',
                        'route' => 'SC',
                        'frequency' => 'q24h',
                        'duration_days' => 4,
                        'started_at' => '2026-12-23T10:00:00Z',
                        'instructions' => 'Offline created',
                        'scheduled_dose_ids' => $doseIds,
                    ],
                ],
            ],
        ];

        $resp1 = $this->withHeaders($this->headers())->postJson('/api/v1/sync/push', $pushCreatePayload);
        $resp1->assertStatus(200)->assertJsonPath('results.0.status', 'applied');

        // Replay same idempotency_key: must NOT double-deduct
        $respReplay = $this->withHeaders($this->headers())->postJson('/api/v1/sync/push', $pushCreatePayload);
        $respReplay->assertStatus(200)->assertJsonPath('results.0.status', 'applied');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('90.0000', InventoryBatch::query()->where('product_id', $productId)->firstOrFail()->current_base_balance);
        $this->assertSame('administered', ScheduledDose::query()->findOrFail($doseIds[0])->status->value);
        $this->assertSame('pending', ScheduledDose::query()->findOrFail($doseIds[1])->status->value);
        $tenantManager->reset();

        // Administer Dose #2, Skip Dose #3, Discontinue Order -> Dose #4 cancelled
        $pushActionsResp = $this->withHeaders($this->headers())->postJson('/api/v1/sync/push', [
            'mutations' => [
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'scheduled_dose',
                    'entity_id' => $doseIds[1],
                    'action' => 'administer',
                    'payload' => [
                        'administered_at' => '2026-12-24T10:05:00Z',
                        'clinical_notes' => 'Offline dose 2',
                    ],
                ],
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'scheduled_dose',
                    'entity_id' => $doseIds[2],
                    'action' => 'skip',
                    'payload' => [
                        'reason' => 'Animal refused feed',
                    ],
                ],
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'medication_order',
                    'entity_id' => $orderId,
                    'action' => 'discontinue',
                    'payload' => [
                        'reason' => 'Course stopped offline',
                    ],
                ],
                // Invalid mutation on already cancelled dose 4 -> rejected without rolling back prior mutations
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'scheduled_dose',
                    'entity_id' => $doseIds[3],
                    'action' => 'administer',
                    'payload' => [],
                ],
            ],
        ]);

        $pushActionsResp->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.status', 'applied')
            ->assertJsonPath('results.2.status', 'applied')
            ->assertJsonPath('results.3.status', 'rejected');

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('80.0000', InventoryBatch::query()->where('product_id', $productId)->firstOrFail()->current_base_balance);
        $this->assertSame('administered', ScheduledDose::query()->findOrFail($doseIds[1])->status->value);
        $this->assertSame('skipped', ScheduledDose::query()->findOrFail($doseIds[2])->status->value);
        $this->assertSame('cancelled', ScheduledDose::query()->findOrFail($doseIds[3])->status->value);
        $this->assertSame('discontinued', MedicationOrder::query()->findOrFail($orderId)->status->value);
        $tenantManager->reset();

        // Edge case 1: discontinuing an already discontinued order via sync/push returns rejected cleanly
        $doubleDiscResp = $this->withHeaders($this->headers())->postJson('/api/v1/sync/push', [
            'mutations' => [
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'medication_order',
                    'entity_id' => $orderId,
                    'action' => 'discontinue',
                    'payload' => ['reason' => 'Double stop'],
                ],
            ],
        ]);
        $doubleDiscResp->assertStatus(200)->assertJsonPath('results.0.status', 'rejected');

        // Edge case 2: non-UUID idempotency_key (>36 chars) on offline create does not overflow ledger UUID column
        $nonUuidOrderId = (string) Str::uuid();
        $nonUuidResp = $this->withHeaders($this->headers())->postJson('/api/v1/sync/push', [
            'mutations' => [
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => 'offline-non-uuid-key-'.Str::uuid(),
                    'entity_type' => 'medication_order',
                    'entity_id' => $nonUuidOrderId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $nonUuidOrderId,
                        'case_id' => $this->case->id,
                        'product_id' => $productId,
                        'dose_amount_base_units' => '5.0000',
                        'frequency' => 'once',
                        'duration_days' => 1,
                    ],
                ],
            ],
        ]);
        $nonUuidResp->assertStatus(200)->assertJsonPath('results.0.status', 'applied');
    }
}
