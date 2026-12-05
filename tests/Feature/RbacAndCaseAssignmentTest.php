<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Client;
use App\Models\Patient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RbacAndCaseAssignmentTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        app(TenantManager::class)->switch($this->tenant);

        RbacSeeder::seedTenant();

        $this->owner = User::query()->where('role', StaffRole::Owner)->firstOrFail();

        $this->doctor = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Regular Vet',
            'email' => 'regular.vet.'.Str::uuid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);

        $client = Client::factory()->create();

        $this->patient = Patient::factory()->create([
            'client_id' => $client->id,
            'name_or_tag' => 'Rex',
        ]);
        app(TenantManager::class)->reset();
    }

    public function test_owner_can_assign_any_doctor_when_opening_and_updating_case(): void
    {
        $token = $this->owner->createToken('test')->plainTextToken;

        $createResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($token)
            ->postJson('/api/v1/cases', [
                'patient_id' => $this->patient->id,
                'primary_veterinarian_id' => $this->doctor->id,
                'chief_complaint' => 'Lethargy and fever',
            ]);

        $createResponse->assertStatus(201);
        $caseId = $createResponse->json('data.id');
        $this->assertSame($this->doctor->id, $createResponse->json('data.primary_veterinarian_id'));

        $updateResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($token)
            ->putJson("/api/v1/cases/{$caseId}", [
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Lethargy and fever',
                'case_type' => 'outpatient',
                'status' => 'open',
                'priority' => 'urgent',
            ]);

        $updateResponse->assertOk();
        $this->assertSame($this->owner->id, $updateResponse->json('data.primary_veterinarian_id'));
    }

    public function test_regular_doctor_cannot_assign_or_reassign_another_doctor(): void
    {
        $doctorToken = $this->doctor->createToken('test')->plainTextToken;

        $createResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($doctorToken)
            ->postJson('/api/v1/cases', [
                'patient_id' => $this->patient->id,
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Routine checkup',
            ]);

        $createResponse->assertStatus(201);
        $caseId = $createResponse->json('data.id');
        // Forced to self because doctor lacks cases.assign_doctor
        $this->assertSame($this->doctor->id, $createResponse->json('data.primary_veterinarian_id'));

        $updateResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($doctorToken)
            ->putJson("/api/v1/cases/{$caseId}", [
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Routine checkup updated',
                'case_type' => 'outpatient',
                'status' => 'open',
                'priority' => 'routine',
            ]);

        $updateResponse->assertOk();
        // Preserved original primary_veterinarian_id
        $this->assertSame($this->doctor->id, $updateResponse->json('data.primary_veterinarian_id'));
    }

    public function test_per_user_permission_override_dynamically_grants_case_assignment(): void
    {
        app(TenantManager::class)->switch($this->tenant);
        $perm = Permission::query()->where('name', 'cases.assign_doctor')->firstOrFail();

        DB::connection('tenant')->table('user_permissions')->insert([
            'user_id' => $this->doctor->id,
            'permission_id' => $perm->id,
            'granted' => true,
        ]);
        $this->doctor->flushPermissionCache();

        $this->assertTrue($this->doctor->hasPermission('cases.assign_doctor'));
        app(TenantManager::class)->reset();

        $doctorToken = $this->doctor->createToken('test')->plainTextToken;
        $response = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($doctorToken)
            ->postJson('/api/v1/cases', [
                'patient_id' => $this->patient->id,
                'primary_veterinarian_id' => $this->owner->id,
                'chief_complaint' => 'Delegated case',
            ]);

        $response->assertStatus(201);
        $this->assertSame($this->owner->id, $response->json('data.primary_veterinarian_id'));
    }

    public function test_owner_can_manage_custom_roles_and_non_owner_is_forbidden(): void
    {
        $ownerToken = $this->owner->createToken('test')->plainTextToken;
        $doctorToken = $this->doctor->createToken('test')->plainTextToken;

        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($doctorToken)
            ->getJson('/api/v1/roles')
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();

        $createRes = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($ownerToken)
            ->postJson('/api/v1/roles', [
                'name' => 'shift_supervisor',
                'display_name' => 'Shift Supervisor',
                'permissions' => ['cases.assign_doctor', 'clinical.prescribe'],
            ]);

        $createRes->assertStatus(201);
        $roleId = $createRes->json('data.id');
        $this->assertContains('cases.assign_doctor', $createRes->json('data.permissions'));

        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($ownerToken)
            ->putJson("/api/v1/roles/{$roleId}", [
                'display_name' => 'Senior Shift Supervisor',
                'permissions' => ['cases.assign_doctor'],
            ])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Senior Shift Supervisor');

        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($ownerToken)
            ->deleteJson("/api/v1/roles/{$roleId}")
            ->assertStatus(204);

        $this->assertNull(Role::query()->find($roleId));
    }

    public function test_owner_can_access_portal_roles_page_and_manage_roles(): void
    {
        app(TenantManager::class)->switch($this->tenant);

        $this->actingAs($this->doctor, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->get('/portal/roles')
            ->assertStatus(403);

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->get('/portal/roles')
            ->assertOk();

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->post('/portal/roles', [
                'name' => 'senior_nurse',
                'display_name' => 'Senior Nurse',
                'permissions' => ['clinical.witness_controlled'],
            ])
            ->assertRedirect(route('portal.roles.index'));

        $created = Role::query()->where('name', 'senior_nurse')->firstOrFail();

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->put("/portal/roles/{$created->id}", [
                'display_name' => 'Lead Nurse',
                'permissions' => ['clinical.witness_controlled', 'cases.assign_doctor'],
            ])
            ->assertRedirect(route('portal.roles.index'));

        $this->assertSame('Lead Nurse', $created->fresh()->display_name);

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->delete("/portal/roles/{$created->id}")
            ->assertRedirect(route('portal.roles.index'));

        $this->assertNull(Role::query()->find($created->id));
        app(TenantManager::class)->reset();
    }

    public function test_owner_can_add_additional_doctor_who_can_then_edit_case_and_create_visit(): void
    {
        app(TenantManager::class)->switch($this->tenant);

        $otherDoctor = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Unassigned Vet',
            'email' => 'unassigned.vet.'.Str::uuid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        app(TenantManager::class)->reset();

        $ownerToken = $this->owner->createToken('test')->plainTextToken;
        $doctorToken = $this->doctor->createToken('test')->plainTextToken;
        $otherToken = $otherDoctor->createToken('test')->plainTextToken;

        // Owner opens case with owner as primary and $this->doctor as additional doctor
        $createRes = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($ownerToken)
            ->postJson('/api/v1/cases', [
                'patient_id' => $this->patient->id,
                'primary_veterinarian_id' => $this->owner->id,
                'assigned_veterinarian_ids' => [$this->doctor->id],
                'chief_complaint' => 'Collaborative surgical case',
            ]);

        $createRes->assertStatus(201);
        $caseId = $createRes->json('data.id');
        $this->assertContains($this->doctor->id, $createRes->json('data.assigned_veterinarian_ids'));

        // Unassigned doctor cannot edit case or create visit
        $this->app['auth']->forgetGuards();
        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($otherToken)
            ->putJson("/api/v1/cases/{$caseId}", [
                'chief_complaint' => 'Tampered',
                'case_type' => 'outpatient',
                'status' => 'open',
                'priority' => 'routine',
            ])
            ->assertStatus(403);

        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($otherToken)
            ->postJson("/api/v1/cases/{$caseId}/visits", [
                'title' => 'Unauthorized Visit',
            ])
            ->assertStatus(403);

        // Additional assigned doctor CAN edit case and CAN create visit
        $this->app['auth']->forgetGuards();
        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($doctorToken)
            ->putJson("/api/v1/cases/{$caseId}", [
                'chief_complaint' => 'Updated by co-attending doctor',
                'case_type' => 'outpatient',
                'status' => 'open',
                'priority' => 'urgent',
            ])
            ->assertOk();

        $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withToken($doctorToken)
            ->postJson("/api/v1/cases/{$caseId}/visits", [
                'title' => 'Co-Attending Follow-up Visit',
            ])
            ->assertStatus(201);
    }
}
