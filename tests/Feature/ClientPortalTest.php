<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Models\Client;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    private Tenant $tenant;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        $loginResponse = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => 'john.miller@alphavet.com',
                'password' => 'password123',
            ]);

        $this->token = (string) $loginResponse->json('token');

        app(TenantManager::class)->switch($this->tenant);
        $this->user = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        app(TenantManager::class)->reset();
    }

    public function test_portal_clients_index_filters_by_client_type_and_search(): void
    {
        $suffix = Str::random(6);
        app(TenantManager::class)->switch($this->tenant);
        $individual = Client::factory()->individual()->create([
            'name' => "Portal Individual {$suffix}",
            'phone_primary' => '+20100000001',
        ]);
        $farm = Client::factory()->farm()->create([
            'name' => "Portal Farm {$suffix}",
            'phone_primary' => '+20100000002',
            'physical_address' => 'Desert Road KM 40',
        ]);
        app(TenantManager::class)->reset();

        $response = $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->get('/portal/clients?client_type=farm_manager&search='.urlencode("Farm {$suffix}"));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Index')
                ->where('filters.client_type', 'farm_manager')
                ->where('filters.search', "Farm {$suffix}")
                ->has('clients', 1)
                ->where('clients.0.id', $farm->id)
                ->where('clients.0.client_type', ClientType::FarmManager->value)
            );
    }

    public function test_portal_clients_crud_create_show_edit_and_update(): void
    {
        // Create page
        $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->get('/portal/clients/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Clients/Create'));

        // Store client
        $storeResponse = $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->post('/portal/clients', [
                'client_type' => ClientType::FarmManager->value,
                'name' => 'Al-Nour Equestrian',
                'contact_person' => 'Hassan Ali',
                'phone_primary' => '+20111222333',
                'phone_secondary' => '+20111222444',
                'physical_address' => 'Giza Stables Zone',
                'notes' => 'Gate code 4412',
            ]);

        $storeResponse->assertRedirect();

        app(TenantManager::class)->switch($this->tenant);
        $client = Client::query()->where('name', 'Al-Nour Equestrian')->firstOrFail();
        app(TenantManager::class)->reset();

        // Show page
        $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->get("/portal/clients/{$client->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Show')
                ->where('client.id', $client->id)
                ->where('client.client_type', ClientType::FarmManager->value)
                ->where('client.contact_person', 'Hassan Ali')
            );

        // Edit page
        $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->get("/portal/clients/{$client->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Edit')
                ->where('client.id', $client->id)
                ->where('client.name', 'Al-Nour Equestrian')
            );

        // Update client
        $updateResponse = $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->put("/portal/clients/{$client->id}", [
                'client_type' => ClientType::LivestockEnterprise->value,
                'name' => 'Al-Nour Livestock Group',
                'contact_person' => 'Dr. Karim',
                'phone_primary' => '+20111999888',
                'phone_secondary' => '+20111999777',
                'physical_address' => 'Alexandria Desert Road',
                'notes' => 'Updated biosecurity protocol',
            ]);

        $updateResponse->assertRedirect("/portal/clients/{$client->id}");

        app(TenantManager::class)->switch($this->tenant);
        $client->refresh();
        $this->assertSame(ClientType::LivestockEnterprise, $client->client_type);
        $this->assertSame('Al-Nour Livestock Group', $client->name);
        $this->assertSame('Dr. Karim', $client->contact_person);
        $this->assertSame('+20111999888', $client->phone_primary);
        $this->assertSame('Alexandria Desert Road', $client->physical_address);
        app(TenantManager::class)->reset();
    }

    public function test_portal_quick_store_creates_client_and_returns_json(): void
    {
        $invalid = $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->postJson('/portal/clients/quick', []);

        $invalid->assertStatus(422)
            ->assertJsonValidationErrors(['client_type', 'name', 'phone_primary']);

        $response = $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->postJson('/portal/clients/quick', [
                'client_type' => ClientType::Individual->value,
                'name' => 'Quick Modal Client',
                'phone_primary' => '+20122333444',
                'physical_address' => 'Maadi, Cairo',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('client.name', 'Quick Modal Client')
            ->assertJsonPath('client.client_type', ClientType::Individual->value)
            ->assertJsonPath('client.phone_primary', '+20122333444');
    }

    public function test_portal_patient_create_provides_clients_preselected_client_and_species_options(): void
    {
        app(TenantManager::class)->switch($this->tenant);
        $client = Client::factory()->create(['name' => 'Preselected Owner']);
        app(TenantManager::class)->reset();

        $this->actingAs($this->user, 'web')
            ->withSession(['tenant_slug' => 'alphavet'])
            ->get("/portal/patients/create?client_id={$client->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patients/Create')
                ->where('preselectedClientId', $client->id)
                ->has('clients')
                ->has('speciesOptions')
            );
    }

    public function test_sync_push_updates_existing_client_and_reassigns_patient_client(): void
    {
        app(TenantManager::class)->switch($this->tenant);
        $oldClient = Client::factory()->create(['name' => 'Old Owner']);
        $newClient = Client::factory()->create(['name' => 'New Owner']);
        $patient = Patient::factory()->create(['client_id' => $oldClient->id, 'name_or_tag' => 'Storm']);
        app(TenantManager::class)->reset();

        $push = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->postJson('/api/v1/sync/push', [
                'mutations' => [
                    [
                        'idempotency_key' => (string) Str::uuid(),
                        'entity_type' => 'client',
                        'entity_id' => $oldClient->id,
                        'action' => 'update',
                        'client_timestamp' => now()->addMinute()->toIso8601String(),
                        'payload' => [
                            'id' => $oldClient->id,
                            'name' => 'Updated Old Owner',
                            'contact_person' => 'Manager X',
                            'updated_at' => now()->addMinute()->toIso8601String(),
                        ],
                    ],
                    [
                        'idempotency_key' => (string) Str::uuid(),
                        'entity_type' => 'patient',
                        'entity_id' => $patient->id,
                        'action' => 'update',
                        'client_timestamp' => now()->addMinute()->toIso8601String(),
                        'payload' => [
                            'id' => $patient->id,
                            'client_id' => $newClient->id,
                            'name_or_tag' => 'Storm',
                            'updated_at' => now()->addMinute()->toIso8601String(),
                        ],
                    ],
                ],
            ]);

        $push->assertOk();
        $results = collect($push->json('results'));
        $this->assertSame('applied', $results->firstWhere('entity_id', $oldClient->id)['status'] ?? null);
        $this->assertSame('applied', $results->firstWhere('entity_id', $patient->id)['status'] ?? null);

        app(TenantManager::class)->switch($this->tenant);
        $oldClient->refresh();
        $patient->refresh();
        $this->assertSame('Updated Old Owner', $oldClient->name);
        $this->assertSame('Manager X', $oldClient->contact_person);
        $this->assertSame($newClient->id, $patient->client_id);
        app(TenantManager::class)->reset();
    }
}
