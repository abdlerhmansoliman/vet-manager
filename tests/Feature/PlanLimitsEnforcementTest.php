<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\StaffRole;
use App\Enums\SubscriptionStatus;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\Image;
use App\Models\Patient;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Visit;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlanLimitsEnforcementTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private User $secondVet;

    private string $token;

    private ClinicalCase $case;

    private Visit $visit;

    private int $originalStorageLimit;

    private int $originalStorageUsed;

    private ?string $originalPlanId = null;

    /** @var list<string> */
    private array $createdUserIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Storage::fake('s3');

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $this->originalStorageLimit = (int) $this->tenant->storage_limit_bytes;
        $this->originalStorageUsed = (int) $this->tenant->storage_used_bytes;
        $this->originalPlanId = $this->tenant->activeSubscription()->value('plan_id');

        app(TenantManager::class)->switch($this->tenant);

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->secondVet = User::query()->where('email', 'sarah.connor@vetservices.com')->firstOrFail();
        $this->token = $this->owner->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $client = Client::factory()->create();
        $patient = Patient::factory()->create([
            'client_id' => $client->id,
            'name_or_tag' => 'Limit Test Horse',
        ]);

        $this->case = ClinicalCase::query()->create([
            'id' => (string) Str::uuid(),
            'case_number' => 'CAS-LIMIT-'.strtoupper(Str::random(6)),
            'patient_id' => $patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'outpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Plan limit verification',
            'admitted_at' => now(),
        ]);

        $this->visit = Visit::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'title' => 'Plan Limit Visit',
            'visit_type' => 'outpatient',
            'status' => 'open',
            'visit_date' => now(),
        ]);

        app(TenantManager::class)->reset();
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->switch($this->tenant);

        if ($this->createdUserIds !== []) {
            User::query()->whereIn('id', $this->createdUserIds)->delete();
        }

        $this->secondVet->update(['is_active' => true]);

        app(TenantManager::class)->reset();

        if ($this->originalPlanId !== null) {
            $this->assignPlan($this->originalPlanId);
        }

        $this->tenant->update([
            'storage_limit_bytes' => $this->originalStorageLimit,
            'storage_used_bytes' => $this->originalStorageUsed,
        ]);

        app(TenantManager::class)->forgetCache($this->tenant);

        parent::tearDown();
    }

    private function assignPlan(string $planId): void
    {
        $plan = Plan::query()->findOrFail($planId);

        $this->tenant->subscriptions()
            ->whereIn('status', SubscriptionStatus::usableValues())
            ->update([
                'status' => SubscriptionStatus::Canceled,
                'canceled_at' => now(),
            ]);

        Subscription::query()->create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $this->tenant->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'billing_cycle' => BillingCycle::Monthly,
            'price_paid' => $plan->price_monthly,
            'currency' => $plan->currency,
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
        ]);

        app(TenantManager::class)->forgetCache($this->tenant);
    }

    private function assignPlanBySlug(string $slug): void
    {
        $plan = Plan::query()->where('slug', $slug)->firstOrFail();
        $this->assignPlan($plan->id);
    }

    public function test_solo_plan_blocks_creating_third_staff_member_via_api(): void
    {
        $this->assignPlanBySlug('solo'); // max_staff = 2, seeded tenant already has 2 active staff

        $email = 'third-vet-'.uniqid().'@alphavet.com';

        $response = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/v1/staff', [
                'name' => 'Dr. Third Vet',
                'email' => $email,
                'password' => 'password123',
                'role' => StaffRole::Doctor->value,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['staff']);

        app(TenantManager::class)->switch($this->tenant);
        $this->assertDatabaseMissing('users', ['email' => $email], 'tenant');
        app(TenantManager::class)->reset();
    }

    public function test_solo_plan_blocks_creating_third_staff_member_via_web_portal(): void
    {
        $this->assignPlanBySlug('solo');

        $email = 'portal-third-vet-'.uniqid().'@alphavet.com';

        $response = $this->actingAs($this->owner, 'web')
            ->withSession([
                'active_tenant_id' => $this->tenant->id,
                '_token' => 'test-csrf',
            ])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->post('/portal/staff', [
                'name' => 'Dr. Portal Third',
                'email' => $email,
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => StaffRole::Doctor->value,
            ]);

        $response->assertSessionHasErrors(['staff']);

        app(TenantManager::class)->switch($this->tenant);
        $this->assertDatabaseMissing('users', ['email' => $email], 'tenant');
        app(TenantManager::class)->reset();
    }

    public function test_deactivating_staff_frees_seat_and_blocks_reactivating_when_at_cap(): void
    {
        app(TenantManager::class)->switch($this->tenant);
        $currentActiveCount = User::query()->where('is_active', true)->count();
        app(TenantManager::class)->reset();

        $cappedPlan = Plan::factory()->create([
            'slug' => 'capped-'.uniqid(),
            'max_staff' => $currentActiveCount,
        ]);
        $this->assignPlan($cappedPlan->id);

        // Deactivate second vet -> active count becomes ($currentActiveCount - 1)
        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->patchJson("/api/v1/staff/{$this->secondVet->id}/status", [
                'is_active' => false,
            ])
            ->assertStatus(200);

        // Now adding a new staff member succeeds (active count returns to $currentActiveCount)
        $replacementEmail = 'replacement-'.uniqid().'@alphavet.com';
        $createResponse = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/v1/staff', [
                'name' => 'Dr. Replacement',
                'email' => $replacementEmail,
                'password' => 'password123',
                'role' => StaffRole::Doctor->value,
            ]);

        $createResponse->assertStatus(201);
        $this->createdUserIds[] = $createResponse->json('data.id');

        // Re-activating the deactivated vet while at cap is rejected with 422
        $reactivateResponse = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->patchJson("/api/v1/staff/{$this->secondVet->id}/status", [
                'is_active' => true,
            ]);

        $reactivateResponse->assertStatus(422)
            ->assertJsonValidationErrors(['user']);
    }

    public function test_enterprise_plan_allows_adding_staff_without_cap(): void
    {
        $this->assignPlanBySlug('enterprise'); // max_staff = null

        $email = 'enterprise-vet-'.uniqid().'@alphavet.com';

        $response = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson('/api/v1/staff', [
                'name' => 'Dr. Enterprise Vet',
                'email' => $email,
                'password' => 'password123',
                'role' => StaffRole::Doctor->value,
            ]);

        $response->assertStatus(201);
        $this->createdUserIds[] = $response->json('data.id');
    }

    public function test_direct_uploads_reject_when_storage_quota_exceeded(): void
    {
        $file = UploadedFile::fake()->image('large-xray.jpg', 400, 400);
        $fileSize = (int) $file->getSize();
        $this->assertGreaterThan(10, $fileSize);

        // Set limit so only 5 bytes remain
        $this->tenant->update([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 995,
        ]);
        app(TenantManager::class)->forgetCache($this->tenant);

        // API Visit upload
        $visitApiRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/visits/{$this->visit->id}/images", [
                'file' => $file,
                'title' => 'Over Quota Visit Image',
            ]);

        $visitApiRes->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // API Case upload
        $caseApiRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/cases/{$this->case->id}/images", [
                'file' => UploadedFile::fake()->image('case-xray.jpg', 400, 400),
                'title' => 'Over Quota Case Image',
            ]);

        $caseApiRes->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // Web Portal Visit media upload
        $portalRes = $this->actingAs($this->owner, 'web')
            ->withSession([
                'active_tenant_id' => $this->tenant->id,
                '_token' => 'test-csrf',
            ])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->post("/portal/visits/{$this->visit->id}/media", [
                'image' => UploadedFile::fake()->image('portal-xray.jpg', 400, 400),
                'title' => 'Portal Over Quota',
            ]);

        $portalRes->assertSessionHasErrors(['image']);

        $this->assertSame(995, (int) $this->tenant->fresh()->storage_used_bytes);
        $this->assertEmpty(Storage::disk('s3')->allFiles("media/{$this->tenant->id}"));
    }

    public function test_presigned_upload_url_rejects_when_file_size_exceeds_remaining_quota(): void
    {
        $this->tenant->update([
            'storage_limit_bytes' => 5000,
            'storage_used_bytes' => 4500,
        ]);
        app(TenantManager::class)->forgetCache($this->tenant);

        // Requesting 1000 bytes when only 500 remain -> 422
        $res = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/cases/{$this->case->id}/media/presigned-url", [
                'filename' => 'radiograph.webp',
                'content_type' => 'image/webp',
                'visit_id' => $this->visit->id,
                'file_size_bytes' => 1000,
            ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['file_size_bytes']);

        // Storage completely full without file_size_bytes -> 422
        $this->tenant->update([
            'storage_limit_bytes' => 5000,
            'storage_used_bytes' => 5000,
        ]);
        app(TenantManager::class)->forgetCache($this->tenant);

        $fullRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/cases/{$this->case->id}/media/presigned-url", [
                'filename' => 'radiograph.webp',
                'content_type' => 'image/webp',
                'visit_id' => $this->visit->id,
            ]);

        $fullRes->assertStatus(422)
            ->assertJsonValidationErrors(['file_size_bytes']);
    }

    public function test_confirm_upload_rejects_and_cleans_up_s3_object_when_quota_exceeded(): void
    {
        $this->tenant->update([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 995,
        ]);
        app(TenantManager::class)->forgetCache($this->tenant);

        $s3Key = "media/{$this->tenant->id}/cases/{$this->case->id}/visits/{$this->visit->id}/oversized.webp";
        Storage::disk('s3')->put($s3Key, str_repeat('A', 200));
        $fileUrl = 'http://10.0.3.2:9000/vet-media/'.$s3Key;

        $res = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/cases/{$this->case->id}/media/confirm", [
                'file_url' => $fileUrl,
                'visit_id' => $this->visit->id,
                'title' => 'Over Quota Direct Upload',
                'mime_type' => 'image/webp',
            ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['file_url']);

        $this->assertFalse(Storage::disk('s3')->exists($s3Key));
        $this->assertSame(995, (int) $this->tenant->fresh()->storage_used_bytes);
    }

    public function test_deleting_image_frees_storage_and_invalidates_cache_for_next_upload(): void
    {
        $file = UploadedFile::fake()->image('first.jpg', 200, 200);
        $fileSize = (int) $file->getSize();

        // Warm up cached tenant via an initial request with exact room for 1 image
        $this->tenant->update([
            'storage_limit_bytes' => $fileSize,
            'storage_used_bytes' => 0,
        ]);
        app(TenantManager::class)->forgetCache($this->tenant);

        $upload1 = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/visits/{$this->visit->id}/images", [
                'file' => $file,
                'title' => 'First Image',
            ]);

        $upload1->assertStatus(201);
        $imageId = $upload1->json('data.id');
        $this->assertSame($fileSize, (int) $this->tenant->fresh()->storage_used_bytes);

        // Second upload of same size must fail (quota full)
        $upload2Fail = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/visits/{$this->visit->id}/images", [
                'file' => UploadedFile::fake()->image('second.jpg', 200, 200),
                'title' => 'Second Image',
            ]);

        $upload2Fail->assertStatus(422);

        // Delete first image -> frees space & invalidates cache
        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->deleteJson("/api/v1/images/{$imageId}")
            ->assertStatus(200);

        $this->assertSame(0, (int) $this->tenant->fresh()->storage_used_bytes);

        // Subsequent upload within freed quota succeeds
        $upload2Success = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/visits/{$this->visit->id}/images", [
                'file' => UploadedFile::fake()->image('replacement.jpg', 200, 200),
                'title' => 'Replacement Image',
            ]);

        $upload2Success->assertStatus(201);
    }

    public function test_progress_note_with_images_exceeding_quota_returns_422(): void
    {
        $this->tenant->update([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 800,
        ]);
        app(TenantManager::class)->forgetCache($this->tenant);

        $response = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/cases/{$this->case->id}/progress-notes", [
                'subjective_notes' => 'Follow up check',
                'images' => [
                    [
                        'url' => "https://example.com/media/{$this->tenant->id}/cases/{$this->case->id}/note-img.jpg",
                        'title' => 'Progress X-Ray',
                        'mime_type' => 'image/jpeg',
                        'file_size_bytes' => 500,
                    ],
                ],
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['images']);

        $this->assertSame(800, (int) $this->tenant->fresh()->storage_used_bytes);
    }
}
