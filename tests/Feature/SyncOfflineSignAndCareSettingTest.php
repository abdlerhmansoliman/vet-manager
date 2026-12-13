<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ClinicalCase;
use App\Models\InventoryBatch;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Visit;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SyncOfflineSignAndCareSettingTest extends TestCase
{
    private Tenant $tenant;

    private User $veterinarian;

    private Patient $patient;

    private ClinicalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $this->veterinarian = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->patient = Patient::factory()->create([
            'name_or_tag' => 'CareSetting Horse',
            'species' => 'Equine',
        ]);
        $this->case = ClinicalCase::factory()->create([
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->veterinarian->id,
            'case_type' => 'inpatient',
            'status' => 'open',
        ]);

        $tenantManager->reset();
    }

    public function test_offline_pre_signing_note_and_dose_are_accepted_when_signed_visit_syncs_first(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $product = InventoryProduct::firstOrCreate(
            ['sku' => 'SKU-SYNC-SIGN-01'],
            ['name' => 'Ketoprofen', 'base_unit' => 'ml']
        );

        InventoryBatch::firstOrCreate(
            ['batch_number' => 'BATCH-SYNC-SIGN-01', 'product_id' => $product->id],
            [
                'initial_base_quantity' => '100.0000',
                'current_base_quantity' => '100.0000',
                'expiration_date' => now()->addYear()->toDateString(),
            ]
        );

        $visitId = (string) Str::uuid();
        $noteId = (string) Str::uuid();
        $postSignNoteId = (string) Str::uuid();
        $doseId = (string) Str::uuid();
        $signedAt = now()->subMinutes(5);

        $loginResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => 'john.miller@alphavet.com',
                'password' => 'password123',
            ]);
        $token = (string) $loginResponse->json('token');

        $response = $this->withHeaders([
            'Authorization' => "Bearer {$token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sync/push', [
            'batch_id' => (string) Str::uuid(),
            'mutations' => [
                // 1. Signed visit arrives first
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'visit',
                    'entity_id' => $visitId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $visitId,
                        'case_id' => $this->case->id,
                        'title' => 'Offline Visit Signed',
                        'visit_type' => 'consultation',
                        'status' => 'signed',
                        'is_signed' => true,
                        'signed_at' => $signedAt->toIso8601String(),
                        'signed_by' => $this->veterinarian->name,
                        'visit_date' => $signedAt->copy()->subMinutes(10)->toIso8601String(),
                    ],
                ],
                // 2. Note recorded BEFORE/AT signed_at arrives after visit -> MUST SUCCEED
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'clinical_progress_note',
                    'entity_id' => $noteId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $noteId,
                        'clinical_case_id' => $this->case->id,
                        'visit_id' => $visitId,
                        'vet_id' => $this->veterinarian->id,
                        'temperature_c' => 38.6,
                        'heart_rate_bpm' => 42,
                        'recorded_at' => $signedAt->copy()->subMinutes(2)->toIso8601String(),
                        'created_at' => $signedAt->copy()->subMinutes(2)->toIso8601String(),
                    ],
                ],
                // 3. Dose recorded BEFORE/AT signed_at arrives after visit -> MUST SUCCEED
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'dose_administration',
                    'entity_id' => $doseId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $doseId,
                        'case_id' => $this->case->id,
                        'visit_id' => $visitId,
                        'patient_id' => $this->patient->id,
                        'product_id' => $product->id,
                        'dose_amount_base_units' => '5.0000',
                        'route_administered' => 'IV',
                        'administered_at' => $signedAt->copy()->subMinute()->toDateTimeString(),
                        'created_at' => $signedAt->copy()->subMinute()->toDateTimeString(),
                    ],
                ],
                // 4. Note created AFTER signed_at -> MUST STILL BE REJECTED
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'clinical_progress_note',
                    'entity_id' => $postSignNoteId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $postSignNoteId,
                        'clinical_case_id' => $this->case->id,
                        'visit_id' => $visitId,
                        'vet_id' => $this->veterinarian->id,
                        'temperature_c' => 39.9,
                        'recorded_at' => $signedAt->copy()->addMinutes(10)->toIso8601String(),
                        'created_at' => $signedAt->copy()->addMinutes(10)->toIso8601String(),
                    ],
                ],
            ],
        ]);

        $response->assertOk();
        $results = collect($response->json('results'));
        $this->assertSame('applied', $results->firstWhere('entity_id', $doseId)['status'] ?? null, json_encode($results->firstWhere('entity_id', $doseId)));

        $this->assertDatabaseHas('visits', ['id' => $visitId, 'is_signed' => 1], 'tenant');
        $this->assertDatabaseHas('clinical_progress_notes', ['id' => $noteId, 'visit_id' => $visitId, 'temperature_c' => 38.6], 'tenant');
        $this->assertDatabaseHas('dose_administrations', ['id' => $doseId, 'visit_id' => $visitId], 'tenant');
        $this->assertDatabaseMissing('clinical_progress_notes', ['id' => $postSignNoteId], 'tenant');

        $tenantManager->reset();
    }

    public function test_patient_profile_displays_derived_inpatient_care_setting_from_active_cases(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $this->assertSame('inpatient', $this->patient->fresh()->currentCareSetting());
        $tenantManager->reset();

        $this->actingAs($this->veterinarian, 'web')
            ->withHeader('X-Tenant-ID', 'alphavet')
            ->get("/portal/patients/{$this->patient->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Patients/Show')
                ->where('currentCareSetting', 'inpatient')
            );
    }
}
