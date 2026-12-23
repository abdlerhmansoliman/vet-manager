<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CareTaskRecurrence;
use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use App\Models\Client;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CarePlanPortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

    private Client $client;

    private Patient $patient;

    private ClinicalCase $case;

    /** @var list<string> */
    private array $createdServiceIds = [];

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
        $this->client = Client::factory()->create();
        $this->patient = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Portal Care Mare',
        ]);
        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-PORTAL-CP-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Portal care plan test',
            'admitted_at' => now(),
        ]);

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if (class_exists(ClinicalCareTask::class)) {
            ClinicalCareTask::withTrashed()->where('case_id', $this->case->id)->forceDelete();
        }
        if (class_exists(ClinicService::class) && $this->createdServiceIds !== []) {
            ClinicService::withTrashed()->whereIn('id', $this->createdServiceIds)->forceDelete();
        }
        ClinicalCase::withTrashed()->where('id', $this->case->id)->forceDelete();

        $tenantManager->reset();
        parent::tearDown();
    }

    public function test_portal_services_and_clinical_plan_pages_and_actions(): void
    {
        $session = ['active_tenant_id' => $this->alphaTenant->id];

        // 1. Create a service via portal
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post('/portal/services', [
                'name' => 'Portal Bandage Change',
                'code' => 'PRT-BND',
                'category' => ClinicServiceCategory::WoundCare->value,
                'default_price' => '80.00',
                'is_active' => true,
            ])->assertRedirect();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $service = ClinicService::query()->where('code', 'PRT-BND')->firstOrFail();
        $this->createdServiceIds[] = (string) $service->id;
        $tenantManager->reset();

        // 2. Schedule a care task via portal
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post("/portal/cases/{$this->case->id}/care-tasks", [
                'clinic_service_id' => $service->id,
                'due_date' => '2026-12-24',
                'recurrence' => CareTaskRecurrence::Once->value,
            ])->assertRedirect();

        $tenantManager->switch($this->alphaTenant);
        $task = ClinicalCareTask::query()->where('case_id', $this->case->id)->firstOrFail();
        $tenantManager->reset();

        // 3. Render Clinical Plan Inertia page
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/clinical-plan?date=2026-12-24&scope=all')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ClinicalPlan/Index')
                ->has('weekDays', 7)
                ->has('groupedCases', 1)
                ->where('groupedCases.0.care_tasks.0.id', (string) $task->id)
            );

        // 4. Render Services Inertia page
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/services')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Services/Index')
                ->has('services')
            );

        // 5. Complete task via portal
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post("/portal/care-tasks/{$task->id}/complete", [
                'completion_notes' => 'Done on portal',
            ])->assertRedirect();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(CareTaskStatus::Completed, $task->fresh()->status);
        $tenantManager->reset();
    }
}
