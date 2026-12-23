<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CareTaskRecurrence;
use App\Enums\CareTaskStatus;
use App\Enums\CaseStatus;
use App\Enums\ClinicServiceCategory;
use App\Enums\MeasurementBaseUnit;
use App\Enums\MedicationFrequency;
use App\Enums\MedicationOrderStatus;
use App\Enums\ReproductiveCaseStatus;
use App\Enums\ReproductiveCycleType;
use App\Enums\ScheduledDoseStatus;
use App\Enums\StaffRole;
use App\Models\Client;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\InventoryBatch;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\ReproductiveCase;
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

class ClinicServicesAndCareTasksTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private Tenant $equineTenant;

    private User $owner;

    private Client $client;

    private Patient $patient;

    private ClinicalCase $case;

    /** @var list<string> */
    private array $createdServiceIds = [];

    /** @var list<string> */
    private array $createdCaseIds = [];

    /** @var list<string> */
    private array $createdReproCaseIds = [];

    /** @var list<string> */
    private array $createdUserIds = [];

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
        $this->equineTenant = Tenant::query()->where('slug', 'equinecare')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        RbacSeeder::seedTenant();

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->client = Client::factory()->create();
        $this->patient = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'CarePlan Horse',
        ]);
        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-CP-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'urgent',
            'chief_complaint' => 'Post-surgical wound care',
            'admitted_at' => now(),
        ]);
        $this->createdCaseIds[] = (string) $this->case->id;

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if (class_exists(ClinicalCareTask::class)) {
            ClinicalCareTask::withTrashed()->whereIn('case_id', $this->createdCaseIds)->forceDelete();
        }
        if (class_exists(ClinicService::class) && $this->createdServiceIds !== []) {
            ClinicService::withTrashed()->whereIn('id', $this->createdServiceIds)->forceDelete();
        }
        if (class_exists(ScheduledDose::class)) {
            ScheduledDose::query()->whereIn('case_id', $this->createdCaseIds)->delete();
        }
        if (class_exists(MedicationOrder::class)) {
            MedicationOrder::withTrashed()->whereIn('case_id', $this->createdCaseIds)->forceDelete();
        }
        Visit::withTrashed()->whereIn('case_id', $this->createdCaseIds)->forceDelete();
        if ($this->createdReproCaseIds !== []) {
            ReproductiveCase::withTrashed()->whereIn('id', $this->createdReproCaseIds)->forceDelete();
        }
        ClinicalCase::withTrashed()->whereIn('id', $this->createdCaseIds)->forceDelete();

        if ($this->createdProductIds !== []) {
            InventoryBatch::query()->whereIn('product_id', $this->createdProductIds)->update(['current_base_balance' => '0.0000']);
        }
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
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'X-Tenant-ID' => $tenant,
            'Accept' => 'application/json',
        ];
    }

    public function test_clinic_service_crud_and_task_price_snapshot_immutability(): void
    {
        // 1. Create priced service & free (0.00) service
        $pricedResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/clinic-services', [
                'name' => 'Wound Dressing Change',
                'code' => 'SRV-WND-TEST',
                'category' => ClinicServiceCategory::WoundCare->value,
                'default_price' => '150.00',
                'is_active' => true,
            ]);
        $pricedResp->assertStatus(201)
            ->assertJsonPath('data.name', 'Wound Dressing Change')
            ->assertJsonPath('data.default_price', '150.00');
        $serviceId = (string) $pricedResp->json('data.id');
        $this->createdServiceIds[] = $serviceId;

        $freeResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/clinic-services', [
                'name' => 'Suture Removal (Included)',
                'code' => 'SRV-SRM-FREE',
                'category' => ClinicServiceCategory::SutureRemoval->value,
                'default_price' => '0.00',
                'is_active' => true,
            ]);
        $freeResp->assertStatus(201)
            ->assertJsonPath('data.default_price', '0.00');
        $this->createdServiceIds[] = (string) $freeResp->json('data.id');

        // 2. Create care task from priced service -> snapshots 150.00
        $taskResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'clinic_service_id' => $serviceId,
                'due_date' => '2026-12-24',
                'due_time' => '10:30',
                'recurrence' => CareTaskRecurrence::Once->value,
            ]);
        $taskResp->assertStatus(201)
            ->assertJsonPath('data.0.title', 'Wound Dressing Change')
            ->assertJsonPath('data.0.category', ClinicServiceCategory::WoundCare->value)
            ->assertJsonPath('data.0.unit_price', '150.00');
        $taskId = (string) $taskResp->json('data.0.id');

        // 3. Update service catalog price to 250.00 -> existing task MUST keep 150.00
        $this->withHeaders($this->headers())
            ->putJson("/api/v1/clinic-services/{$serviceId}", [
                'name' => 'Wound Dressing Change',
                'category' => ClinicServiceCategory::WoundCare->value,
                'default_price' => '250.00',
                'is_active' => true,
            ])->assertStatus(200)
            ->assertJsonPath('data.default_price', '250.00');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('150.00', (string) ClinicalCareTask::query()->findOrFail($taskId)->unit_price);
        $tenantManager->reset();

        // 4. Create custom ad-hoc task without service -> defaults unit_price to 0.00
        $customResp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Check bandage moisture',
                'category' => ClinicServiceCategory::ClinicalCheck->value,
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Once->value,
            ]);
        $customResp->assertStatus(201)
            ->assertJsonPath('data.0.title', 'Check bandage moisture')
            ->assertJsonPath('data.0.unit_price', '0.00');

        // 5. Deactivate/delete service
        $this->withHeaders($this->headers())
            ->deleteJson("/api/v1/clinic-services/{$serviceId}")
            ->assertStatus(200);
    }

    public function test_recurring_care_tasks_math_and_validation_edge_cases(): void
    {
        // Every 2 days for 3 occurrences starting 2026-12-24 => Dec 24, Dec 26, Dec 28
        $resp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Dressing & Antiseptic Flush',
                'category' => ClinicServiceCategory::WoundCare->value,
                'due_date' => '2026-12-24',
                'due_time' => '09:00',
                'recurrence' => CareTaskRecurrence::Every2Days->value,
                'occurrences' => 3,
                'unit_price' => '75.00',
            ]);
        $resp->assertStatus(201);
        $items = $resp->json('data');
        $this->assertCount(3, $items);
        $this->assertSame('2026-12-24', $items[0]['due_date']);
        $this->assertSame('2026-12-26', $items[1]['due_date']);
        $this->assertSame('2026-12-28', $items[2]['due_date']);
        $this->assertSame($items[0]['recurrence_group_id'], $items[1]['recurrence_group_id']);
        $this->assertNotNull($items[0]['recurrence_group_id']);
        $this->assertSame(1, $items[0]['sequence_number']);
        $this->assertSame(3, $items[2]['sequence_number']);

        // Validation edge cases
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Invalid occurrences 0',
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Daily->value,
                'occurrences' => 0,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Invalid occurrences 91',
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Daily->value,
                'occurrences' => 91,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Negative price',
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Once->value,
                'unit_price' => '-10.00',
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Bad user',
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Once->value,
                'assigned_to_user_id' => (string) Str::uuid(),
            ])->assertStatus(422);
    }

    public function test_care_task_lifecycle_actions_complete_start_visit_reschedule_skip_cancel_series(): void
    {
        $resp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Daily Wound Dressing',
                'category' => ClinicServiceCategory::WoundCare->value,
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Daily->value,
                'occurrences' => 4,
                'unit_price' => '100.00',
            ])->assertStatus(201);

        $tasks = $resp->json('data');
        $t1 = $tasks[0]['id'];
        $t2 = $tasks[1]['id'];
        $t3 = $tasks[2]['id'];
        $t4 = $tasks[3]['id'];

        // 1. Complete #1 with zero-dollar discount override (free on invoice)
        $complete1 = $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t1}/complete", [
                'completion_notes' => 'Clean granulation tissue; waived charge.',
                'unit_price' => '0.00',
            ]);
        $complete1->assertStatus(200)
            ->assertJsonPath('data.status', CareTaskStatus::Completed->value)
            ->assertJsonPath('data.unit_price', '0.00');

        // Double-action guard -> 422
        $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t1}/complete", [])
            ->assertStatus(422);

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t1}/skip", ['reason' => 'Already done'])
            ->assertStatus(422);

        // 2. Complete #2 with start_visit=true -> creates Visit & links it
        $complete2 = $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t2}/complete", [
                'start_visit' => true,
                'completion_notes' => 'Opened full visit for suture inspection.',
            ]);
        $complete2->assertStatus(200)
            ->assertJsonPath('data.status', CareTaskStatus::Completed->value);
        $this->assertNotNull($complete2->json('data.linked_visit_id'));
        $this->assertNotNull($complete2->json('visit.id'));

        // 3. Reschedule #3 from Dec 26 to Dec 29
        $reschedule3 = $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t3}/reschedule", [
                'due_date' => '2026-12-29',
                'due_time' => '14:00',
            ]);
        $reschedule3->assertStatus(200)
            ->assertJsonPath('data.due_date', '2026-12-29')
            ->assertJsonPath('data.due_time', '14:00')
            ->assertJsonPath('data.status', CareTaskStatus::Pending->value);

        // 4. Skip #3 with reason
        $skip3 = $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t3}/skip", [
                'reason' => 'Owner traveled with animal.',
            ]);
        $skip3->assertStatus(200)
            ->assertJsonPath('data.status', CareTaskStatus::Skipped->value)
            ->assertJsonPath('data.skip_reason', 'Owner traveled with animal.');

        // 5. Cancel series from #4 -> cancels #4 only; #1, #2, #3 keep their historical statuses
        $cancel = $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t4}/cancel-series");
        $cancel->assertStatus(200)
            ->assertJsonPath('cancelled_count', 1);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(CareTaskStatus::Completed, ClinicalCareTask::query()->findOrFail($t1)->status);
        $this->assertSame(CareTaskStatus::Completed, ClinicalCareTask::query()->findOrFail($t2)->status);
        $this->assertSame(CareTaskStatus::Skipped, ClinicalCareTask::query()->findOrFail($t3)->status);
        $this->assertSame(CareTaskStatus::Cancelled, ClinicalCareTask::query()->findOrFail($t4)->status);
        $tenantManager->reset();
    }

    public function test_auto_cancels_pending_care_tasks_when_case_is_discharged_or_closed(): void
    {
        $resp = $this->withHeaders($this->headers())
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Wound Check',
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Daily->value,
                'occurrences' => 3,
            ])->assertStatus(201);

        $tasks = $resp->json('data');
        $t1 = $tasks[0]['id'];
        $t2 = $tasks[1]['id'];
        $t3 = $tasks[2]['id'];

        $this->withHeaders($this->headers())
            ->postJson("/api/v1/care-tasks/{$t1}/complete", [])
            ->assertStatus(200);

        // Discharge case via API
        $this->withHeaders($this->headers())
            ->putJson("/api/v1/cases/{$this->case->id}", [
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => $this->case->chief_complaint,
                'case_type' => 'inpatient',
                'status' => CaseStatus::Discharged->value,
                'priority' => 'urgent',
            ])->assertStatus(200);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(CareTaskStatus::Completed, ClinicalCareTask::query()->findOrFail($t1)->status);
        $this->assertSame(CareTaskStatus::Cancelled, ClinicalCareTask::query()->findOrFail($t2)->status);
        $this->assertSame(CareTaskStatus::Cancelled, ClinicalCareTask::query()->findOrFail($t3)->status);
        $tenantManager->reset();
    }

    public function test_daily_and_weekly_clinical_plan_aggregation_grouping_and_filters(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 10:00:00', 'UTC'));

        // Seed another vet & another case
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $otherVet = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Plan Other',
            'email' => 'plan-other-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $otherVet->id;

        $otherCase = ClinicalCase::query()->create([
            'case_number' => 'CAS-OTHER-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $otherVet->id,
            'case_type' => 'outpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Hoof abscess',
            'admitted_at' => now(),
        ]);
        $this->createdCaseIds[] = (string) $otherCase->id;

        // 1. Care tasks: 1 overdue (Dec 21), 1 on Tuesday Dec 29 for owner, 1 on Dec 29 for otherVet
        ClinicalCareTask::query()->create([
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'assigned_to_user_id' => $this->owner->id,
            'title' => 'Overdue Wound Flush',
            'category' => ClinicServiceCategory::WoundCare,
            'due_date' => '2026-12-21',
            'status' => CareTaskStatus::Pending,
        ]);
        ClinicalCareTask::query()->create([
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'assigned_to_user_id' => $this->owner->id,
            'title' => 'Tuesday Suture Check',
            'category' => ClinicServiceCategory::SutureRemoval,
            'due_date' => '2026-12-29',
            'due_time' => '11:00',
            'status' => CareTaskStatus::Pending,
        ]);
        ClinicalCareTask::query()->create([
            'case_id' => $otherCase->id,
            'patient_id' => $this->patient->id,
            'assigned_to_user_id' => $otherVet->id,
            'title' => 'Other Vet Hoof Check',
            'category' => ClinicServiceCategory::ClinicalCheck,
            'due_date' => '2026-12-29',
            'status' => CareTaskStatus::Pending,
        ]);

        // 2. Open scheduled Visit on Tuesday Dec 29
        Visit::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'title' => 'Scheduled Follow-up Visit',
            'visit_type' => 'follow_up',
            'status' => 'open',
            'is_signed' => false,
            'visit_date' => Carbon::parse('2026-12-29 13:00:00', 'UTC'),
        ]);

        // 3. Pending scheduled medication dose on Tuesday Dec 29 -> badge count = 1
        $product = InventoryProduct::query()->create([
            'name' => 'Plan Med '.uniqid(),
            'sku' => 'PLN-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
        ]);
        $this->createdProductIds[] = (string) $product->id;
        $order = MedicationOrder::query()->create([
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $product->id,
            'prescribed_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '5.0000',
            'frequency' => MedicationFrequency::OnceDaily,
            'interval_hours' => 24,
            'duration_days' => 2,
            'total_doses' => 2,
            'started_at' => Carbon::parse('2026-12-28 08:00:00', 'UTC'),
            'status' => MedicationOrderStatus::Active,
        ]);
        ScheduledDose::query()->create([
            'medication_order_id' => $order->id,
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $product->id,
            'sequence_number' => 2,
            'scheduled_at' => Carbon::parse('2026-12-29 08:00:00', 'UTC'),
            'status' => ScheduledDoseStatus::Pending,
        ]);

        // 4. Reproductive follow-up on Tuesday Dec 29
        $repro = ReproductiveCase::query()->create([
            'case_number' => 'REP-PLAN-'.uniqid(),
            'patient_id' => $this->patient->id,
            'attending_vet_id' => $this->owner->id,
            'title' => 'Ovulation Ultrasound Check',
            'cycle_type' => ReproductiveCycleType::BreedingTracking,
            'status' => ReproductiveCaseStatus::Monitoring,
            'next_visit_date' => '2026-12-29',
        ]);
        $this->createdReproCaseIds[] = (string) $repro->id;

        $tenantManager->reset();

        // Query Tuesday 2026-12-29 with scope=mine
        $mineResp = $this->withHeaders($this->headers())
            ->getJson('/api/v1/clinical-plan?date=2026-12-29&scope=mine');
        $mineResp->assertStatus(200)
            ->assertJsonCount(7, 'week_days')
            ->assertJsonCount(1, 'grouped_cases')
            ->assertJsonPath('grouped_cases.0.case_id', (string) $this->case->id)
            ->assertJsonPath('grouped_cases.0.pending_medication_doses_count', 1)
            ->assertJsonCount(1, 'grouped_cases.0.care_tasks')
            ->assertJsonCount(1, 'grouped_cases.0.scheduled_visits')
            ->assertJsonCount(1, 'reproductive_followups')
            ->assertJsonCount(1, 'overdue_tasks');

        // Query Tuesday 2026-12-29 with scope=all -> includes both cases
        $allResp = $this->withHeaders($this->headers())
            ->getJson('/api/v1/clinical-plan?date=2026-12-29&scope=all');
        $allResp->assertStatus(200)
            ->assertJsonCount(2, 'grouped_cases');

        // Category filter
        $catResp = $this->withHeaders($this->headers())
            ->getJson('/api/v1/clinical-plan?date=2026-12-29&scope=all&category=suture_removal');
        $catResp->assertStatus(200)
            ->assertJsonCount(1, 'grouped_cases')
            ->assertJsonPath('grouped_cases.0.care_tasks.0.title', 'Tuesday Suture Check');
    }

    public function test_rbac_cross_tenant_isolation_and_arabic_exceptions(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $otherDoctor = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Unassigned',
            'email' => 'unassigned-cp-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::FieldDoctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $otherDoctor->id;

        $receptionist = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Receptionist CP',
            'email' => 'recep-cp-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Receptionist,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $receptionist->id;

        $collaborator = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Collab CP',
            'email' => 'collab-cp-'.uniqid().'@alphavet.com',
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

        // FieldDoctor cannot manage clinic_services (403), Receptionist cannot (403)
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($otherToken))
            ->postJson('/api/v1/clinic-services', ['name' => 'Unauthorized', 'default_price' => '10.00'])
            ->assertStatus(403);

        // Unassigned FieldDoctor & Receptionist cannot create care tasks on case (403)
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($otherToken))
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", ['title' => 'Nope', 'due_date' => '2026-12-24'])
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($recepToken))
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", ['title' => 'Nope', 'due_date' => '2026-12-24'])
            ->assertStatus(403);

        // Collaborator CAN create & complete care task
        $this->app['auth']->forgetGuards();
        $create = $this->withHeaders($this->headers($collabToken))
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", [
                'title' => 'Collab Wound Check',
                'due_date' => '2026-12-24',
            ]);
        $create->assertStatus(201);
        $taskId = (string) $create->json('data.0.id');

        $this->withHeaders($this->headers($collabToken))
            ->postJson("/api/v1/care-tasks/{$taskId}/complete", [])
            ->assertStatus(200);

        // Arabic exception when attempting to skip completed task
        $this->app['auth']->forgetGuards();
        $arResp = $this->withHeaders(array_merge($this->headers(), ['Accept-Language' => 'ar']))
            ->postJson("/api/v1/care-tasks/{$taskId}/skip", ['reason' => 'تجربة'])
            ->assertStatus(422);
        $msg = (string) ($arResp->json('errors.care_task.0') ?? '');
        $this->assertNotSame('', $msg);
        $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $msg);

        // Cross-tenant isolation -> 404
        $equineToken = (string) $this->withHeader('X-Tenant-ID', 'equinecare')
            ->postJson('/api/v1/auth/login', ['email' => 'sarah.jenkins@equinecare.com', 'password' => 'password123'])
            ->json('token');
        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->headers($equineToken, 'equinecare'))
            ->postJson("/api/v1/cases/{$this->case->id}/care-tasks", ['title' => 'Cross', 'due_date' => '2026-12-24'])
            ->assertStatus(404);
    }
}
