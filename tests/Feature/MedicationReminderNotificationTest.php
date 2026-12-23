<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Enums\MedicationFrequency;
use App\Enums\MedicationOrderStatus;
use App\Enums\ScheduledDoseStatus;
use App\Enums\StaffRole;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\ScheduledDose;
use App\Models\Tenant;
use App\Models\TenantDatabaseNotification;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Carbon\Carbon;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MedicationReminderNotificationTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private User $owner;

    private User $collaborator;

    private Client $client;

    private Patient $patient;

    private ClinicalCase $case;

    private InventoryProduct $product;

    /** @var list<string> */
    private array $createdUserIds = [];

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
        $this->collaborator = User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Dr. Collab Reminder',
            'email' => 'collab-rem-'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = (string) $this->collaborator->id;

        $this->client = Client::factory()->create();
        $this->patient = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Spirit',
        ]);

        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-REM-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Fever',
            'admitted_at' => now(),
        ]);
        $this->case->assignedVeterinarians()->attach($this->collaborator->id);

        $this->product = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Penicillin',
            'sku' => 'REM-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'is_active' => true,
        ]);

        TenantDatabaseNotification::query()->delete();
        if (DB::connection('tenant')->getSchemaBuilder()->hasTable('medication_reminder_logs')) {
            DB::connection('tenant')->table('medication_reminder_logs')->delete();
        }

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        TenantDatabaseNotification::query()->delete();
        if (DB::connection('tenant')->getSchemaBuilder()->hasTable('medication_reminder_logs')) {
            DB::connection('tenant')->table('medication_reminder_logs')->delete();
        }

        if (class_exists(ScheduledDose::class)) {
            ScheduledDose::query()->where('case_id', $this->case->id)->delete();
        }
        if (class_exists(MedicationOrder::class)) {
            MedicationOrder::withTrashed()->where('case_id', $this->case->id)->forceDelete();
        }

        ClinicalCase::withTrashed()->where('id', $this->case->id)->forceDelete();
        $this->product->delete();
        $this->patient->forceDelete();
        $this->client->forceDelete();
        User::query()->whereIn('id', $this->createdUserIds)->delete();

        $settings = app(ClinicSettings::class);
        $settings->timezone = 'UTC';
        $settings->notify_on_medication_due = true;
        $settings->medication_reminder_lead_minutes = 5;
        $settings->medication_reminder_times = ['08:00', '18:00'];
        $settings->save();

        $tenantManager->reset();

        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'X-Tenant-ID' => 'alphavet',
            'Authorization' => "Bearer {$this->token}",
        ];
    }

    public function test_clinic_settings_persists_and_validates_medication_reminder_options(): void
    {
        $resp = $this->withHeaders($this->headers())
            ->putJson('/api/v1/clinic/settings', [
                'name' => $this->alphaTenant->name,
                'timezone' => 'Africa/Cairo',
                'currency' => 'EGP',
                'weight_unit' => 'kg',
                'temperature_unit' => 'C',
                'default_locale' => 'ar',
                'notify_on_medication_due' => true,
                'medication_reminder_lead_minutes' => 10,
                'medication_reminder_times' => ['20:00', '08:00', '14:00'],
            ]);

        $resp->assertStatus(200)
            ->assertJsonPath('data.notify_on_medication_due', true)
            ->assertJsonPath('data.medication_reminder_lead_minutes', 10)
            ->assertJsonPath('data.medication_reminder_times', ['08:00', '14:00', '20:00']);

        $this->withHeaders($this->headers())
            ->patchJson('/api/v1/clinic/settings', [
                'medication_reminder_times' => ['25:99'],
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->patchJson('/api/v1/clinic/settings', [
                'medication_reminder_times' => ['08:00', '08:00'],
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->patchJson('/api/v1/clinic/settings', [
                'medication_reminder_times' => ['06:00', '08:00', '10:00', '12:00', '14:00', '16:00', '18:00'],
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->patchJson('/api/v1/clinic/settings', [
                'medication_reminder_lead_minutes' => 0,
            ])->assertStatus(422);

        $this->withHeaders($this->headers())
            ->patchJson('/api/v1/clinic/settings', [
                'medication_reminder_lead_minutes' => 180,
            ])->assertStatus(422);
    }

    public function test_send_reminders_command_sends_pre_dose_alert_once_within_lead_minutes(): void
    {
        $now = Carbon::parse('2026-12-23 14:26:00', 'UTC');
        $this->travelTo($now);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $settings = app(ClinicSettings::class);
        $settings->notify_on_medication_due = true;
        $settings->medication_reminder_lead_minutes = 5;
        $settings->medication_reminder_times = [];
        $settings->save();

        $order = MedicationOrder::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $this->product->id,
            'prescribed_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '10.0000',
            'route' => 'IM',
            'frequency' => MedicationFrequency::Every12Hours,
            'interval_hours' => 12,
            'duration_days' => 2,
            'total_doses' => 4,
            'started_at' => $now->copy()->subHours(12),
            'status' => MedicationOrderStatus::Active,
        ]);

        $dueSoonDose = ScheduledDose::query()->create([
            'id' => (string) Str::uuid(),
            'medication_order_id' => $order->id,
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $this->product->id,
            'sequence_number' => 2,
            'scheduled_at' => Carbon::parse('2026-12-23 14:30:00', 'UTC'),
            'status' => ScheduledDoseStatus::Pending,
        ]);

        $laterDose = ScheduledDose::query()->create([
            'id' => (string) Str::uuid(),
            'medication_order_id' => $order->id,
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $this->product->id,
            'sequence_number' => 3,
            'scheduled_at' => Carbon::parse('2026-12-23 16:00:00', 'UTC'),
            'status' => ScheduledDoseStatus::Pending,
        ]);

        $tenantManager->reset();

        $this->artisan('medications:send-reminders', ['--tenant' => 'alphavet'])->assertSuccessful();

        $tenantManager->switch($this->alphaTenant);

        $ownerNotifs = TenantDatabaseNotification::query()
            ->where('notifiable_id', $this->owner->id)
            ->get();
        $collabNotifs = TenantDatabaseNotification::query()
            ->where('notifiable_id', $this->collaborator->id)
            ->get();

        $this->assertCount(1, $ownerNotifs);
        $this->assertCount(1, $collabNotifs);
        $this->assertSame('medication_dose_due', $ownerNotifs->first()->data['type']);
        $this->assertArrayHasKey('ar', $ownerNotifs->first()->data['meta']['translations']);
        $this->assertArrayHasKey('en', $ownerNotifs->first()->data['meta']['translations']);

        $this->assertNotNull($dueSoonDose->fresh()->reminder_sent_at);
        $this->assertNull($laterDose->fresh()->reminder_sent_at);

        $tenantManager->reset();

        // Re-running must NOT duplicate notifications
        $this->artisan('medications:send-reminders', ['--tenant' => 'alphavet'])->assertSuccessful();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(1, TenantDatabaseNotification::query()->where('notifiable_id', $this->owner->id)->count());
        $this->assertSame(1, TenantDatabaseNotification::query()->where('notifiable_id', $this->collaborator->id)->count());
        $tenantManager->reset();
    }

    public function test_send_reminders_command_respects_disabled_toggle_and_skips_non_pending_doses(): void
    {
        $now = Carbon::parse('2026-12-23 14:26:00', 'UTC');
        $this->travelTo($now);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $settings = app(ClinicSettings::class);
        $settings->notify_on_medication_due = false;
        $settings->medication_reminder_lead_minutes = 5;
        $settings->medication_reminder_times = ['14:26'];
        $settings->save();

        $order = MedicationOrder::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $this->product->id,
            'prescribed_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '10.0000',
            'route' => 'IM',
            'frequency' => MedicationFrequency::OnceDaily,
            'interval_hours' => 24,
            'duration_days' => 2,
            'total_doses' => 2,
            'started_at' => $now->copy()->subDay(),
            'status' => MedicationOrderStatus::Active,
        ]);

        ScheduledDose::query()->create([
            'id' => (string) Str::uuid(),
            'medication_order_id' => $order->id,
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $this->product->id,
            'sequence_number' => 2,
            'scheduled_at' => Carbon::parse('2026-12-23 14:30:00', 'UTC'),
            'status' => ScheduledDoseStatus::Pending,
        ]);

        $tenantManager->reset();

        $this->artisan('medications:send-reminders', ['--tenant' => 'alphavet'])->assertSuccessful();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(0, TenantDatabaseNotification::query()->count());

        $settings->notify_on_medication_due = true;
        $settings->medication_reminder_times = [];
        $settings->save();

        ScheduledDose::query()->where('medication_order_id', $order->id)->update(['status' => ScheduledDoseStatus::Skipped->value]);
        $tenantManager->reset();

        $this->artisan('medications:send-reminders', ['--tenant' => 'alphavet'])->assertSuccessful();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(0, TenantDatabaseNotification::query()->count());
        $tenantManager->reset();
    }

    public function test_send_reminders_command_sends_shift_digest_only_when_pending_due_or_overdue_and_deduplicates(): void
    {
        // 08:00 Africa/Cairo (UTC+2) = 06:00 UTC
        $cairoMorningUtc = Carbon::parse('2026-12-23 06:00:00', 'UTC');
        $this->travelTo($cairoMorningUtc);

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $settings = app(ClinicSettings::class);
        $settings->timezone = 'Africa/Cairo';
        $settings->notify_on_medication_due = true;
        $settings->medication_reminder_lead_minutes = 5;
        $settings->medication_reminder_times = ['08:00', '20:00'];
        $settings->save();

        $order = MedicationOrder::query()->create([
            'id' => (string) Str::uuid(),
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $this->product->id,
            'prescribed_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '10.0000',
            'route' => 'IM',
            'frequency' => MedicationFrequency::OnceDaily,
            'interval_hours' => 24,
            'duration_days' => 2,
            'total_doses' => 2,
            'started_at' => $cairoMorningUtc->copy()->subDays(2),
            'status' => MedicationOrderStatus::Active,
        ]);

        // Overdue dose from earlier, reminder already sent so only digest triggers
        $dose = ScheduledDose::query()->create([
            'id' => (string) Str::uuid(),
            'medication_order_id' => $order->id,
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'product_id' => $this->product->id,
            'sequence_number' => 2,
            'scheduled_at' => $cairoMorningUtc->copy()->subHour(),
            'status' => ScheduledDoseStatus::Pending,
            'reminder_sent_at' => $cairoMorningUtc->copy()->subHour(),
        ]);
        $tenantManager->reset();

        $this->artisan('medications:send-reminders', ['--tenant' => 'alphavet'])->assertSuccessful();

        $tenantManager->switch($this->alphaTenant);
        $digestNotifs = TenantDatabaseNotification::query()
            ->where('notifiable_id', $this->owner->id)
            ->get();
        $this->assertCount(1, $digestNotifs);
        $this->assertSame('medication_shift_digest', $digestNotifs->first()->data['type']);
        $tenantManager->reset();

        // Re-run 1 minute later (08:01 Cairo): must NOT duplicate
        $this->travelTo($cairoMorningUtc->copy()->addMinute());
        $this->artisan('medications:send-reminders', ['--tenant' => 'alphavet'])->assertSuccessful();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(1, TenantDatabaseNotification::query()->where('notifiable_id', $this->owner->id)->count());

        // Mark dose administered, then travel to 20:00 Cairo (18:00 UTC) -> NO digest when nothing pending
        $dose->update(['status' => ScheduledDoseStatus::Administered->value]);
        $tenantManager->reset();

        $this->travelTo(Carbon::parse('2026-12-23 18:00:00', 'UTC'));
        $this->artisan('medications:send-reminders', ['--tenant' => 'alphavet'])->assertSuccessful();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(1, TenantDatabaseNotification::query()->where('notifiable_id', $this->owner->id)->count());
        $tenantManager->reset();
    }
}
