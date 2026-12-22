<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\PatientGender;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\DoseAdministration;
use App\Models\InventoryBatch;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\ReproductiveCase;
use App\Models\ReproductiveVisit;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Visit;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReproductiveModuleTest extends TestCase
{
    private string $token;

    private Tenant $tenant;

    private Tenant $otherTenant;

    private User $veterinarian;

    private Client $client;

    private Patient $equineMare;

    private Patient $stallion;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');

        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $loginResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => 'john.miller@alphavet.com',
                'password' => 'password123',
            ]);

        $this->token = (string) $loginResponse->json('token');
        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $this->otherTenant = Tenant::query()->where('slug', 'equinecare')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        DoseAdministration::query()->whereNotNull('reproductive_case_id')->delete();
        ReproductiveVisit::withTrashed()->forceDelete();
        ReproductiveCase::withTrashed()->forceDelete();

        $this->veterinarian = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->client = Client::factory()->create(['name' => 'Alzain Equine Stable']);

        $this->equineMare = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Sahara Star',
            'species' => 'equine',
            'gender' => PatientGender::IntactFemale,
        ]);

        $this->stallion = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Desert King',
            'species' => 'equine',
            'gender' => PatientGender::IntactMale,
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

    private function actingAsPortalDoctor(): void
    {
        $this->post('/portal/login/authenticate', [
            'email' => 'john.miller@alphavet.com',
            'password' => 'password123',
            'tenant_id' => $this->tenant->id,
        ])->assertRedirect(route('portal.dashboard'));
    }

    public function test_can_create_reproductive_case_via_api_and_portal_with_sequential_case_numbers_across_species(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $camelFemale = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Nadia Camel',
            'species' => 'camel',
            'gender' => PatientGender::IntactFemale,
        ]);
        $tenantManager->reset();

        $apiResponse = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/reproductive-cases', [
                'patient_id' => $this->equineMare->id,
                'title' => 'Spring Breeding Cycle',
                'cycle_type' => 'breeding_tracking',
                'breeding_method' => 'fresh_ai',
                'sire_name' => 'Golden Stallion',
            ]);

        $apiResponse->assertStatus(201)
            ->assertJsonPath('data.patient_id', $this->equineMare->id)
            ->assertJsonPath('data.cycle_type', 'breeding_tracking')
            ->assertJsonPath('data.status', 'monitoring');

        $firstCaseNumber = (string) $apiResponse->json('data.case_number');
        $this->assertMatchesRegularExpression('/^REP-\d{4}-\d{4,}$/', $firstCaseNumber);

        $this->actingAsPortalDoctor();

        $portalResponse = $this->post('/portal/reproductive', [
            'patient_id' => $camelFemale->id,
            'title' => 'Camel Pregnancy Check',
            'cycle_type' => 'pregnancy_check',
            'breeding_method' => 'natural',
        ]);

        $portalResponse->assertRedirect();

        $tenantManager->switch($this->tenant);
        $camelCase = ReproductiveCase::query()->where('patient_id', $camelFemale->id)->firstOrFail();
        $this->assertNotEquals($firstCaseNumber, $camelCase->case_number);
        $this->assertMatchesRegularExpression('/^REP-\d{4}-\d{4,}$/', $camelCase->case_number);
        $tenantManager->reset();
    }

    public function test_expected_delivery_date_auto_calculates_by_species_and_preserves_manual_override(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $camel = Patient::factory()->create(['client_id' => $this->client->id, 'species' => 'camel', 'gender' => PatientGender::IntactFemale]);
        $cow = Patient::factory()->create(['client_id' => $this->client->id, 'species' => 'bovine', 'gender' => PatientGender::IntactFemale]);
        $cat = Patient::factory()->create(['client_id' => $this->client->id, 'species' => 'feline', 'gender' => PatientGender::IntactFemale]);
        $tenantManager->reset();

        $inseminationDate = '2026-01-01';

        $cases = [
            [$this->equineMare->id, '2026-12-07'], // +340 days
            [$camel->id, '2027-01-21'],           // +385 days
            [$cow->id, '2026-10-11'],             // +283 days
            [$cat->id, '2026-03-05'],             // +63 days
        ];

        foreach ($cases as [$patientId, $expectedEdd]) {
            $resp = $this->withHeaders($this->apiHeaders())
                ->postJson('/api/v1/reproductive-cases', [
                    'patient_id' => $patientId,
                    'cycle_type' => 'breeding_tracking',
                    'insemination_date' => $inseminationDate,
                ]);

            $resp->assertStatus(201)
                ->assertJsonPath('data.expected_delivery_date', $expectedEdd);
        }

        // Manual EDD override must be preserved
        $manualResp = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/reproductive-cases', [
                'patient_id' => $this->equineMare->id,
                'cycle_type' => 'breeding_tracking',
                'insemination_date' => $inseminationDate,
                'expected_delivery_date' => '2026-12-25',
            ]);

        $manualResp->assertStatus(201)
            ->assertJsonPath('data.expected_delivery_date', '2026-12-25');
    }

    public function test_patient_profile_exposes_reproductive_cases_for_females_and_hides_ui_flag_for_males(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        $tenantManager->reset();

        $apiResp = $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/patients/{$this->equineMare->id}/reproductive-cases");

        $apiResp->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $reproCase->id);

        $this->actingAsPortalDoctor();

        $this->get("/portal/patients/{$this->equineMare->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patients/Show')
                ->where('canShowReproductive', true)
                ->has('reproductiveCases', 1)
                ->where('reproductiveCases.0.id', $reproCase->id)
            );

        $this->get("/portal/patients/{$this->stallion->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patients/Show')
                ->where('canShowReproductive', false)
                ->has('reproductiveCases', 0)
            );
    }

    public function test_can_update_and_delete_unsigned_case_but_blocks_deleting_case_with_signed_visit(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $unsignedCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        $lockedCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        ReproductiveVisit::factory()->signed()->create([
            'reproductive_case_id' => $lockedCase->id,
            'signed_by' => $this->veterinarian->id,
        ]);
        $tenantManager->reset();

        $this->withHeaders($this->apiHeaders())
            ->putJson("/api/v1/reproductive-cases/{$unsignedCase->id}", [
                'title' => 'Updated Cycle Title',
                'status' => 'inseminated',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Updated Cycle Title')
            ->assertJsonPath('data.status', 'inseminated');

        $this->withHeaders($this->apiHeaders())
            ->deleteJson("/api/v1/reproductive-cases/{$unsignedCase->id}")
            ->assertStatus(200);

        $this->withHeaders($this->apiHeaders())
            ->deleteJson("/api/v1/reproductive-cases/{$lockedCase->id}")
            ->assertStatus(409);
    }

    public function test_can_create_sequential_visits_and_validates_all_reproductive_enums_and_multiselect_arrays(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        $tenantManager->reset();

        $visit1 = $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-cases/{$reproCase->id}/visits", [
                'visit_date' => '2026-04-01 09:30:00',
                'pregnancy_check' => 'non_pregnant',
                'right_ovary' => 'Follicle 38mm',
                'left_ovary' => 'NSF',
                'uterine_edema' => '2',
                'cervix' => ['open', 'relaxed'],
                'uterine_tone' => 'good',
                'uterus' => 'Mild estrous edema',
                'insemination_time_advice' => ['tonight', 'day_after_tomorrow_morning'],
                'medications_notes' => 'Deslorelin 1.5mg IM',
                'next_visit_date' => '2026-04-03',
            ]);

        $visit1->assertStatus(201)
            ->assertJsonPath('data.visit_number', 1)
            ->assertJsonPath('data.cervix', ['open', 'relaxed'])
            ->assertJsonPath('data.insemination_time_advice', ['tonight', 'day_after_tomorrow_morning'])
            ->assertJsonPath('data.uterine_edema', '2')
            ->assertJsonPath('data.uterine_tone', 'good');

        $visit2 = $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-cases/{$reproCase->id}/visits", [
                'visit_date' => '2026-04-03 10:00:00',
                'uterine_edema' => 'hyper_edema',
                'cervix' => ['closed', 'rigid'],
            ]);

        $visit2->assertStatus(201)
            ->assertJsonPath('data.visit_number', 2);

        // Invalid enum values rejected with 422
        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-cases/{$reproCase->id}/visits", [
                'visit_date' => '2026-04-04 10:00:00',
                'uterine_edema' => 'grade_99',
                'cervix' => ['invalid_state'],
                'uterine_tone' => 'excellent',
                'insemination_time_advice' => ['next_year'],
            ])
            ->assertStatus(422);
    }

    public function test_visit_rollup_updates_parent_case_and_handles_older_visit_edit_and_latest_visit_deletion(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->create([
            'patient_id' => $this->equineMare->id,
            'status' => 'inseminated',
            'insemination_date' => '2026-04-01',
        ]);
        $tenantManager->reset();

        $v1 = $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-cases/{$reproCase->id}/visits", [
                'visit_date' => '2026-04-05 09:00:00',
                'pregnancy_check' => 'non_pregnant',
                'next_visit_date' => '2026-04-15',
            ])->assertStatus(201)->json('data');

        $v2 = $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-cases/{$reproCase->id}/visits", [
                'visit_date' => '2026-04-15 09:00:00',
                'pregnancy_check' => 'pregnant',
                'next_visit_date' => '2026-04-29',
            ])->assertStatus(201)->json('data');

        $tenantManager->switch($this->tenant);
        $reproCase->refresh();
        $this->assertEquals('pregnant', $reproCase->latest_pregnancy_status?->value);
        $this->assertEquals('2026-04-29', $reproCase->next_visit_date?->toDateString());
        $this->assertEquals('pregnant', $reproCase->status->value);
        $tenantManager->reset();

        // Editing older visit #1 must NOT clobber latest visit #2 rollup
        $this->withHeaders($this->apiHeaders())
            ->putJson("/api/v1/reproductive-visits/{$v1['id']}", [
                'next_visit_date' => '2026-04-10',
                'notes' => 'Retrospective clarification',
            ])->assertStatus(200);

        $tenantManager->switch($this->tenant);
        $reproCase->refresh();
        $this->assertEquals('pregnant', $reproCase->latest_pregnancy_status?->value);
        $this->assertEquals('2026-04-29', $reproCase->next_visit_date?->toDateString());
        $tenantManager->reset();

        // Deleting latest unsigned visit #2 must fall back to visit #1
        $this->withHeaders($this->apiHeaders())
            ->deleteJson("/api/v1/reproductive-visits/{$v2['id']}")
            ->assertStatus(200);

        $tenantManager->switch($this->tenant);
        $reproCase->refresh();
        $this->assertEquals('non_pregnant', $reproCase->latest_pregnancy_status?->value);
        $this->assertEquals('2026-04-10', $reproCase->next_visit_date?->toDateString());
        $tenantManager->reset();
    }

    public function test_signing_visit_locks_updates_deletes_doses_and_media_while_allowing_new_visits(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        $visit = ReproductiveVisit::factory()->create(['reproductive_case_id' => $reproCase->id]);
        $product = InventoryProduct::query()->create([
            'name' => 'Oxytocin 10 IU/ml',
            'sku' => 'OXY-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
        ]);
        $tenantManager->reset();

        $file = UploadedFile::fake()->image('ultrasound1.jpg');
        $imgResp = $this->withHeaders($this->apiHeaders())
            ->post("/api/v1/reproductive-visits/{$visit->id}/images", [
                'file' => $file,
                'title' => 'R. Ovary 42mm',
            ]);
        $imgResp->assertStatus(201);
        $imageId = $imgResp->json('data.id');

        // Sign via API
        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-visits/{$visit->id}/sign")
            ->assertStatus(200)
            ->assertJsonPath('data.is_signed', true);

        // Mutations after sign return 409 Conflict
        $this->withHeaders($this->apiHeaders())
            ->putJson("/api/v1/reproductive-visits/{$visit->id}", ['notes' => 'Tamper'])
            ->assertStatus(409);

        $this->withHeaders($this->apiHeaders())
            ->deleteJson("/api/v1/reproductive-visits/{$visit->id}")
            ->assertStatus(409);

        $this->withHeaders($this->apiHeaders())
            ->deleteJson("/api/v1/reproductive-visits/{$visit->id}/images/{$imageId}")
            ->assertStatus(409);

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-visits/{$visit->id}/doses", [
                'product_id' => $product->id,
                'dose_amount_base_units' => 2,
                'route_administered' => 'IM',
            ])
            ->assertStatus(409);

        // Adding a new visit #2 on the same case still succeeds
        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-cases/{$reproCase->id}/visits", [
                'visit_date' => now()->addDay()->toDateTimeString(),
                'right_ovary' => 'Ovulated',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.visit_number', 2);
    }

    public function test_administering_medication_dose_on_reproductive_visit_deducts_inventory_and_keeps_clinical_emar_working(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $product = InventoryProduct::query()->create([
            'name' => 'hCG 1500 IU',
            'sku' => 'HCG-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '10.0000',
        ]);
        $batch = InventoryBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'HCG-LOT-1',
            'expiration_date' => '2028-12-31',
            'cost_per_base_unit' => '5.0000',
            'initial_base_quantity' => '10.0000',
            'current_base_balance' => '10.0000',
        ]);

        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        $reproVisit = ReproductiveVisit::factory()->create(['reproductive_case_id' => $reproCase->id]);

        $clinicalCase = ClinicalCase::factory()->create([
            'patient_id' => $this->equineMare->id,
            'primary_veterinarian_id' => $this->veterinarian->id,
        ]);
        $clinicalVisit = Visit::query()->create([
            'case_id' => $clinicalCase->id,
            'title' => 'Clinical Check',
            'visit_type' => 'outpatient',
            'status' => 'open',
            'visit_date' => now(),
        ]);
        $tenantManager->reset();

        // Administer 3.0 mL on ReproductiveVisit
        $doseResp = $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-visits/{$reproVisit->id}/doses", [
                'product_id' => $product->id,
                'dose_amount_base_units' => '3.0',
                'route_administered' => 'IV',
                'clinical_notes' => 'Ovulation induction',
            ]);

        $doseResp->assertStatus(201)
            ->assertJsonPath('data.reproductive_case_id', $reproCase->id)
            ->assertJsonPath('data.reproductive_visit_id', $reproVisit->id)
            ->assertJsonPath('data.case_id', null)
            ->assertJsonPath('inventory.remaining_stock', '7.0000');

        // Insufficient stock returns 422 with zero partial deduction
        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-visits/{$reproVisit->id}/doses", [
                'product_id' => $product->id,
                'dose_amount_base_units' => '50.0',
                'route_administered' => 'IV',
            ])
            ->assertStatus(422);

        // Regression check: Clinical Case eMAR still works
        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/cases/{$clinicalCase->id}/dose-administrations", [
                'visit_id' => $clinicalVisit->id,
                'product_id' => $product->id,
                'dose_amount_base_units' => '2.0',
                'route_administered' => 'IM',
            ])
            ->assertStatus(201)
            ->assertJsonPath('inventory.remaining_stock', '5.0000');

        $tenantManager->switch($this->tenant);
        $batch->refresh();
        $this->assertEquals('5.0000', $batch->current_base_balance);
        $this->assertEquals(2, InventoryMovementLedger::query()->where('product_id', $product->id)->count());
        $tenantManager->reset();
    }

    public function test_can_upload_unlimited_ultrasound_images_and_delete_only_when_unsigned(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        $visit = ReproductiveVisit::factory()->create(['reproductive_case_id' => $reproCase->id]);
        $tenantManager->reset();

        $uploadedIds = [];
        for ($i = 1; $i <= 4; $i++) {
            $resp = $this->withHeaders($this->apiHeaders())
                ->post("/api/v1/reproductive-visits/{$visit->id}/images", [
                    'file' => UploadedFile::fake()->image("scan_{$i}.png"),
                    'title' => "Ultrasound Scan {$i}",
                ]);
            $resp->assertStatus(201)
                ->assertJsonPath('data.category', 'ultrasound');
            $uploadedIds[] = $resp->json('data.id');
        }

        // Non-image rejected
        $this->withHeaders($this->apiHeaders())
            ->post("/api/v1/reproductive-visits/{$visit->id}/images", [
                'file' => UploadedFile::fake()->create('malware.exe', 50, 'application/octet-stream'),
            ])
            ->assertStatus(422);

        // Delete works before signing
        $this->withHeaders($this->apiHeaders())
            ->deleteJson("/api/v1/reproductive-visits/{$visit->id}/images/{$uploadedIds[0]}")
            ->assertStatus(200);

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/reproductive-visits/{$visit->id}/images")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');

        // Regression: show endpoints on both ReproductiveCase and ReproductiveVisit must return attached images
        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/reproductive-cases/{$reproCase->id}")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data.visits.0.images');

        $this->withHeaders($this->apiHeaders())
            ->getJson("/api/v1/reproductive-visits/{$visit->id}")
            ->assertStatus(200)
            ->assertJsonCount(3, 'data.images');
    }

    public function test_case_number_generation_ignores_hex_sync_case_numbers(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        ReproductiveCase::factory()->create([
            'patient_id' => $this->equineMare->id,
            'case_number' => 'REP-'.now()->year.'-ABCDEF',
        ]);
        $tenantManager->reset();

        $resp1 = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/reproductive-cases', [
                'patient_id' => $this->equineMare->id,
                'cycle_type' => 'breeding_tracking',
            ])
            ->assertStatus(201);

        $resp2 = $this->withHeaders($this->apiHeaders())
            ->postJson('/api/v1/reproductive-cases', [
                'patient_id' => $this->equineMare->id,
                'cycle_type' => 'breeding_tracking',
            ])
            ->assertStatus(201);

        $this->assertEquals('REP-'.now()->year.'-0001', $resp1->json('data.case_number'));
        $this->assertEquals('REP-'.now()->year.'-0002', $resp2->json('data.case_number'));
    }

    public function test_can_filter_reproductive_cases_by_due_today_overdue_status_pregnancy_and_search(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $dueToday = ReproductiveCase::factory()->dueToday()->create([
            'patient_id' => $this->equineMare->id,
            'title' => 'Today Follicle Check',
        ]);
        $overdue = ReproductiveCase::factory()->overdue()->create([
            'patient_id' => $this->equineMare->id,
            'title' => 'Overdue Mare Check',
        ]);
        $closedPast = ReproductiveCase::factory()->create([
            'patient_id' => $this->equineMare->id,
            'status' => 'closed',
            'next_visit_date' => now()->subDays(5)->toDateString(),
        ]);
        $pregnant = ReproductiveCase::factory()->pregnant()->create([
            'patient_id' => $this->equineMare->id,
            'title' => 'Confirmed Pregnancy',
        ]);
        $tenantManager->reset();

        $this->withHeaders($this->apiHeaders())
            ->getJson('/api/v1/reproductive-cases?due=today')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $dueToday->id);

        $this->withHeaders($this->apiHeaders())
            ->getJson('/api/v1/reproductive-cases?due=overdue')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $overdue->id);

        $this->withHeaders($this->apiHeaders())
            ->getJson('/api/v1/reproductive-cases?pregnancy_status=pregnant')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pregnant->id);

        $this->withHeaders($this->apiHeaders())
            ->getJson('/api/v1/reproductive-cases?search=Sahara')
            ->assertStatus(200)
            ->assertJsonCount(4, 'data');

        // Portal index + Create + Show + Edit Inertia pages
        $this->actingAsPortalDoctor();
        $this->get('/portal/reproductive?due=today')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reproductive/Index')
                ->has('reproductiveCases', 1)
                ->where('kpis.due_today', 1)
                ->where('kpis.overdue', 1)
                ->where('kpis.confirmed_pregnant', 1)
            );

        $this->get('/portal/reproductive/create')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reproductive/Create')
                ->has('patients')
                ->has('vets')
            );

        $this->get("/portal/reproductive/{$dueToday->id}")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reproductive/Show')
                ->where('reproductiveCase.id', $dueToday->id)
                ->has('products')
                ->has('vets')
            );

        $this->get("/portal/reproductive/{$dueToday->id}/edit")
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Reproductive/Edit')
                ->where('reproductiveCase.id', $dueToday->id)
            );
    }

    public function test_enforces_authentication_and_strict_multi_tenant_isolation(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $alphaCase = ReproductiveCase::factory()->create(['patient_id' => $this->equineMare->id]);
        $tenantManager->reset();

        // Unauthenticated API -> 401
        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->getJson('/api/v1/reproductive-cases')
            ->assertStatus(401);

        // Guest Portal -> redirect to portal.login
        $this->get('/portal/reproductive')
            ->assertRedirect('/portal/login');

        // Different tenant login -> cannot access alphaCase
        $otherLogin = $this->withHeader('X-Tenant-ID', 'equinecare')
            ->postJson('/api/v1/auth/login', [
                'email' => 'sarah.connor@equinecare.com',
                'password' => 'password123',
            ]);
        $otherToken = (string) $otherLogin->json('token');

        $this->withHeader('X-Tenant-ID', 'equinecare')
            ->withHeader('Authorization', "Bearer {$otherToken}")
            ->getJson("/api/v1/reproductive-cases/{$alphaCase->id}")
            ->assertStatus(404);

        $this->withHeader('X-Tenant-ID', 'equinecare')
            ->withHeader('Authorization', "Bearer {$otherToken}")
            ->get("/api/v1/reproductive-cases/{$alphaCase->id}/pdf")
            ->assertStatus(404);
    }

    public function test_can_generate_official_reproductive_case_pdf_via_api_and_portal(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);
        $reproCase = ReproductiveCase::factory()->pregnant()->create([
            'patient_id' => $this->equineMare->id,
            'attending_vet_id' => $this->veterinarian->id,
            'sire_name' => 'Royal Arabian',
        ]);
        $visit = ReproductiveVisit::factory()->create([
            'reproductive_case_id' => $reproCase->id,
            'vet_id' => $this->veterinarian->id,
            'pregnancy_check' => 'pregnant',
        ]);
        $tenantManager->reset();

        $this->withHeaders($this->apiHeaders())
            ->post("/api/v1/reproductive-visits/{$visit->id}/images", [
                'file' => UploadedFile::fake()->image('vesicle.jpg'),
                'title' => 'Day 16 Vesicle',
            ])
            ->assertStatus(201);

        $this->withHeaders($this->apiHeaders())
            ->postJson("/api/v1/reproductive-visits/{$visit->id}/sign")
            ->assertStatus(200);

        $apiPdf = $this->withHeaders($this->apiHeaders())
            ->get("/api/v1/reproductive-cases/{$reproCase->id}/pdf");

        $apiPdf->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertNotEmpty($apiPdf->getContent());

        $this->actingAsPortalDoctor();
        $portalPdf = $this->get("/portal/reproductive/{$reproCase->id}/pdf");
        $portalPdf->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
    }
}
