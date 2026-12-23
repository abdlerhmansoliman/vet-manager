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
use Illuminate\Support\Str;
use Tests\TestCase;

class CarePlanSyncTest extends TestCase
{
    private string $token;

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
            'name_or_tag' => 'Sync Care Horse',
        ]);
        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-SYNC-CP-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Sync care task test',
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

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => 'alphavet',
            'Accept' => 'application/json',
        ];
    }

    public function test_sync_pull_and_push_for_clinic_services_and_care_tasks(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $service = ClinicService::query()->create([
            'name' => 'Sync Wound Dressing',
            'code' => 'SYNC-WND-'.uniqid(),
            'category' => ClinicServiceCategory::WoundCare,
            'default_price' => '120.00',
            'is_active' => true,
        ]);
        $this->createdServiceIds[] = (string) $service->id;

        $tenantManager->reset();

        $task1Id = (string) Str::uuid();
        $task2Id = (string) Str::uuid();
        $groupId = (string) Str::uuid();

        // 1. Push create recurring care tasks from mobile
        $pushCreate = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'idempotency_key' => (string) Str::uuid(),
                        'entity_type' => 'care_task',
                        'entity_id' => $task1Id,
                        'action' => 'create',
                        'client_timestamp' => now()->toIso8601String(),
                        'payload' => [
                            'case_id' => $this->case->id,
                            'clinic_service_id' => $service->id,
                            'due_date' => '2026-12-24',
                            'recurrence' => CareTaskRecurrence::Daily->value,
                            'occurrences' => 2,
                            'recurrence_group_id' => $groupId,
                            'task_ids' => [$task1Id, $task2Id],
                        ],
                    ],
                ],
            ]);
        $pushCreate->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied');

        // 2. Push complete task #1 and reschedule task #2
        $pushActions = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'idempotency_key' => (string) Str::uuid(),
                        'entity_type' => 'care_task',
                        'entity_id' => $task1Id,
                        'action' => 'complete',
                        'client_timestamp' => now()->toIso8601String(),
                        'payload' => [
                            'completion_notes' => 'Completed offline in barn.',
                        ],
                    ],
                    [
                        'mutation_id' => (string) Str::uuid(),
                        'idempotency_key' => (string) Str::uuid(),
                        'entity_type' => 'care_task',
                        'entity_id' => $task2Id,
                        'action' => 'reschedule',
                        'client_timestamp' => now()->toIso8601String(),
                        'payload' => [
                            'due_date' => '2026-12-27',
                        ],
                    ],
                ],
            ]);
        $pushActions->assertStatus(200)
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.1.status', 'applied');

        // 3. Pull deltas -> must include clinic_services and clinical_care_tasks
        $pullResp = $this->withHeaders($this->headers())
            ->getJson('/api/v1/sync/pull?since=2020-01-01T00:00:00Z');
        $pullResp->assertStatus(200);

        $pulledServices = collect($pullResp->json('deltas.clinic_services'))->pluck('id')->all();
        $pulledTasks = collect($pullResp->json('deltas.clinical_care_tasks'))->keyBy('id');

        $this->assertContains((string) $service->id, $pulledServices);
        $this->assertTrue($pulledTasks->has($task1Id));
        $this->assertTrue($pulledTasks->has($task2Id));
        $this->assertSame(CareTaskStatus::Completed->value, $pulledTasks[$task1Id]['status']);
        $this->assertSame('2026-12-27', substr((string) $pulledTasks[$task2Id]['due_date'], 0, 10));
    }
}
