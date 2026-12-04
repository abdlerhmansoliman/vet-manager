<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\StaffRole;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClinicSettingsTest extends TestCase
{
    private Tenant $tenant;

    private User $owner;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::query()->where('slug', 'abdovet')->firstOrFail();
        app(TenantManager::class)->switch($this->tenant);

        $this->owner = User::query()->where('role', StaffRole::Owner->value)->first()
            ?? User::query()->create([
                'id' => (string) Str::uuid(),
                'name' => 'Clinic Owner',
                'email' => 'owner-settings-'.uniqid().'@abdovet.com',
                'password' => Hash::make('password123'),
                'role' => StaffRole::Owner,
                'is_active' => true,
            ]);

        $this->doctor = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Temp Doctor',
            'email' => 'doc-settings-'.uniqid().'@abdovet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        app(TenantManager::class)->switch($this->tenant);
        $this->doctor->delete();

        parent::tearDown();
    }

    public function test_staff_can_read_spatie_clinic_settings_via_api(): void
    {
        $token = $this->doctor->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withToken($token)
            ->getJson('/api/v1/clinic/settings')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id', 'name', 'slug', 'phone', 'email', 'address',
                    'timezone', 'currency', 'weight_unit', 'temperature_unit',
                    'default_locale', 'require_pin_to_sign', 'auto_deduct_inventory',
                    'notify_on_emergency_triage',
                ],
            ]);
    }

    public function test_non_owner_cannot_update_settings_or_upload_logo(): void
    {
        Storage::fake('s3');
        $token = $this->doctor->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withToken($token)
            ->putJson('/api/v1/clinic/settings', [
                'name' => 'Hijacked Clinic',
                'timezone' => 'UTC',
                'currency' => 'USD',
                'weight_unit' => 'kg',
                'temperature_unit' => 'C',
                'default_locale' => 'en',
            ])
            ->assertStatus(403);

        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withToken($token)
            ->post('/api/v1/clinic/logo', [
                'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            ], ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_owner_can_update_landlord_contacts_and_spatie_tenant_settings(): void
    {
        $originalName = $this->tenant->name;
        $token = $this->owner->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withToken($token)
            ->putJson('/api/v1/clinic/settings', [
                'name' => $originalName,
                'phone' => '+20 100 123 4567',
                'email' => 'contact@abdovet.com',
                'address' => 'Cairo, Egypt',
                'website' => 'https://abdovet.com',
                'license_number' => 'VET-999',
                'tax_id' => 'TAX-123',
                'timezone' => 'Africa/Cairo',
                'currency' => 'EGP',
                'weight_unit' => 'kg',
                'temperature_unit' => 'C',
                'default_locale' => 'ar',
                'require_pin_to_sign' => true,
                'default_low_stock_threshold' => 12,
                'pdf_footer_note' => 'Thank you for visiting AbdoVet.',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.phone', '+20 100 123 4567')
            ->assertJsonPath('data.timezone', 'Africa/Cairo')
            ->assertJsonPath('data.currency', 'EGP')
            ->assertJsonPath('data.require_pin_to_sign', true)
            ->assertJsonPath('data.default_low_stock_threshold', 12);

        $settings = app(ClinicSettings::class);
        $this->assertSame('Africa/Cairo', $settings->timezone);
        $this->assertTrue($settings->require_pin_to_sign);
    }

    public function test_owner_can_upload_and_delete_logo_with_accurate_storage_quota(): void
    {
        Storage::fake('s3');
        $initialUsed = (int) $this->tenant->storage_used_bytes;
        $token = $this->owner->createToken('test', ["tenant:{$this->tenant->id}"])->plainTextToken;

        $file = UploadedFile::fake()->image('clinic-logo.png', 200, 200);
        $expectedBytes = (int) $file->getSize();

        $upload = $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withToken($token)
            ->post('/api/v1/clinic/logo', ['logo' => $file], ['Accept' => 'application/json'])
            ->assertStatus(200);

        $logoPath = $upload->json('data.logo_path');
        Storage::disk('s3')->assertExists($logoPath);
        $this->assertSame($initialUsed + $expectedBytes, (int) $this->tenant->fresh()->storage_used_bytes);

        $this->withHeader('X-Tenant-ID', $this->tenant->slug)
            ->withToken($token)
            ->deleteJson('/api/v1/clinic/logo')
            ->assertStatus(200)
            ->assertJsonPath('data.logo_path', null);

        Storage::disk('s3')->assertMissing($logoPath);
        $this->assertSame($initialUsed, (int) $this->tenant->fresh()->storage_used_bytes);
    }

    public function test_owner_can_view_portal_settings_page(): void
    {
        $this->actingAs($this->owner, 'web')
            ->withSession(['active_tenant_id' => $this->tenant->id])
            ->get('/portal/settings')
            ->assertStatus(200);
    }
}
