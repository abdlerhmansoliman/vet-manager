<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\MedicationFrequency;
use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\InventoryProduct;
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
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MedicationRecordIndexTest extends TestCase
{
    private Tenant $alphaTenant;

    private Tenant $betaTenant;

    private User $owner;

    private User $doctor;

    private Client $client;

    private Patient $patientAlpha;

    private Patient $patientBeta;

    private ClinicalCase $caseActive;

    private ClinicalCase $caseCompleted;

    private ClinicalCase $caseDeleted;

    private InventoryProduct $productAmox;

    private InventoryProduct $productFlunixin;

    private MedicationOrder $orderActiveOwner;

    private MedicationOrder $orderCompletedDoctor;

    private MedicationOrder $orderDeletedCase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->alphaTenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $this->betaTenant = Tenant::query()->where('slug', 'equinecare')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        RbacSeeder::seedTenant();

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->doctor = User::query()->where('role', 'doctor')->firstOrFail();

        $this->client = Client::factory()->create();
        $this->patientAlpha = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Alpha Falcon',
            'species' => 'Canine',
        ]);
        $this->patientBeta = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Zebra Mare',
            'species' => 'Equine',
        ]);

        $this->caseActive = ClinicalCase::query()->create([
            'case_number' => 'CAS-MAR-ACTIVE-'.uniqid(),
            'patient_id' => $this->patientAlpha->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Post-op infection control',
            'admitted_at' => now()->subDays(2),
        ]);

        $this->caseCompleted = ClinicalCase::query()->create([
            'case_number' => 'CAS-MAR-DONE-'.uniqid(),
            'patient_id' => $this->patientBeta->id,
            'primary_veterinarian_id' => $this->doctor->id,
            'case_type' => 'outpatient',
            'status' => 'open',
            'priority' => 'urgent',
            'chief_complaint' => 'Colic analgesia',
            'admitted_at' => now()->subDays(5),
        ]);

        $this->caseDeleted = ClinicalCase::query()->create([
            'case_number' => 'CAS-MAR-DEL-'.uniqid(),
            'patient_id' => $this->patientAlpha->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'outpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Deleted case check',
            'admitted_at' => now()->subDay(),
        ]);
        $this->caseDeleted->delete();

        $this->productAmox = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Amoxicillin LA',
            'sku' => 'MAR-AMOX-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'is_active' => true,
        ]);

        $this->productFlunixin = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Flunixin Meglumine',
            'sku' => 'MAR-FLUN-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'is_active' => true,
        ]);

        $this->orderActiveOwner = MedicationOrder::query()->create([
            'case_id' => $this->caseActive->id,
            'patient_id' => $this->patientAlpha->id,
            'product_id' => $this->productAmox->id,
            'prescribed_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '15.0000',
            'route' => 'IM',
            'frequency' => MedicationFrequency::Every6Hours,
            'interval_hours' => 6,
            'duration_days' => 5,
            'total_doses' => 20,
            'started_at' => now()->subDay(),
            'status' => MedicationOrderStatus::Active,
        ]);

        // 1 administered, 1 overdue pending, 1 due today pending
        ScheduledDose::query()->create([
            'medication_order_id' => $this->orderActiveOwner->id,
            'case_id' => $this->caseActive->id,
            'patient_id' => $this->patientAlpha->id,
            'product_id' => $this->productAmox->id,
            'sequence_number' => 1,
            'scheduled_at' => now()->subDay(),
            'status' => ScheduledDoseStatus::Administered,
            'administered_at' => now()->subDay(),
            'administered_by_user_id' => $this->owner->id,
        ]);
        ScheduledDose::query()->create([
            'medication_order_id' => $this->orderActiveOwner->id,
            'case_id' => $this->caseActive->id,
            'patient_id' => $this->patientAlpha->id,
            'product_id' => $this->productAmox->id,
            'sequence_number' => 2,
            'scheduled_at' => now()->subHours(2),
            'status' => ScheduledDoseStatus::Pending,
        ]);
        ScheduledDose::query()->create([
            'medication_order_id' => $this->orderActiveOwner->id,
            'case_id' => $this->caseActive->id,
            'patient_id' => $this->patientAlpha->id,
            'product_id' => $this->productAmox->id,
            'sequence_number' => 3,
            'scheduled_at' => now()->addMinutes(20),
            'status' => ScheduledDoseStatus::Pending,
        ]);

        $this->orderCompletedDoctor = MedicationOrder::query()->create([
            'case_id' => $this->caseCompleted->id,
            'patient_id' => $this->patientBeta->id,
            'product_id' => $this->productFlunixin->id,
            'prescribed_by_user_id' => $this->doctor->id,
            'dose_amount_base_units' => '10.0000',
            'route' => 'IV',
            'frequency' => MedicationFrequency::OnceDaily,
            'interval_hours' => 24,
            'duration_days' => 7,
            'total_doses' => 7,
            'started_at' => now()->subDays(5),
            'status' => MedicationOrderStatus::Completed,
        ]);

        ScheduledDose::query()->create([
            'medication_order_id' => $this->orderCompletedDoctor->id,
            'case_id' => $this->caseCompleted->id,
            'patient_id' => $this->patientBeta->id,
            'product_id' => $this->productFlunixin->id,
            'sequence_number' => 1,
            'scheduled_at' => now()->subDays(5),
            'status' => ScheduledDoseStatus::Administered,
            'administered_at' => now()->subDays(5),
            'administered_by_user_id' => $this->doctor->id,
        ]);

        $this->orderDeletedCase = MedicationOrder::query()->create([
            'case_id' => $this->caseDeleted->id,
            'patient_id' => $this->patientAlpha->id,
            'product_id' => $this->productAmox->id,
            'prescribed_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '5.0000',
            'route' => 'SC',
            'frequency' => MedicationFrequency::Once,
            'interval_hours' => 0,
            'duration_days' => 1,
            'total_doses' => 1,
            'started_at' => now()->subDay(),
            'status' => MedicationOrderStatus::Active,
        ]);

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        ScheduledDose::query()->whereIn('medication_order_id', [
            $this->orderActiveOwner->id,
            $this->orderCompletedDoctor->id,
            $this->orderDeletedCase->id,
        ])->delete();

        MedicationOrder::withTrashed()->whereIn('id', [
            $this->orderActiveOwner->id,
            $this->orderCompletedDoctor->id,
            $this->orderDeletedCase->id,
        ])->forceDelete();

        ClinicalCase::withTrashed()->whereIn('id', [
            $this->caseActive->id,
            $this->caseCompleted->id,
            $this->caseDeleted->id,
        ])->forceDelete();

        $this->productAmox->forceDelete();
        $this->productFlunixin->forceDelete();
        $this->patientAlpha->forceDelete();
        $this->patientBeta->forceDelete();
        $this->client->forceDelete();

        $tenantManager->reset();

        parent::tearDown();
    }

    public function test_portal_medication_record_renders_active_orders_and_excludes_deleted_cases(): void
    {
        $this->actingAs($this->owner, 'web');

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Medications/Index')
                ->has('orders', 1)
                ->where('orders.0.id', $this->orderActiveOwner->id)
                ->where('orders.0.patient_name', 'Alpha Falcon')
                ->where('orders.0.product_name', 'Amoxicillin LA')
                ->where('orders.0.prescribed_by_name', $this->owner->name)
                ->where('orders.0.administered_count', 1)
                ->where('orders.0.overdue_count', 1)
                ->has('orders.0.ends_at')
                ->where('stats.active_courses', 1)
                ->where('stats.completed_courses', 1)
                ->where('stats.overdue_doses', 1)
                ->has('pagination')
                ->has('prescribers')
            );
    }

    public function test_portal_medication_record_filters_by_status_search_prescriber_due_and_sort(): void
    {
        $this->actingAs($this->owner, 'web');

        // Status = all returns both non-deleted courses
        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record?status=all&sort_by=patient_name&sort_dir=desc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Medications/Index')
                ->has('orders', 2)
                ->where('orders.0.patient_name', 'Zebra Mare')
                ->where('orders.1.patient_name', 'Alpha Falcon')
            );

        // Filter by prescriber + status=completed
        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record?status=completed&prescriber_id='.$this->doctor->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 1)
                ->where('orders.0.id', $this->orderCompletedDoctor->id)
            );

        // Search by case number
        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record?status=all&search='.urlencode($this->caseCompleted->case_number))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 1)
                ->where('orders.0.id', $this->orderCompletedDoctor->id)
            );

        // Due filter = overdue
        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record?due_filter=overdue')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 1)
                ->where('orders.0.id', $this->orderActiveOwner->id)
            );

        // Scope = mine for doctor excludes owner-only course
        $this->actingAs($this->doctor, 'web');
        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record?status=all&scope=mine')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 1)
                ->where('orders.0.id', $this->orderCompletedDoctor->id)
            );
    }

    public function test_portal_medication_record_supports_all_documented_sort_keys(): void
    {
        $this->actingAs($this->owner, 'web');

        // product_name asc: Amoxicillin LA -> Flunixin Meglumine
        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record?status=all&sort_by=product_name&sort_dir=asc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 2)
                ->where('orders.0.id', $this->orderActiveOwner->id)
                ->where('orders.1.id', $this->orderCompletedDoctor->id)
            );

        // duration_days desc: 7 days -> 5 days
        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/medication-record?status=all&sort_by=duration_days&sort_dir=desc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 2)
                ->where('orders.0.id', $this->orderCompletedDoctor->id)
                ->where('orders.1.id', $this->orderActiveOwner->id)
            );

        // prescribed_by_name, ends_at, status, started_at all resolve cleanly
        foreach (['prescribed_by_name', 'ends_at', 'status', 'started_at'] as $sortKey) {
            $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
                ->get("/portal/medication-record?status=all&sort_by={$sortKey}&sort_dir=asc")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('orders', 2)
                    ->where('filters.sort_by', $sortKey)
                );
        }
    }

    public function test_portal_case_show_respects_initial_tab_query_param_and_falls_back_safely(): void
    {
        $this->actingAs($this->owner, 'web');

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get("/portal/cases/{$this->caseActive->id}?tab=medications")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cases/Show')
                ->where('initialTab', 'medications')
            );

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get("/portal/cases/{$this->caseActive->id}?tab=unknown_tab")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cases/Show')
                ->where('initialTab', 'visits')
            );
    }

    public function test_api_clinic_medication_orders_returns_paginated_list_and_enforces_tenant_isolation(): void
    {
        $token = $this->owner->createToken('test-token')->plainTextToken;

        $this->withToken($token)
            ->withHeader('X-Tenant-ID', $this->alphaTenant->id)
            ->getJson('/api/v1/medication-orders?status=all')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('stats.active_courses', 1)
            ->assertJsonPath('stats.completed_courses', 1)
            ->assertJsonCount(2, 'data');

        // Cross-tenant isolation: querying equinecare must not leak alphavet orders
        $this->withToken($token)
            ->withHeader('X-Tenant-ID', $this->betaTenant->id)
            ->getJson('/api/v1/medication-orders?status=all')
            ->assertOk()
            ->assertJsonMissing(['id' => $this->orderActiveOwner->id])
            ->assertJsonMissing(['id' => $this->orderCompletedDoctor->id]);
    }
}
