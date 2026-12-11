<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Inventory\ReceiveStockAction;
use App\DTOs\Inventory\ReceiveStockDTO;
use App\Enums\ContainerStatus;
use App\Enums\MeasurementBaseUnit;
use App\Enums\StaffRole;
use App\Enums\StockMovementType;
use App\Events\TenantNotificationCreated;
use App\Jobs\ProcessSyncMutationsJob;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\TenantDatabaseNotification;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\CaseAssignedNotification;
use App\Services\Inventory\BatchDeductionService;
use App\Services\Inventory\InventoryDeductionService;
use App\Services\Notifications\TenantNotificationDispatcher;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationSystemTest extends TestCase
{
    private Tenant $alphaTenant;

    private Tenant $equineTenant;

    private User $owner;

    private User $headVet;

    private User $doctor;

    private User $doctorTwo;

    private Patient $patient;

    /** @var list<string> */
    private array $createdUserIds = [];

    /** @var list<string> */
    private array $createdProductIds = [];

    private string $clientId = '';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->alphaTenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $this->equineTenant = Tenant::query()->where('slug', 'equinecare')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        RbacSeeder::seedTenant();

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();

        $this->headVet = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Head Vet',
            'email' => 'headvet-notif-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::HeadVet,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $this->headVet->id;

        $this->doctor = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Field One',
            'email' => 'doc1-notif-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $this->doctor->id;

        $this->doctorTwo = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Field Two',
            'email' => 'doc2-notif-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $this->doctorTwo->id;

        $client = Client::factory()->create();
        $this->clientId = (string) $client->id;
        $this->patient = Patient::factory()->create([
            'client_id' => $client->id,
            'name_or_tag' => 'Thunderbolt',
        ]);

        // Ensure clean notification & settings state in alphavet for each test
        TenantDatabaseNotification::query()->delete();
        $settings = app(ClinicSettings::class);
        $settings->low_stock_threshold = '5.0000';
        $settings->default_low_stock_threshold = 5;
        $settings->notify_on_low_stock = true;
        $settings->save();

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        TenantDatabaseNotification::query()->delete();

        $settings = app(ClinicSettings::class);
        $settings->low_stock_threshold = '5.0000';
        $settings->default_low_stock_threshold = 5;
        $settings->notify_on_low_stock = true;
        $settings->save();

        if ($this->createdProductIds !== []) {
            InventoryBatch::query()
                ->whereIn('product_id', $this->createdProductIds)
                ->update(['current_base_balance' => '0.0000']);
            InventoryProduct::query()->whereIn('id', $this->createdProductIds)->delete();
        }

        $caseIds = ClinicalCase::withTrashed()
            ->where('patient_id', $this->patient->id)
            ->pluck('id')
            ->all();

        if ($caseIds !== []) {
            DB::connection('tenant')->table('case_veterinarians')->whereIn('case_id', $caseIds)->delete();
            DB::connection('tenant')->table('visits')->whereIn('case_id', $caseIds)->delete();
            DB::connection('tenant')->table('cases')->whereIn('id', $caseIds)->delete();
        }

        DB::connection('tenant')->table('patients')->where('id', $this->patient->id)->delete();
        if ($this->clientId !== '') {
            DB::connection('tenant')->table('clients')->where('id', $this->clientId)->delete();
        }

        if ($this->createdUserIds !== []) {
            User::query()->whereIn('id', $this->createdUserIds)->update(['is_active' => false]);
        }

        $tenantManager->switch($this->equineTenant);
        TenantDatabaseNotification::query()->delete();

        $tenantManager->reset();

        parent::tearDown();
    }

    public function test_admin_and_head_can_update_decimal_low_stock_threshold_while_doctor_is_forbidden(): void
    {
        $ownerToken = $this->owner->createToken('test', ["tenant:{$this->alphaTenant->id}"])->plainTextToken;
        $headToken = $this->headVet->createToken('test', ["tenant:{$this->alphaTenant->id}"])->plainTextToken;
        $docToken = $this->doctor->createToken('test', ["tenant:{$this->alphaTenant->id}"])->plainTextToken;

        // Owner sets decimal threshold via PATCH
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->patchJson('/api/v1/clinic/settings', [
                'low_stock_threshold' => '2.5000',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.low_stock_threshold', '2.5000');

        // GET reflects updated decimal threshold
        auth()->forgetGuards();
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($docToken)
            ->getJson('/api/v1/clinic/settings')
            ->assertStatus(200)
            ->assertJsonPath('data.low_stock_threshold', '2.5000');

        // HeadVet can disable alerts by setting 0
        auth()->forgetGuards();
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($headToken)
            ->patchJson('/api/v1/clinic/settings', [
                'low_stock_threshold' => 0,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.low_stock_threshold', '0.0000');

        // Negative value fails validation
        auth()->forgetGuards();
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->patchJson('/api/v1/clinic/settings', [
                'low_stock_threshold' => -1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['low_stock_threshold']);

        // Regular doctor gets 403
        auth()->forgetGuards();
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($docToken)
            ->patchJson('/api/v1/clinic/settings', [
                'low_stock_threshold' => '10.0000',
            ])
            ->assertStatus(403);
    }

    public function test_unexpired_stock_calculation_low_stock_anti_spam_replenishment_reset_and_negative_stock(): void
    {
        Event::fake([TenantNotificationCreated::class]);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $product = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Amoxicillin Injectable',
            'sku' => 'AMX-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'is_controlled' => false,
            'reorder_threshold' => '0.0000', // falls back to clinic low_stock_threshold ('5.0000')
            'packaging_factor' => '10.0000',
        ]);
        $this->createdProductIds[] = (string) $product->id;

        // Expired batch (100 ml) MUST be excluded from available unexpired stock
        InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'EXP-BATCH',
            'expiration_date' => now()->subDays(2)->toDateString(),
            'initial_base_quantity' => '100.0000',
            'current_base_balance' => '100.0000',
        ]);

        // Active unexpired batch (8 ml)
        $activeBatch = InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'ACT-BATCH',
            'expiration_date' => now()->addDays(60)->toDateString(),
            'initial_base_quantity' => '8.0000',
            'current_base_balance' => '8.0000',
        ]);

        InventoryContainer::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_id' => $activeBatch->id,
            'container_identifier' => 'ACT-BATCH #1',
            'initial_base_quantity' => '8.0000',
            'current_base_balance' => '8.0000',
            'status' => ContainerStatus::Sealed,
        ]);

        $this->assertSame('8.0000', $product->calculateAvailableUnexpiredStock());

        /** @var BatchDeductionService $batchService */
        $batchService = app(BatchDeductionService::class);

        // Deduct 4 ml -> remaining 4.0000 <= 5.0000 -> fires low_stock ONCE to Owner & HeadVet
        $batchService->deduct(
            product: $product,
            doseAmountBaseUnits: '4.0000',
            actor: $this->doctor,
            movementType: StockMovementType::DoseAdministration,
        );

        $product->refresh();
        $this->assertNotNull($product->low_stock_notified_at);

        $this->assertSame(
            1,
            $this->owner->notifications()->where('data->type', 'low_stock')->where('data->entity_id', $product->id)->count()
        );
        $this->assertSame(
            1,
            $this->headVet->notifications()->where('data->type', 'low_stock')->where('data->entity_id', $product->id)->count()
        );
        $this->assertSame(
            0,
            $this->doctor->notifications()->where('data->type', 'low_stock')->count()
        );

        Event::assertDispatched(TenantNotificationCreated::class, function (TenantNotificationCreated $event) use ($product): bool {
            return $event->tenantId === $this->alphaTenant->id
                && $event->userId === (string) $this->owner->id
                && ($event->notificationPayload['type'] ?? '') === 'low_stock'
                && ($event->notificationPayload['entity_id'] ?? '') === (string) $product->id;
        });

        // Second deduction keeping stock <= threshold -> MUST NOT spam duplicate notification
        $batchService->deduct(
            product: $product,
            doseAmountBaseUnits: '1.0000',
            actor: $this->doctor,
            movementType: StockMovementType::DoseAdministration,
        );

        $this->assertSame(
            1,
            $this->owner->notifications()->where('data->type', 'low_stock')->where('data->entity_id', $product->id)->count()
        );

        // Replenish stock above threshold (+10 ml -> 13 ml > 5 ml) -> resets low_stock_notified_at
        /** @var ReceiveStockAction $receiveAction */
        $receiveAction = app(ReceiveStockAction::class);
        $receiveAction->execute(new ReceiveStockDTO(
            productId: (string) $product->id,
            batchNumber: 'REPLENISH-01',
            containersCount: 1,
            baseQuantityPerContainer: '10.0000',
            expirationDate: now()->addDays(120)->toDateString(),
        ), $this->owner);

        $product->refresh();
        $this->assertNull($product->low_stock_notified_at);

        // Exceed remaining stock (13 ml) with allowNegativeBalance: true -> triggers negative_stock
        $batchService->deduct(
            product: $product,
            doseAmountBaseUnits: '15.0000',
            actor: $this->doctor,
            movementType: StockMovementType::DoseAdministration,
            allowNegativeBalance: true,
        );

        $this->assertSame(
            1,
            $this->owner->notifications()->where('data->type', 'negative_stock')->where('data->entity_id', $product->id)->count()
        );

        Event::assertDispatched(TenantNotificationCreated::class, function (TenantNotificationCreated $event) use ($product): bool {
            return $event->tenantId === $this->alphaTenant->id
                && $event->userId === (string) $this->headVet->id
                && ($event->notificationPayload['type'] ?? '') === 'negative_stock'
                && ($event->notificationPayload['entity_id'] ?? '') === (string) $product->id;
        });

        $tenantManager->reset();
    }

    public function test_per_product_reorder_threshold_and_inventory_deduction_service_alerts(): void
    {
        Event::fake([TenantNotificationCreated::class]);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        // Equine 500ml bottle with product-level reorder_threshold = 20.0000 (overrides clinic default 5.0000)
        $product = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Equine Phenylbutazone 100ml',
            'sku' => 'EQ-PBZ-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'is_controlled' => false,
            'reorder_threshold' => '20.0000',
            'packaging_factor' => '100.0000',
        ]);
        $this->createdProductIds[] = (string) $product->id;

        $batch = InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'EQ-B1',
            'expiration_date' => now()->addDays(90)->toDateString(),
            'initial_base_quantity' => '30.0000',
            'current_base_balance' => '30.0000',
        ]);

        InventoryContainer::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'container_identifier' => 'EQ-B1 #1',
            'initial_base_quantity' => '30.0000',
            'current_base_balance' => '30.0000',
            'status' => ContainerStatus::Sealed,
        ]);

        /** @var InventoryDeductionService $deductionService */
        $deductionService = app(InventoryDeductionService::class);
        $deductionService->deduct(
            product: $product,
            requiredQuantity: '15.0000',
            actor: $this->doctor,
            movementType: StockMovementType::Dispense,
        );

        // Remaining is 15.0000 <= 20.0000 (product threshold) even though > 5.0000 (clinic threshold)
        $product->refresh();
        $this->assertNotNull($product->low_stock_notified_at);
        $this->assertSame(
            1,
            $this->owner->notifications()->where('data->type', 'low_stock')->where('data->entity_id', $product->id)->count()
        );

        $tenantManager->reset();
    }

    public function test_case_assigned_notifications_fire_on_api_and_sync_and_skip_self_assignment(): void
    {
        Event::fake([TenantNotificationCreated::class]);

        $ownerToken = $this->owner->createToken('test', ["tenant:{$this->alphaTenant->id}"])->plainTextToken;

        // 1. Create case assigning doctor (primary) + doctorTwo (collaborator) + owner (self, should NOT notify)
        $createRes = $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->postJson('/api/v1/cases', [
                'patient_id' => $this->patient->id,
                'primary_veterinarian_id' => $this->doctor->id,
                'assigned_veterinarian_ids' => [$this->doctorTwo->id, $this->owner->id],
                'chief_complaint' => 'Acute colic assessment',
            ]);

        $createRes->assertStatus(201);
        $caseId = (string) $createRes->json('data.id');

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $this->assertSame(1, $this->doctor->notifications()->where('data->type', 'case_assigned')->where('data->entity_id', $caseId)->count());
        $this->assertSame(1, $this->doctorTwo->notifications()->where('data->type', 'case_assigned')->where('data->entity_id', $caseId)->count());
        $this->assertSame(0, $this->owner->notifications()->where('data->type', 'case_assigned')->count());

        // 2. Reassign via PUT API -> headVet becomes primary (notified), doctorTwo remains unchanged (NO duplicate)
        $tenantManager->reset();
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->putJson("/api/v1/cases/{$caseId}", [
                'primary_veterinarian_id' => $this->headVet->id,
                'assigned_veterinarian_ids' => [$this->doctorTwo->id],
                'chief_complaint' => 'Acute colic assessment',
                'case_type' => 'outpatient',
                'status' => 'open',
                'priority' => 'urgent',
            ])
            ->assertStatus(200);

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(1, $this->headVet->notifications()->where('data->type', 'case_assigned')->where('data->entity_id', $caseId)->count());
        $this->assertSame(1, $this->doctorTwo->notifications()->where('data->type', 'case_assigned')->where('data->entity_id', $caseId)->count());

        // 3. Reassign back to doctor via ProcessSyncMutationsJob
        $syncCaseId = (string) Str::uuid();
        $tenantManager->reset();

        $job = new ProcessSyncMutationsJob(
            mutations: [
                [
                    'mutation_id' => (string) Str::uuid(),
                    'entity_type' => 'case',
                    'entity_id' => $syncCaseId,
                    'action' => 'create',
                    'payload' => [
                        'id' => $syncCaseId,
                        'patient_id' => $this->patient->id,
                        'primary_veterinarian_id' => $this->doctor->id,
                        'assigned_veterinarian_ids' => [$this->headVet->id, $this->owner->id],
                        'chief_complaint' => 'Field lameness exam',
                    ],
                ],
            ],
            userId: (string) $this->owner->id,
            batchId: (string) Str::uuid(),
            tenantId: (string) $this->alphaTenant->id,
        );
        $job->handle($tenantManager);

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(1, $this->doctor->notifications()->where('data->type', 'case_assigned')->where('data->entity_id', $syncCaseId)->count());
        $this->assertSame(1, $this->headVet->notifications()->where('data->type', 'case_assigned')->where('data->entity_id', $syncCaseId)->count());
        $this->assertSame(0, $this->owner->notifications()->where('data->type', 'case_assigned')->count());

        $tenantManager->reset();
    }

    public function test_sync_mutation_rejected_notifies_submitting_user_when_modifying_signed_visit(): void
    {
        Event::fake([TenantNotificationCreated::class]);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $case = ClinicalCase::query()->create([
            'case_number' => 'CAS-LOCK-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->doctor->id,
            'case_type' => 'outpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Signed visit test',
            'admitted_at' => now(),
        ]);

        $visit = Visit::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $case->id,
            'title' => 'Locked Initial Visit',
            'visit_type' => 'checkup',
            'status' => 'completed',
            'is_signed' => true,
            'signed_at' => now(),
            'signed_by' => $this->doctor->id,
            'visit_date' => now(),
        ]);

        $mutationId = (string) Str::uuid();
        $tenantManager->reset();

        $job = new ProcessSyncMutationsJob(
            mutations: [
                [
                    'mutation_id' => $mutationId,
                    'entity_type' => 'visit',
                    'entity_id' => (string) $visit->id,
                    'action' => 'update',
                    'payload' => [
                        'id' => (string) $visit->id,
                        'case_id' => (string) $case->id,
                        'title' => 'Tampered Signed Visit Title',
                    ],
                ],
            ],
            userId: (string) $this->doctor->id,
            batchId: (string) Str::uuid(),
            tenantId: (string) $this->alphaTenant->id,
        );
        $job->handle($tenantManager);

        $results = $job->getResults();
        $this->assertSame('rejected', $results[0]['status'] ?? null);

        $tenantManager->switch($this->alphaTenant);
        $notification = $this->doctor->notifications()
            ->where('data->type', 'sync_mutation_rejected')
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame('sync_log', $notification->data['entity_type']);
        $this->assertSame($mutationId, $notification->data['entity_id']);

        Event::assertDispatched(TenantNotificationCreated::class, function (TenantNotificationCreated $event) use ($mutationId): bool {
            return $event->tenantId === $this->alphaTenant->id
                && $event->userId === (string) $this->doctor->id
                && ($event->notificationPayload['type'] ?? '') === 'sync_mutation_rejected'
                && ($event->notificationPayload['entity_id'] ?? '') === $mutationId;
        });

        $tenantManager->reset();
    }

    public function test_expiring_batches_command_notifies_once_and_respects_anti_spam(): void
    {
        Event::fake([TenantNotificationCreated::class]);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $product = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Rabies Vaccine',
            'sku' => 'RAB-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'is_controlled' => false,
            'reorder_threshold' => '5.0000',
            'packaging_factor' => '10.0000',
        ]);
        $this->createdProductIds[] = (string) $product->id;

        $expiringBatch = InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'EXP-SOON-15D',
            'expiration_date' => now()->addDays(15)->toDateString(),
            'initial_base_quantity' => '10.0000',
            'current_base_balance' => '10.0000',
        ]);

        // Should NOT notify: > 30 days
        InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'SAFE-60D',
            'expiration_date' => now()->addDays(60)->toDateString(),
            'initial_base_quantity' => '10.0000',
            'current_base_balance' => '10.0000',
        ]);

        // Should NOT notify: depleted (0 balance)
        InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'DEPLETED-5D',
            'expiration_date' => now()->addDays(5)->toDateString(),
            'initial_base_quantity' => '10.0000',
            'current_base_balance' => '0.0000',
        ]);

        $tenantManager->reset();

        $this->artisan('inventory:check-expiring-batches', ['--tenant' => $this->alphaTenant->slug])
            ->assertExitCode(0);

        $tenantManager->switch($this->alphaTenant);
        $expiringBatch->refresh();
        $this->assertNotNull($expiringBatch->expiry_notified_at);

        $this->assertSame(
            1,
            $this->owner->notifications()
                ->where('data->type', 'batch_expiring_soon')
                ->where('data->entity_id', $expiringBatch->id)
                ->count()
        );
        $this->assertSame(
            1,
            $this->headVet->notifications()
                ->where('data->type', 'batch_expiring_soon')
                ->where('data->entity_id', $expiringBatch->id)
                ->count()
        );
        $this->assertSame(
            0,
            $this->doctor->notifications()->where('data->type', 'batch_expiring_soon')->count()
        );
        $tenantManager->reset();

        // Second run must NOT create duplicate notifications
        $this->artisan('inventory:check-expiring-batches', ['--tenant' => $this->alphaTenant->slug])
            ->assertExitCode(0);

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(
            1,
            $this->owner->notifications()
                ->where('data->type', 'batch_expiring_soon')
                ->where('data->entity_id', $expiringBatch->id)
                ->count()
        );
        $tenantManager->reset();
    }

    public function test_notification_api_endpoints_and_cross_tenant_and_reverb_channel_isolation(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $n1Id = (string) Str::uuid();
        $n2Id = (string) Str::uuid();
        $docNotifId = (string) Str::uuid();

        DB::connection('tenant')->table('notifications')->insert([
            [
                'id' => $n1Id,
                'type' => 'App\\Notifications\\LowStockDetectedNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->owner->id,
                'data' => json_encode([
                    'type' => 'low_stock',
                    'title' => 'تنبيه انخفاض المخزون',
                    'body' => 'Item A low',
                    'entity_type' => 'inventory_product',
                    'entity_id' => 'prod-1',
                    'meta' => [],
                ]),
                'read_at' => null,
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
            [
                'id' => $n2Id,
                'type' => 'App\\Notifications\\CaseAssignedNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->owner->id,
                'data' => json_encode([
                    'type' => 'case_assigned',
                    'title' => 'إسناد حالة',
                    'body' => 'Case assigned',
                    'entity_type' => 'case',
                    'entity_id' => 'case-1',
                    'meta' => [],
                ]),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $docNotifId,
                'type' => 'App\\Notifications\\CaseAssignedNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->doctor->id,
                'data' => json_encode([
                    'type' => 'case_assigned',
                    'title' => 'إسناد حالة',
                    'body' => 'Doctor case',
                    'entity_type' => 'case',
                    'entity_id' => 'case-2',
                    'meta' => [],
                ]),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $tenantManager->reset();

        $ownerToken = $this->owner->createToken('test', ["tenant:{$this->alphaTenant->id}"])->plainTextToken;

        // 1. List notifications in alphavet
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->getJson('/api/v1/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 2)
            ->assertJsonCount(2, 'data');

        // 2. Owner cannot mark Doctor's notification as read (404)
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->postJson("/api/v1/notifications/{$docNotifId}/read")
            ->assertStatus(404);

        // 3. Mark one as read
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->postJson("/api/v1/notifications/{$n1Id}/read")
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1);

        // unread_only=1 returns only n2
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->getJson('/api/v1/notifications?unread_only=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $n2Id);

        // 4. Mark all as read
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->postJson('/api/v1/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0);

        // 5. Tenant DB isolation: equinecare has zero notifications from alphavet
        $tenantManager->switch($this->equineTenant);
        $this->assertSame(0, TenantDatabaseNotification::query()->count());
        $tenantManager->reset();

        // 6. Reverb PrivateChannel authorization isolation
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-reverb-key',
            'broadcasting.connections.reverb.secret' => 'test-reverb-secret',
            'broadcasting.connections.reverb.app_id' => 'test-reverb-app',
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        // Authorized own tenant + own user
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->postJson('/api/v1/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-tenant.{$this->alphaTenant->id}.user.{$this->owner->id}",
            ])
            ->assertStatus(200)
            ->assertJsonStructure(['auth']);

        // Cross-tenant channel denied (403)
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->postJson('/api/v1/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-tenant.{$this->equineTenant->id}.user.{$this->owner->id}",
            ])
            ->assertStatus(403);

        // Another user's channel inside same tenant denied (403)
        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->postJson('/api/v1/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => "private-tenant.{$this->alphaTenant->id}.user.{$this->doctor->id}",
            ])
            ->assertStatus(403);
    }

    public function test_web_portal_notification_routes_and_reverb_outage_resilience(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        // 1. Scientific notation threshold normalizes safely without ValueError
        $ownerToken = $this->owner->createToken('test', ["tenant:{$this->alphaTenant->id}"])->plainTextToken;
        $tenantManager->reset();

        $this->withHeader('X-Tenant-ID', $this->alphaTenant->slug)
            ->withToken($ownerToken)
            ->patchJson('/api/v1/clinic/settings', [
                'low_stock_threshold' => '1e-2',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.low_stock_threshold', '0.0100');

        // 2. Reverb outage resilience: DB notification persists even if broadcast throws
        $tenantManager->switch($this->alphaTenant);
        Event::listen(TenantNotificationCreated::class, function (): void {
            throw new \RuntimeException('Simulated Reverb connection refused');
        });

        app(TenantNotificationDispatcher::class)->send(
            $this->owner,
            new CaseAssignedNotification('case-resilience', 'C-999', 'Bella', 'primary')
        );

        $saved = $this->owner->notifications()
            ->where('data->entity_id', 'case-resilience')
            ->first();
        $this->assertNotNull($saved);
        $savedId = (string) $saved->id;
        $tenantManager->reset();

        // 3. Web Portal Inbox (Inertia page + JSON dropdown + read + read-all + broadcasting auth)
        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get('/portal/notifications')
            ->assertStatus(200);

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->getJson('/portal/notifications')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.id', $savedId);

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->postJson("/portal/notifications/{$savedId}/read")
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->postJson('/portal/notifications/read-all')
            ->assertStatus(200)
            ->assertJsonPath('unread_count', 0);

        // Portal broadcasting auth
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-reverb-key',
            'broadcasting.connections.reverb.secret' => 'test-reverb-secret',
            'broadcasting.connections.reverb.app_id' => 'test-reverb-app',
        ]);
        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->postJson('/portal/broadcasting/auth', [
                'socket_id' => '4321.8765',
                'channel_name' => "private-tenant.{$this->alphaTenant->id}.user.{$this->owner->id}",
            ])
            ->assertStatus(200)
            ->assertJsonStructure(['auth']);

        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->postJson('/portal/broadcasting/auth', [
                'socket_id' => '4321.8765',
                'channel_name' => "private-tenant.{$this->equineTenant->id}.user.{$this->owner->id}",
            ])
            ->assertStatus(403);
    }
}
