<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\StaffRole;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\DoseAdministration;
use App\Models\InventoryBatch;
use App\Models\InventoryMovementLedger;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\ScheduledDose;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Visit;
use App\Services\Tenancy\TenantManager;
use Carbon\Carbon;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MedicationScheduleTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private Tenant $equineTenant;

    private User $owner;

    private Client $client;

    private Patient $patient;

    private ClinicalCase $case;

    /** @var list<string> */
    private array $createdUserIds = [];

    /** @var list<string> */
    private array $createdProductIds = [];

    /** @var list<string> */
    private array $createdCaseIds = [];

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
        $this->equineTenant = Tenant::query()->where('slug', 'equinecare')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        RbacSeeder::seedTenant();

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();

        $this->client = Client::factory()->create();
        $this->patient = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Thunderbolt',
        ]);

        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-MED-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Wound infection',
            'admitted_at' => now(),
        ]);
        $this->createdCaseIds[] = (string) $this->case->id;

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if ($this->createdCaseIds !== []) {
            if (class_exists(ScheduledDose::class)) {
                ScheduledDose::query()->whereIn('case_id', $this->createdCaseIds)->delete();
            }
            if (class_exists(MedicationOrder::class)) {
                MedicationOrder::withTrashed()->whereIn('case_id', $this->createdCaseIds)->forceDelete();
            }
            DoseAdministration::query()->whereIn('case_id', $this->createdCaseIds)->delete();
            Visit::withTrashed()->whereIn('case_id', $this->createdCaseIds)->forceDelete();
            ClinicalCase::withTrashed()->whereIn('id', $this->createdCaseIds)->forceDelete();
        }

        if ($this->createdProductIds !== []) {
            InventoryBatch::query()->whereIn('product_id', $this->createdProductIds)->update(['current_base_balance' => '0.0000']);
        }

        $this->patient->forceDelete();
        $this->client->forceDelete();

        if ($this->createdUserIds !== []) {
            User::query()->whereIn('id', $this->createdUserIds)->update(['is_active' => false]);
        }

        $tenantManager->reset();

        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function headers(?string $token = null, string $tenant = 'alphavet'): array
    {
        return [
            'X-Tenant-ID' => $tenant,
            'Authorization' => 'Bearer '.($token ?? $this->token),
        ];
    }

    private function createProductWithStock(string $name, string $stock = '100.0000'): string
    {
        $productResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/inventory/products', [
                'name' => $name,
                'sku' => 'MED-'.uniqid(),
                'base_unit' => MeasurementBaseUnit::Ml->value,
                'packaging_factor' => '100.0000',
            ]);

        $productResp->assertStatus(201);
        $productId = (string) $productResp->json('data.id');
        $this->createdProductIds[] = $productId;

        if (bccomp($stock, '0.0000', 4) > 0) {
            $this->withHeaders($this->headers())
                ->postJson('/api/v1/inventory/receive', [
                    'product_id' => $productId,
                    'batch_number' => 'LOT-'.uniqid(),
                    'expiration_date' => '2028-12-31',
                    'containers_count' => 1,
                    'base_quantity_per_container' => $stock,
                ])->assertStatus(201);
        }

        return $productId;
    }

    public function test_creating_medication_course_administers_first_dose_immediately_and_schedules_remaining_pending_doses(): void
    {
        $frozenNow = Carbon::parse('2026-12-23 14:30:00', 'UTC');
        $this->travelTo($frozenNow);

        $productId = $this->createProductWithStock('Penicillin G', '100.0000');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $visit = Visit::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'title' => 'Initial Exam',
            'visit_type' => 'consultation',
            'status' => 'open',
            'is_signed' => false,
            'visit_date' => $frozenNow,
        ]);
        $tenantManager->reset();

        $resp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 5,
                'visit_id' => $visit->id,
                'instructions' => 'Shake well before injection',
            ]);

        $resp->assertStatus(201)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.total_doses', 5)
            ->assertJsonPath('data.interval_hours', 24)
            ->assertJsonPath('data.duration_days', 5)
            ->assertJsonPath('data.instructions', 'Shake well before injection')
            ->assertJsonPath('inventory.total_deducted', '10.0000')
            ->assertJsonPath('inventory.remaining_stock', '90.0000');

        $doses = $resp->json('data.scheduled_doses');
        $this->assertCount(5, $doses);

        $this->assertSame(1, $doses[0]['sequence_number']);
        $this->assertSame('administered', $doses[0]['status']);
        $this->assertNotNull($doses[0]['dose_administration_id']);
        $this->assertSame($frozenNow->toIso8601String(), Carbon::parse($doses[0]['scheduled_at'])->toIso8601String());

        for ($i = 1; $i < 5; $i++) {
            $this->assertSame($i + 1, $doses[$i]['sequence_number']);
            $this->assertSame('pending', $doses[$i]['status']);
            $this->assertNull($doses[$i]['dose_administration_id']);
            $expectedTime = $frozenNow->copy()->addHours($i * 24)->toIso8601String();
            $this->assertSame($expectedTime, Carbon::parse($doses[$i]['scheduled_at'])->toIso8601String());
        }

        $tenantManager->switch($this->alphaTenant);
        $batch = InventoryBatch::query()->where('product_id', $productId)->firstOrFail();
        $this->assertSame('90.0000', $batch->current_base_balance);
        $this->assertSame(1, DoseAdministration::query()->where('case_id', $this->case->id)->where('visit_id', $visit->id)->count());
        $this->assertSame(1, InventoryMovementLedger::query()->where('product_id', $productId)->where('movement_type', 'dose_administration')->count());
        $tenantManager->reset();
    }

    public function test_creating_q12h_once_and_q48h_courses_calculates_exact_dose_counts_and_statuses(): void
    {
        $productId = $this->createProductWithStock('Flunixin', '200.0000');

        $q12Resp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'IV',
                'frequency' => 'q12h',
                'duration_days' => 3,
            ]);
        $q12Resp->assertStatus(201)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.total_doses', 6)
            ->assertJsonPath('data.interval_hours', 12);
        $this->assertCount(6, $q12Resp->json('data.scheduled_doses'));

        $onceResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'IM',
                'frequency' => 'once',
                'duration_days' => 1,
            ]);
        $onceResp->assertStatus(201)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.total_doses', 1);
        $this->assertSame('administered', $onceResp->json('data.scheduled_doses.0.status'));

        $q48Resp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'SC',
                'frequency' => 'q48h',
                'duration_days' => 5,
            ]);
        $q48Resp->assertStatus(201)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.total_doses', 3)
            ->assertJsonPath('data.interval_hours', 48);
    }

    public function test_creating_course_fails_atomically_on_insufficient_stock_or_signed_visit(): void
    {
        $productId = $this->createProductWithStock('Ceftiofur', '2.0000');

        $resp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 5,
            ]);
        $resp->assertStatus(422);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(0, MedicationOrder::query()->where('case_id', $this->case->id)->count());
        $this->assertSame(0, ScheduledDose::query()->where('case_id', $this->case->id)->count());
        $this->assertSame(0, DoseAdministration::query()->where('case_id', $this->case->id)->count());
        $this->assertSame('2.0000', InventoryBatch::query()->where('product_id', $productId)->firstOrFail()->current_base_balance);

        $signedVisit = Visit::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'title' => 'Signed Visit',
            'visit_type' => 'consultation',
            'status' => 'completed',
            'is_signed' => true,
            'signed_at' => now(),
            'signed_by' => $this->owner->id,
            'visit_date' => now(),
        ]);
        $tenantManager->reset();

        $signedResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '1.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 3,
                'visit_id' => $signedVisit->id,
            ]);
        $signedResp->assertStatus(422);

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(0, MedicationOrder::query()->where('case_id', $this->case->id)->count());
        $tenantManager->reset();
    }

    public function test_multiple_concurrent_courses_on_same_case_and_active_medications_alert_across_cases(): void
    {
        $abxId = $this->createProductWithStock('Amoxicillin', '100.0000');
        $nsaidId = $this->createProductWithStock('Meloxicam', '100.0000');

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $abxId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 5,
            ])->assertStatus(201);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $nsaidId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'SC',
                'frequency' => 'q24h',
                'duration_days' => 3,
            ])->assertStatus(201);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $caseB = ClinicalCase::query()->create([
            'case_number' => 'CAS-EYE-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'outpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Conjunctivitis',
            'admitted_at' => now(),
        ]);
        $this->createdCaseIds[] = (string) $caseB->id;
        $tenantManager->reset();

        $indexResp = $this->withHeaders($this->headers())
            ->getJson("/api/v1/cases/{$caseB->id}/medication-orders");

        $indexResp->assertStatus(200)
            ->assertJsonCount(0, 'data')
            ->assertJsonCount(2, 'active_patient_medications');

        $patientResp = $this->withHeaders($this->headers())
            ->getJson("/api/v1/patients/{$this->patient->id}/active-medications");

        $patientResp->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    public function test_administering_pending_scheduled_dose_deducts_stock_and_auto_completes_order_on_last_dose(): void
    {
        $productId = $this->createProductWithStock('Gentamicin', '100.0000');

        $createResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IV',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ])->assertStatus(201);

        $dose2Id = $createResp->json('data.scheduled_doses.1.id');

        $adminResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/administer", [
                'clinical_notes' => 'Given smoothly',
            ]);

        $adminResp->assertStatus(200)
            ->assertJsonPath('data.status', 'administered')
            ->assertJsonPath('medication_order.status', 'completed')
            ->assertJsonPath('inventory.total_deducted', '10.0000')
            ->assertJsonPath('inventory.remaining_stock', '80.0000');

        $this->assertNotNull($adminResp->json('data.dose_administration_id'));

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/administer", [])
            ->assertStatus(422);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('80.0000', InventoryBatch::query()->where('product_id', $productId)->firstOrFail()->current_base_balance);
        $tenantManager->reset();
    }

    public function test_skipping_pending_scheduled_dose_deducts_zero_stock_and_completes_order_when_last(): void
    {
        $productId = $this->createProductWithStock('Enrofloxacin', '100.0000');

        $createResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ])->assertStatus(201);

        $dose2Id = $createResp->json('data.scheduled_doses.1.id');

        $skipResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/skip", [
                'reason' => 'Patient vomited',
            ]);

        $skipResp->assertStatus(200)
            ->assertJsonPath('data.status', 'skipped')
            ->assertJsonPath('data.skip_reason', 'Patient vomited')
            ->assertJsonPath('medication_order.status', 'completed');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('90.0000', InventoryBatch::query()->where('product_id', $productId)->firstOrFail()->current_base_balance);
        $tenantManager->reset();

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/skip", ['reason' => 'Retry'])
            ->assertStatus(422);
    }

    public function test_discontinuing_active_course_cancels_only_remaining_pending_doses_and_preserves_history(): void
    {
        $productId = $this->createProductWithStock('Oxytetracycline', '100.0000');

        $createResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 5,
            ])->assertStatus(201);

        $orderId = $createResp->json('data.id');
        $dose2Id = $createResp->json('data.scheduled_doses.1.id');
        $dose3Id = $createResp->json('data.scheduled_doses.2.id');

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/skip", [
                'reason' => 'Temporarily held',
            ])->assertStatus(200);

        $discResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/medication-orders/{$orderId}/discontinue", [
                'reason' => 'Patient recovered early',
            ]);

        $discResp->assertStatus(200)
            ->assertJsonPath('data.status', 'discontinued')
            ->assertJsonPath('data.discontinuation_reason', 'Patient recovered early');

        $doses = $discResp->json('data.scheduled_doses');
        $this->assertSame('administered', $doses[0]['status']);
        $this->assertSame('skipped', $doses[1]['status']);
        $this->assertSame('cancelled', $doses[2]['status']);
        $this->assertSame('cancelled', $doses[3]['status']);
        $this->assertSame('cancelled', $doses[4]['status']);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose3Id}/administer", [])
            ->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/medication-orders/{$orderId}/discontinue", ['reason' => 'Again'])
            ->assertStatus(422);
    }

    public function test_authorization_and_cross_tenant_isolation(): void
    {
        $productId = $this->createProductWithStock('Ketoprofen', '100.0000');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $otherDoctor = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Unassigned',
            'email' => 'unassigned-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::FieldDoctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $otherDoctor->id;

        $receptionist = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Front Desk',
            'email' => 'recep-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Receptionist,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $receptionist->id;

        $collaborator = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Collaborator',
            'email' => 'collab-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::FieldDoctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $collaborator->id;
        $this->case->assignedVeterinarians()->attach($collaborator->id);

        $tenantManager->reset();

        $otherToken = (string) $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', ['email' => $otherDoctor->email, 'password' => 'password123'])
            ->json('token');

        $recepToken = (string) $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', ['email' => $receptionist->email, 'password' => 'password123'])
            ->json('token');

        $collabToken = (string) $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', ['email' => $collaborator->email, 'password' => 'password123'])
            ->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($otherToken))
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ])->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($recepToken))
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ])->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $collabCreate = $this->withHeaders($this->headers($collabToken))
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ]);
        $collabCreate->assertStatus(201);

        $orderId = $collabCreate->json('data.id');
        $dose2Id = $collabCreate->json('data.scheduled_doses.1.id');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($otherToken))
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/administer", [])
            ->assertStatus(403);

        $this->withHeaders($this->headers($otherToken))
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/skip", ['reason' => 'No'])
            ->assertStatus(403);

        $this->withHeaders($this->headers($otherToken))
            ->postJson("/api/v1/medication-orders/{$orderId}/discontinue", ['reason' => 'No'])
            ->assertStatus(403);

        $equineToken = (string) $this->withHeader('X-Tenant-ID', 'equinecare')
            ->postJson('/api/v1/auth/login', ['email' => 'sarah.jenkins@equinecare.com', 'password' => 'password123'])
            ->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($equineToken, 'equinecare'))
            ->getJson("/api/v1/cases/{$this->case->id}/medication-orders")
            ->assertStatus(404);
    }

    public function test_fefo_multi_batch_spillover_and_insufficient_stock_on_subsequent_scheduled_dose(): void
    {
        $productResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/inventory/products', [
                'name' => 'FEFO MultiBatch Med',
                'sku' => 'FEFO-'.uniqid(),
                'base_unit' => MeasurementBaseUnit::Ml->value,
                'packaging_factor' => '100.0000',
            ]);
        $productResp->assertStatus(201);
        $productId = (string) $productResp->json('data.id');
        $this->createdProductIds[] = $productId;

        // Batch A expires sooner (6 ml), Batch B expires later (20 ml) -> Total = 26 ml
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/inventory/receive', [
                'product_id' => $productId,
                'batch_number' => 'LOT-SOON',
                'expiration_date' => now()->addMonths(6)->toDateString(),
                'containers_count' => 1,
                'base_quantity_per_container' => '6.0000',
            ])->assertStatus(201);

        $this->withHeaders($this->headers())
            ->postJson('/api/v1/inventory/receive', [
                'product_id' => $productId,
                'batch_number' => 'LOT-LATER',
                'expiration_date' => now()->addYears(2)->toDateString(),
                'containers_count' => 1,
                'base_quantity_per_container' => '20.0000',
            ])->assertStatus(201);

        // Course of 3 doses x 10 ml = 30 ml needed; Dose #1 takes 6 from A + 4 from B (16 left)
        $createResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 3,
            ]);
        $createResp->assertStatus(201)
            ->assertJsonPath('inventory.total_deducted', '10.0000')
            ->assertJsonPath('inventory.remaining_stock', '16.0000');

        $dose2Id = $createResp->json('data.scheduled_doses.1.id');
        $dose3Id = $createResp->json('data.scheduled_doses.2.id');

        // Dose #2 takes 10 ml from B (6 left)
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/administer", [])
            ->assertStatus(200)
            ->assertJsonPath('inventory.remaining_stock', '6.0000');

        // Dose #3 needs 10 ml but only 6 ml left -> 422, Dose #3 remains pending, Batch B stays at 6.0000
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose3Id}/administer", [])
            ->assertStatus(422);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('pending', ScheduledDose::query()->findOrFail($dose3Id)->status->value);
        $this->assertSame('6.0000', InventoryBatch::query()->where('batch_number', 'LOT-LATER')->where('product_id', $productId)->firstOrFail()->current_base_balance);
        $tenantManager->reset();
    }

    public function test_custom_dose_override_cross_case_visit_rejection_and_signed_visit_rejection_on_administer(): void
    {
        $productId = $this->createProductWithStock('Override Med', '100.0000');

        $createResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ])->assertStatus(201);

        $dose2Id = $createResp->json('data.scheduled_doses.1.id');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $otherCase = ClinicalCase::query()->create([
            'case_number' => 'CAS-OTHER-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'outpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Other issue',
            'admitted_at' => now(),
        ]);
        $this->createdCaseIds[] = (string) $otherCase->id;

        $otherCaseVisit = Visit::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $otherCase->id,
            'title' => 'Wrong Case Visit',
            'visit_type' => 'consultation',
            'status' => 'open',
            'is_signed' => false,
            'visit_date' => now(),
        ]);

        $signedVisit = Visit::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'title' => 'Locked Visit',
            'visit_type' => 'consultation',
            'status' => 'completed',
            'is_signed' => true,
            'signed_at' => now(),
            'signed_by' => $this->owner->id,
            'visit_date' => now(),
        ]);
        $tenantManager->reset();

        // Cross-case visit must be rejected
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/administer", [
                'visit_id' => $otherCaseVisit->id,
            ])->assertStatus(422);

        // Signed visit must be rejected
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/administer", [
                'visit_id' => $signedVisit->id,
            ])->assertStatus(422);

        // Custom dose override (12.5000 instead of 10.0000) succeeds and deducts 12.5000
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/administer", [
                'dose_amount_base_units' => '12.5000',
            ])
            ->assertStatus(200)
            ->assertJsonPath('dose_administration.dose_amount_base_units', '12.5000')
            ->assertJsonPath('inventory.total_deducted', '12.5000')
            ->assertJsonPath('inventory.remaining_stock', '77.5000');
    }

    public function test_validation_boundaries_and_overdue_flag_accuracy(): void
    {
        $productId = $this->createProductWithStock('Boundary Med', '100.0000');

        // Invalid duration_days = 0, duration_days = 91, dose = 0, invalid frequency
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'frequency' => 'q24h',
                'duration_days' => 0,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'frequency' => 'q24h',
                'duration_days' => 91,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '0',
                'frequency' => 'q24h',
                'duration_days' => 3,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'frequency' => 'q99h',
                'duration_days' => 3,
            ])->assertStatus(422);

        // Start course 2 days ago so Dose #2 (yesterday) is overdue, Dose #3 (today+future) is not
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'UTC'));
        $createResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'frequency' => 'q24h',
                'duration_days' => 3,
            ])->assertStatus(201);

        $this->travelTo(Carbon::parse('2026-12-21 15:00:00', 'UTC'));
        $indexResp = $this->withHeaders($this->headers())
            ->getJson("/api/v1/cases/{$this->case->id}/medication-orders")
            ->assertStatus(200)
            ->assertJsonPath('data.0.overdue_count', 1)
            ->assertJsonPath('data.0.scheduled_doses.1.is_overdue', true)
            ->assertJsonPath('data.0.scheduled_doses.2.is_overdue', false);

        $dose2Id = $createResp->json('data.scheduled_doses.1.id');
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/scheduled-doses/{$dose2Id}/skip", ['reason' => 'Missed yesterday'])
            ->assertStatus(200);

        $this->withHeaders($this->headers())
            ->getJson("/api/v1/cases/{$this->case->id}/medication-orders")
            ->assertStatus(200)
            ->assertJsonPath('data.0.overdue_count', 0)
            ->assertJsonPath('data.0.scheduled_doses.1.is_overdue', false);
    }

    public function test_soft_deleted_case_excluded_from_active_patient_medications_and_idempotency_key_blocks_duplicate_course(): void
    {
        $productId = $this->createProductWithStock('Idempotent & SoftDelete Med', '200.0000');

        // 1. Idempotency-Key replay must not create duplicate courses
        $idempotencyKey = (string) Str::uuid();
        $firstCreate = $this->withHeaders(array_merge($this->headers(), ['Idempotency-Key' => $idempotencyKey]))
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 3,
            ]);
        $firstCreate->assertStatus(201);

        $duplicateCreate = $this->withHeaders(array_merge($this->headers(), ['Idempotency-Key' => $idempotencyKey]))
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 3,
            ]);
        $duplicateCreate->assertStatus(422)
            ->assertJsonValidationErrors(['idempotency_key']);

        // 2. Soft-deleted case's active medication order must not leak into patient's active medications
        /** @var TenantManager $tenantManager */
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $caseToDelete = ClinicalCase::query()->create([
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_number' => 'C-DEL-'.uniqid(),
            'chief_complaint' => 'Temporary deleted case',
            'case_type' => 'outpatient',
            'priority' => 'routine',
            'status' => 'open',
            'admitted_at' => now(),
        ]);
        $this->createdCaseIds[] = (string) $caseToDelete->id;
        $tenantManager->reset();

        $this->withHeaders(array_merge($this->headers(), ['Idempotency-Key' => (string) Str::uuid()]))
            ->postJson("/api/v1/cases/{$caseToDelete->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ])->assertStatus(201);

        $tenantManager->switch($this->alphaTenant);
        $caseToDelete->delete();
        $tenantManager->reset();

        $activeResp = $this->withHeaders($this->headers())
            ->getJson("/api/v1/patients/{$this->patient->id}/active-medications")
            ->assertStatus(200);

        $activeCaseIds = collect($activeResp->json('data'))->pluck('case_id')->all();
        $this->assertContains((string) $this->case->id, $activeCaseIds);
        $this->assertNotContains((string) $caseToDelete->id, $activeCaseIds);
    }

    public function test_medication_validation_exceptions_are_localized_in_arabic(): void
    {
        $productId = $this->createProductWithStock('Arabic Exception Med', '10.0000');
        $arHeaders = array_merge($this->headers(), ['Accept-Language' => 'ar']);

        // 1. Insufficient stock exception translated to Arabic
        $insufficientResp = $this->withHeaders($arHeaders)
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '50.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ]);
        $insufficientResp->assertStatus(422);
        $stockMsg = (string) ($insufficientResp->json('errors.dose_amount_base_units.0') ?? '');
        $this->assertStringContainsString('الرصيد غير كافٍ', $stockMsg);

        // 2. Discontinuing an already-discontinued order translated to Arabic
        $createResp = $this->withHeaders($arHeaders)
            ->postJson("/api/v1/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '5.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 2,
            ])->assertStatus(201);

        $orderId = (string) $createResp->json('data.id');
        $this->withHeaders($arHeaders)
            ->postJson("/api/v1/medication-orders/{$orderId}/discontinue", ['reason' => 'تم التوقف'])
            ->assertStatus(200);

        $secondStop = $this->withHeaders($arHeaders)
            ->postJson("/api/v1/medication-orders/{$orderId}/discontinue", ['reason' => 'مكرر'])
            ->assertStatus(422);

        $stopMsg = (string) ($secondStop->json('errors.medication_order.0') ?? '');
        $this->assertStringContainsString('لا يمكن إيقاف الكورس العلاجي', $stopMsg);
        $this->assertStringContainsString('متوقف', $stopMsg);
    }
}
