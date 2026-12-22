<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\PatientGender;
use App\Models\Client;
use App\Models\DoseAdministration;
use App\Models\InventoryBatch;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\ReproductiveCase;
use App\Models\ReproductiveVisit;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReproductiveSyncTest extends TestCase
{
    private string $token;

    private Tenant $tenant;

    private User $veterinarian;

    private Client $client;

    private Patient $mare;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $loginResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => 'john.miller@alphavet.com',
                'password' => 'password123',
            ]);

        $this->token = (string) $loginResponse->json('token');
        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        DoseAdministration::query()->whereNotNull('reproductive_case_id')->delete();
        ReproductiveVisit::withTrashed()->forceDelete();
        ReproductiveCase::withTrashed()->forceDelete();

        $this->veterinarian = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->client = Client::factory()->create();
        $this->mare = Patient::factory()->create([
            'client_id' => $this->client->id,
            'species' => 'equine',
            'gender' => PatientGender::IntactFemale,
        ]);

        $tenantManager->reset();
    }

    private function apiHeaders(): array
    {
        return [
            'X-Tenant-ID' => 'alphavet',
            'Authorization' => "Bearer {$this->token}",
        ];
    }

    public function test_sync_pull_returns_reproductive_cases_and_visits_with_decoded_json_arrays_and_soft_deletes(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->mare->id]);
        $visit = ReproductiveVisit::factory()->create([
            'reproductive_case_id' => $reproCase->id,
            'cervix' => ['open', 'relaxed'],
            'insemination_time_advice' => ['tonight', 'tomorrow_morning'],
        ]);
        $deletedVisit = ReproductiveVisit::factory()->create([
            'reproductive_case_id' => $reproCase->id,
            'visit_number' => 2,
        ]);
        $deletedVisit->delete();
        $tenantManager->reset();

        $resp = $this->withHeaders($this->apiHeaders())
            ->getJson('/api/v1/sync/pull');

        $resp->assertStatus(200);
        $cases = collect($resp->json('deltas.reproductive_cases'));
        $visits = collect($resp->json('deltas.reproductive_visits'));

        $this->assertTrue($cases->contains('id', $reproCase->id));
        $pulledVisit = $visits->firstWhere('id', $visit->id);
        $this->assertNotNull($pulledVisit);
        $this->assertIsArray($pulledVisit['cervix']);
        $this->assertEquals(['open', 'relaxed'], $pulledVisit['cervix']);
        $this->assertIsArray($pulledVisit['insemination_time_advice']);
        $this->assertEquals(['tonight', 'tomorrow_morning'], $pulledVisit['insemination_time_advice']);

        $pulledDeleted = $visits->firstWhere('id', $deletedVisit->id);
        $this->assertNotNull($pulledDeleted);
        $this->assertNotNull($pulledDeleted['deleted_at']);
    }

    public function test_sync_push_creates_updates_and_rolls_up_reproductive_entities(): void
    {
        $caseId = (string) Str::uuid();
        $visitId = (string) Str::uuid();

        $resp = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_case',
                        'entity_id' => $caseId,
                        'action' => 'create',
                        'payload' => [
                            'id' => $caseId,
                            'patient_id' => $this->mare->id,
                            'cycle_type' => 'breeding_tracking',
                            'status' => 'inseminated',
                            'insemination_date' => '2026-05-01',
                        ],
                    ],
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_visit',
                        'entity_id' => $visitId,
                        'action' => 'create',
                        'payload' => [
                            'id' => $visitId,
                            'reproductive_case_id' => $caseId,
                            'visit_number' => 1,
                            'visit_date' => '2026-05-15 10:00:00',
                            'pregnancy_check' => 'pregnant',
                            'cervix' => ['closed', 'rigid'],
                            'insemination_time_advice' => ['as_soon_as_possible'],
                            'next_visit_date' => '2026-05-29',
                        ],
                    ],
                ],
            ]);

        $resp->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.status', 'applied');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $case = ReproductiveCase::query()->findOrFail($caseId);
        $this->assertEquals('pregnant', $case->latest_pregnancy_status?->value);
        $this->assertEquals('2026-05-29', $case->next_visit_date?->toDateString());
        $this->assertEquals('pregnant', $case->status->value);

        $visit = ReproductiveVisit::query()->findOrFail($visitId);
        $this->assertEquals(['closed', 'rigid'], $visit->cervix);
        $tenantManager->reset();
    }

    public function test_sync_push_handles_out_of_order_visit_by_provisioning_placeholder_case(): void
    {
        $missingCaseId = (string) Str::uuid();
        $visitId = (string) Str::uuid();

        $resp = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_visit',
                        'entity_id' => $visitId,
                        'action' => 'create',
                        'payload' => [
                            'id' => $visitId,
                            'reproductive_case_id' => $missingCaseId,
                            'patient_id' => $this->mare->id,
                            'visit_number' => 1,
                            'visit_date' => '2026-06-01 08:00:00',
                            'right_ovary' => 'Follicle 40mm',
                        ],
                    ],
                ],
            ]);

        $resp->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $placeholderCase = ReproductiveCase::query()->findOrFail($missingCaseId);
        $this->assertTrue($placeholderCase->is_placeholder);
        $this->assertDatabaseHas('reproductive_visits', ['id' => $visitId, 'reproductive_case_id' => $missingCaseId], 'tenant');
        $tenantManager->reset();
    }

    public function test_sync_push_preserves_unspecified_fields_with_patch_semantics(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->mare->id]);
        $visit = ReproductiveVisit::factory()->create([
            'reproductive_case_id' => $reproCase->id,
            'right_ovary' => 'Follicle 38mm',
            'left_ovary' => 'CL present',
            'notes' => 'Keep me intact',
        ]);
        $tenantManager->reset();

        $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_visit',
                        'entity_id' => $visit->id,
                        'action' => 'update',
                        'payload' => [
                            'id' => $visit->id,
                            'right_ovary' => 'Follicle 42mm',
                        ],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied');

        $tenantManager->switch($this->tenant);
        $visit->refresh();
        $this->assertEquals('Follicle 42mm', $visit->right_ovary);
        $this->assertEquals('CL present', $visit->left_ovary);
        $this->assertEquals('Keep me intact', $visit->notes);
        $tenantManager->reset();
    }

    public function test_sync_push_rejects_mutation_on_server_signed_reproductive_visit(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->mare->id]);
        $visit = ReproductiveVisit::factory()->signed()->create([
            'reproductive_case_id' => $reproCase->id,
            'signed_by' => $this->veterinarian->id,
            'right_ovary' => 'Immutable value',
        ]);
        $tenantManager->reset();

        $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_visit',
                        'entity_id' => $visit->id,
                        'action' => 'update',
                        'payload' => [
                            'id' => $visit->id,
                            'right_ovary' => 'Tampered offline',
                        ],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('results.0.status', 'rejected');

        $tenantManager->switch($this->tenant);
        $visit->refresh();
        $this->assertEquals('Immutable value', $visit->right_ovary);
        $tenantManager->reset();
    }

    public function test_sync_push_promotes_placeholder_case_and_supports_sign_action(): void
    {
        $caseId = (string) Str::uuid();
        $visitId = (string) Str::uuid();

        // 1. Out-of-order visit creates placeholder case
        $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_visit',
                        'entity_id' => $visitId,
                        'action' => 'create',
                        'payload' => [
                            'id' => $visitId,
                            'reproductive_case_id' => $caseId,
                            'patient_id' => $this->mare->id,
                            'visit_number' => 1,
                            'visit_date' => '2026-06-01 08:00:00',
                        ],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied');

        // 2. Real case mutation promotes placeholder (is_placeholder = false) and calculates EDD
        $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_case',
                        'entity_id' => $caseId,
                        'action' => 'create',
                        'payload' => [
                            'id' => $caseId,
                            'patient_id' => $this->mare->id,
                            'title' => 'Promoted Cycle',
                            'insemination_date' => '2026-01-01',
                        ],
                    ],
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'reproductive_visit',
                        'entity_id' => $visitId,
                        'action' => 'sign',
                        'payload' => [
                            'id' => $visitId,
                        ],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.status', 'applied');

        $this->withHeaders($this->apiHeaders())
            ->getJson('/api/v1/reproductive-cases')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Promoted Cycle')
            ->assertJsonPath('data.0.expected_delivery_date', '2026-12-07');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $visit = ReproductiveVisit::query()->findOrFail($visitId);
        $this->assertTrue($visit->is_signed);
        $tenantManager->reset();
    }

    public function test_sync_push_supports_reproductive_dose_and_rejects_signed_visit_dose(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $product = InventoryProduct::query()->create([
            'name' => 'PGF2a 5mg/ml',
            'sku' => 'PGF-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '10.0000',
        ]);
        $batch = InventoryBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'PGF-LOT-1',
            'expiration_date' => '2028-12-31',
            'cost_per_base_unit' => '4.0000',
            'initial_base_quantity' => '10.0000',
            'current_base_balance' => '10.0000',
        ]);

        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->mare->id]);
        $unsignedVisit = ReproductiveVisit::factory()->create(['reproductive_case_id' => $reproCase->id]);
        $signedVisit = ReproductiveVisit::factory()->signed()->create([
            'reproductive_case_id' => $reproCase->id,
            'visit_number' => 2,
            'signed_by' => $this->veterinarian->id,
        ]);
        $tenantManager->reset();

        $dose1Id = (string) Str::uuid();
        $dose2Id = (string) Str::uuid();

        $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'dose_administration',
                        'entity_id' => $dose1Id,
                        'action' => 'create',
                        'payload' => [
                            'id' => $dose1Id,
                            'reproductive_case_id' => $reproCase->id,
                            'reproductive_visit_id' => $unsignedVisit->id,
                            'product_id' => $product->id,
                            'dose_amount_base_units' => '2.5',
                            'route_administered' => 'IM',
                        ],
                    ],
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'entity_type' => 'dose_administration',
                        'entity_id' => $dose2Id,
                        'action' => 'create',
                        'payload' => [
                            'id' => $dose2Id,
                            'reproductive_case_id' => $reproCase->id,
                            'reproductive_visit_id' => $signedVisit->id,
                            'product_id' => $product->id,
                            'dose_amount_base_units' => '2.5',
                            'route_administered' => 'IM',
                        ],
                    ],
                ],
            ])
            ->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.status', 'rejected');

        $tenantManager->switch($this->tenant);
        $batch->refresh();
        $this->assertEquals('7.5000', $batch->current_base_balance);
        $this->assertDatabaseHas('dose_administrations', [
            'id' => $dose1Id,
            'reproductive_case_id' => $reproCase->id,
            'reproductive_visit_id' => $unsignedVisit->id,
            'patient_id' => $this->mare->id,
        ], 'tenant');
        $this->assertDatabaseMissing('dose_administrations', ['id' => $dose2Id], 'tenant');
        $tenantManager->reset();
    }
}
