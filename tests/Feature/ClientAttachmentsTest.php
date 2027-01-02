<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Image;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientAttachmentsTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private string $token;

    private Client $client;

    private Client $otherClient;

    private int $originalStorageLimit;

    private int $originalStorageUsed;

    /** @var list<string> */
    private array $createdImageIds = [];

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

        app(TenantManager::class)->switch($this->tenant);

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->token = $this->owner->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $this->client = Client::factory()->create(['name' => 'Client Attachments Owner']);
        $this->otherClient = Client::factory()->create(['name' => 'Other Client']);

        app(TenantManager::class)->reset();
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->switch($this->tenant);

        if ($this->createdImageIds !== []) {
            Image::query()->whereIn('id', $this->createdImageIds)->delete();
        }

        $this->client->forceDelete();
        $this->otherClient->forceDelete();

        app(TenantManager::class)->reset();

        $this->tenant->update([
            'storage_limit_bytes' => $this->originalStorageLimit,
            'storage_used_bytes' => $this->originalStorageUsed,
        ]);

        app(TenantManager::class)->forgetCache($this->tenant);

        parent::tearDown();
    }

    public function test_api_can_upload_image_for_client(): void
    {
        $file = UploadedFile::fake()->image('national-id.jpg', 600, 400);
        $expectedSize = (int) $file->getSize();
        $initialUsed = (int) $this->tenant->fresh()->storage_used_bytes;

        $response = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/clients/{$this->client->id}/attachments", [
                'file' => $file,
                'title' => 'Owner National ID',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.title', 'Owner National ID')
            ->assertJsonPath('data.imageable_type', 'clients')
            ->assertJsonPath('data.imageable_id', $this->client->id)
            ->assertJsonPath('data.category', 'client_attachment');

        $imageId = $response->json('data.id');
        $this->createdImageIds[] = $imageId;

        app(TenantManager::class)->switch($this->tenant);
        $this->assertDatabaseHas('images', [
            'id' => $imageId,
            'imageable_type' => 'clients',
            'imageable_id' => $this->client->id,
            'category' => 'client_attachment',
            'title' => 'Owner National ID',
        ]);
        app(TenantManager::class)->reset();

        $this->assertSame($initialUsed + $expectedSize, (int) $this->tenant->fresh()->storage_used_bytes);
    }

    public function test_api_can_upload_pdf_for_client(): void
    {
        $pdf = UploadedFile::fake()->create('contract.pdf', 120, 'application/pdf');

        $response = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/clients/{$this->client->id}/attachments", [
                'file' => $pdf,
                'title' => 'Boarding Contract',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.title', 'Boarding Contract')
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.category', 'client_attachment');

        $this->createdImageIds[] = $response->json('data.id');
    }

    public function test_api_rejects_unsupported_attachment_file_type(): void
    {
        $txt = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');

        $response = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/clients/{$this->client->id}/attachments", [
                'file' => $txt,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    public function test_api_rejects_client_attachment_when_storage_quota_exceeded(): void
    {
        $this->tenant->update([
            'storage_limit_bytes' => 1000,
            'storage_used_bytes' => 995,
        ]);
        app(TenantManager::class)->forgetCache($this->tenant);

        $pdf = UploadedFile::fake()->create('large-contract.pdf', 50, 'application/pdf');

        $response = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/clients/{$this->client->id}/attachments", [
                'file' => $pdf,
                'title' => 'Over Quota PDF',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        $this->assertSame(995, (int) $this->tenant->fresh()->storage_used_bytes);
        $this->assertEmpty(Storage::disk('s3')->allFiles("media/{$this->tenant->id}/clients/{$this->client->id}"));
    }

    public function test_api_lists_and_deletes_client_attachments_with_ownership_check(): void
    {
        $uploadRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson("/api/v1/clients/{$this->client->id}/attachments", [
                'file' => UploadedFile::fake()->create('history.pdf', 40, 'application/pdf'),
                'title' => 'Medical History',
            ]);

        $uploadRes->assertStatus(201);
        $imageId = $uploadRes->json('data.id');
        $this->createdImageIds[] = $imageId;

        $listRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson("/api/v1/clients/{$this->client->id}/attachments");

        $listRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $imageId);

        // Attempting to delete via another client's URL returns 404
        $wrongClientDelete = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->deleteJson("/api/v1/clients/{$this->otherClient->id}/attachments/{$imageId}");

        $wrongClientDelete->assertStatus(404);

        // Deleting via owning client removes DB row & S3 object
        $deleteRes = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$this->token)
            ->deleteJson("/api/v1/clients/{$this->client->id}/attachments/{$imageId}");

        $deleteRes->assertStatus(200);

        app(TenantManager::class)->switch($this->tenant);
        $this->assertDatabaseMissing('images', ['id' => $imageId]);
        app(TenantManager::class)->reset();
    }

    public function test_web_portal_renders_uploads_and_deletes_client_attachments(): void
    {
        $pdf = UploadedFile::fake()->create('portal-doc.pdf', 50, 'application/pdf');

        $uploadRes = $this->actingAs($this->owner, 'web')
            ->withSession([
                'active_tenant_id' => $this->tenant->id,
                '_token' => 'test-csrf',
            ])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->post("/portal/clients/{$this->client->id}/attachments", [
                'file' => $pdf,
                'title' => 'Portal Contract PDF',
            ]);

        $uploadRes->assertSessionHasNoErrors();

        app(TenantManager::class)->switch($this->tenant);
        $image = Image::query()
            ->where('imageable_type', 'clients')
            ->where('imageable_id', $this->client->id)
            ->firstOrFail();
        $this->createdImageIds[] = $image->id;
        app(TenantManager::class)->reset();

        $showRes = $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->get("/portal/clients/{$this->client->id}");

        $showRes->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Clients/Show')
                ->has('attachments', 1)
                ->where('attachments.0.id', $image->id)
                ->where('attachments.0.title', 'Portal Contract PDF')
            );

        $deleteRes = $this->actingAs($this->owner, 'web')
            ->withSession([
                'active_tenant_id' => $this->tenant->id,
                '_token' => 'test-csrf',
            ])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->delete("/portal/clients/{$this->client->id}/attachments/{$image->id}");

        $deleteRes->assertSessionHasNoErrors();

        app(TenantManager::class)->switch($this->tenant);
        $this->assertDatabaseMissing('images', ['id' => $image->id]);
        app(TenantManager::class)->reset();
    }
}
