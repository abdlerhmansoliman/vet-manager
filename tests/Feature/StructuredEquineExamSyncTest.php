<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ClinicalCase;
use App\Models\ClinicalProgressNote;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Visit;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Str;
use Tests\TestCase;

class StructuredEquineExamSyncTest extends TestCase
{
    private string $token;

    private Tenant $tenant;

    private User $veterinarian;

    private Patient $patient;

    private ClinicalCase $case;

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

        $this->veterinarian = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->patient = Patient::factory()->create([
            'name_or_tag' => 'Al-Buraq',
            'species' => 'Equine',
        ]);
        $this->case = ClinicalCase::factory()->create([
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->veterinarian->id,
        ]);

        $tenantManager->reset();
    }

    public function test_portal_visit_soap_persists_structured_equine_exam_fields(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->tenant);

        $visit = Visit::create([
            'case_id' => $this->case->id,
            'title' => 'Colic & Lameness Exam',
            'visit_type' => 'emergency_intake',
            'status' => 'open',
            'visit_date' => now(),
        ]);

        $tenantManager->reset();

        $examFindings = [
            'respiratory' => ['check' => 'normal'],
            'gastrointestinal' => [
                'gut_sounds' => 'reduced',
                'digestive_disorder' => 'colic',
                'comment' => 'Mild gas distension',
            ],
            'musculoskeletal' => [
                'movement' => 'stiff',
                'lame_on' => ['LF'],
                'lameness_degree' => '2/5',
                'digital_pulse' => ['RF' => false, 'LF' => true, 'RH' => false, 'LH' => false],
                'comment' => 'Positive hoof tester LF',
            ],
        ];

        $this->actingAs($this->veterinarian, 'web')
            ->withHeader('X-Tenant-ID', 'alphavet')
            ->post("/portal/visits/{$visit->id}/soap", [
                'temperature_c' => 38.4,
                'heart_rate_bpm' => 48,
                'respiratory_rate' => 20,
                'mucous_membrane' => 'pink_moist',
                'crt_seconds' => 2.0,
                'body_condition_score' => 5,
                'pain_score' => 2,
                'general_attitude' => 'qar',
                'appetite' => 'reduced',
                'exam_findings' => $examFindings,
            ])
            ->assertRedirect();

        $tenantManager->switch($this->tenant);
        $note = ClinicalProgressNote::query()->where('visit_id', $visit->id)->first();
        $this->assertNotNull($note);
        $this->assertSame('2.0', (string) $note->crt_seconds);
        $this->assertSame(5, $note->body_condition_score);
        $this->assertSame('qar', $note->general_attitude);
        $this->assertSame('reduced', $note->appetite);
        $this->assertSame('2/5', $note->exam_findings['musculoskeletal']['lameness_degree'] ?? null);
        $this->assertTrue((bool) ($note->exam_findings['musculoskeletal']['digital_pulse']['LF'] ?? false));
        $tenantManager->reset();
    }

    public function test_sync_push_and_pull_preserve_structured_equine_exam_fields(): void
    {
        $noteId = (string) Str::uuid();
        $visitId = (string) Str::uuid();

        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sync/push', [
            'batch_id' => (string) Str::uuid(),
            'mutations' => [
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'visit',
                    'entity_id' => $visitId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $visitId,
                        'case_id' => $this->case->id,
                        'title' => 'Field Exam',
                        'visit_type' => 'field_visit',
                        'status' => 'open',
                        'visit_date' => now()->toIso8601String(),
                    ],
                ],
                [
                    'mutation_id' => (string) Str::uuid(),
                    'idempotency_key' => (string) Str::uuid(),
                    'entity_type' => 'clinical_progress_note',
                    'entity_id' => $noteId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $noteId,
                        'case_id' => $this->case->id,
                        'visit_id' => $visitId,
                        'vet_id' => $this->veterinarian->id,
                        'temperature_c' => 38.7,
                        'mucous_membrane' => 'congested',
                        'crt_seconds' => 2.5,
                        'body_condition_score' => 6,
                        'pain_score' => 3,
                        'general_attitude' => 'anxious',
                        'appetite' => 'anorexic',
                        'exam_findings' => [
                            'gastrointestinal' => ['gut_sounds' => 'absent', 'digestive_disorder' => 'impaction'],
                        ],
                        'created_at' => now()->toIso8601String(),
                    ],
                ],
            ],
        ])->assertOk();

        $since = now()->subMinute()->toIso8601String();
        $pull = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->getJson('/api/v1/sync/pull?since='.urlencode($since));

        $pull->assertOk();
        $notes = collect($pull->json('deltas.progress_notes'));
        $pulled = $notes->firstWhere('id', $noteId);

        $this->assertNotNull($pulled);
        $this->assertSame('anxious', $pulled['general_attitude']);
        $this->assertSame('anorexic', $pulled['appetite']);
        $this->assertSame('impaction', $pulled['exam_findings']['gastrointestinal']['digestive_disorder'] ?? null);
    }
}
