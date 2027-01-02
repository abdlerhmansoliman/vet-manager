<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\CaseType;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CaseNotesTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private string $token;

    private Client $client;

    private Patient $patient;

    /** @var list<string> */
    private array $createdCaseIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        app(TenantManager::class)->switch($this->tenant);

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->token = $this->owner->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $this->client = Client::factory()->create(['name' => 'Case Notes Owner']);
        $this->patient = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Case Notes Horse',
        ]);

        app(TenantManager::class)->reset();
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->switch($this->tenant);

        if ($this->createdCaseIds !== []) {
            ClinicalCase::query()->whereIn('id', $this->createdCaseIds)->forceDelete();
        }

        $this->patient->forceDelete();
        $this->client->forceDelete();

        app(TenantManager::class)->reset();

        parent::tearDown();
    }

    public function test_api_creates_reads_updates_and_clears_case_notes(): void
    {
        $createRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/v1/cases', [
                'patient_id' => $this->patient->id,
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Recurrent colic episodes',
                'case_type' => CaseType::Outpatient->value,
                'priority' => CasePriority::Urgent->value,
                'notes' => 'Keep patient NPO until ultrasound is completed.',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.notes', 'Keep patient NPO until ultrasound is completed.');

        $caseId = $createRes->json('data.id');
        $this->createdCaseIds[] = $caseId;

        $showRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/v1/cases/{$caseId}");

        $showRes->assertStatus(200)
            ->assertJsonPath('data.notes', 'Keep patient NPO until ultrasound is completed.');

        // Update notes
        $updateRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/v1/cases/{$caseId}", [
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Recurrent colic episodes',
                'case_type' => CaseType::Outpatient->value,
                'status' => CaseStatus::UnderObservation->value,
                'priority' => CasePriority::Urgent->value,
                'notes' => 'Ultrasound clear; start slow refeeding.',
            ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.notes', 'Ultrasound clear; start slow refeeding.');

        // Clear notes with empty string -> normalized to null
        $clearRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->putJson("/api/v1/cases/{$caseId}", [
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Recurrent colic episodes',
                'case_type' => CaseType::Outpatient->value,
                'status' => CaseStatus::UnderObservation->value,
                'priority' => CasePriority::Urgent->value,
                'notes' => '',
            ]);

        $clearRes->assertStatus(200)
            ->assertJsonPath('data.notes', null);
    }

    public function test_web_portal_saves_updates_and_displays_case_notes(): void
    {
        $storeRes = $this->actingAs($this->owner, 'web')
            ->withSession([
                'active_tenant_id' => $this->tenant->id,
                '_token' => 'test-csrf',
            ])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->post('/portal/cases', [
                'patient_id' => $this->patient->id,
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Lameness right forelimb',
                'case_type' => CaseType::Outpatient->value,
                'priority' => CasePriority::Routine->value,
                'notes' => 'Check hoof testers before nerve block.',
            ]);

        $storeRes->assertSessionHasNoErrors();

        app(TenantManager::class)->switch($this->tenant);
        $case = ClinicalCase::query()
            ->where('patient_id', $this->patient->id)
            ->latest('created_at')
            ->firstOrFail();
        $this->createdCaseIds[] = $case->id;
        app(TenantManager::class)->reset();

        $this->assertSame('Check hoof testers before nerve block.', $case->notes);

        $showRes = $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->get("/portal/cases/{$case->id}");

        $showRes->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cases/Show')
                ->where('case.notes', 'Check hoof testers before nerve block.')
            );

        $updateRes = $this->actingAs($this->owner, 'web')
            ->withSession([
                'active_tenant_id' => $this->tenant->id,
                '_token' => 'test-csrf',
            ])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->put("/portal/cases/{$case->id}", [
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Lameness right forelimb',
                'case_type' => CaseType::Outpatient->value,
                'status' => CaseStatus::UnderObservation->value,
                'priority' => CasePriority::Routine->value,
                'notes' => 'Updated handover: schedule radiographs tomorrow.',
            ]);

        $updateRes->assertSessionHasNoErrors();
        $this->assertSame('Updated handover: schedule radiographs tomorrow.', $case->fresh()->notes);
    }

    public function test_sync_push_and_pull_roundtrip_case_notes(): void
    {
        $caseId = (string) Str::uuid();
        $this->createdCaseIds[] = $caseId;
        $since = now()->subSeconds(5)->utc()->toIso8601String();

        $pushCreate = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'id' => (string) Str::uuid(),
                        'entity_type' => 'clinical_case',
                        'entity_id' => $caseId,
                        'operation' => 'create',
                        'payload' => [
                            'id' => $caseId,
                            'patient_id' => $this->patient->id,
                            'primary_veterinarian_id' => $this->owner->id,
                            'case_type' => 'outpatient',
                            'status' => 'open',
                            'priority' => 'urgent',
                            'chief_complaint' => 'Offline sync case',
                            'notes' => 'Synced initial handover note',
                        ],
                    ],
                ],
            ]);

        $pushCreate->assertStatus(200);

        app(TenantManager::class)->switch($this->tenant);
        $this->assertDatabaseHas('cases', [
            'id' => $caseId,
            'notes' => 'Synced initial handover note',
        ]);
        app(TenantManager::class)->reset();

        $pushUpdate = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'id' => (string) Str::uuid(),
                        'entity_type' => 'clinical_case',
                        'entity_id' => $caseId,
                        'operation' => 'update',
                        'payload' => [
                            'notes' => 'Synced updated handover note',
                        ],
                    ],
                ],
            ]);

        $pushUpdate->assertStatus(200);

        $pullRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson('/api/v1/sync/pull?limit=1000&since='.urlencode($since));

        $pullRes->assertStatus(200);
        $cases = collect($pullRes->json('deltas.cases'));
        $pulled = $cases->firstWhere('id', $caseId);
        $this->assertNotNull($pulled);
        $this->assertSame('Synced updated handover note', $pulled['notes']);
    }
}
