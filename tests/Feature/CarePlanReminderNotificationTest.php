<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use App\Models\Client;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\Patient;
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
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CarePlanReminderNotificationTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

    private Client $client;

    private Patient $patient;

    private ClinicalCase $case;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
        $this->seed(TenantStaffSeeder::class);

        $this->alphaTenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        RbacSeeder::seedTenant();

        $this->owner = User::query()->where('email', 'john.miller@alphavet.com')->firstOrFail();
        $this->client = Client::factory()->create();
        $this->patient = Patient::factory()->create([
            'client_id' => $this->client->id,
            'name_or_tag' => 'Digest Mare',
        ]);
        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-CP-REM-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Care plan digest test',
            'admitted_at' => now(),
        ]);

        if (Schema::connection('tenant')->hasTable('notifications')) {
            TenantDatabaseNotification::query()->delete();
        }
        if (Schema::connection('tenant')->hasTable('care_plan_reminder_logs')) {
            DB::connection('tenant')->table('care_plan_reminder_logs')->delete();
        }

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if (class_exists(ClinicalCareTask::class)) {
            ClinicalCareTask::withTrashed()->where('case_id', $this->case->id)->forceDelete();
        }
        if (Schema::connection('tenant')->hasTable('notifications')) {
            TenantDatabaseNotification::query()->delete();
        }
        if (Schema::connection('tenant')->hasTable('care_plan_reminder_logs')) {
            DB::connection('tenant')->table('care_plan_reminder_logs')->delete();
        }
        ClinicalCase::withTrashed()->where('id', $this->case->id)->forceDelete();

        $tenantManager->reset();
        parent::tearDown();
    }

    public function test_sends_care_plan_daily_digest_idempotently_and_respects_toggle(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        /** @var ClinicSettings $settings */
        $settings = app(ClinicSettings::class);
        $settings->timezone = 'UTC';
        $settings->notify_on_care_plan_due = true;
        $settings->medication_reminder_times = ['08:00', '18:00'];
        $settings->save();

        ClinicalCareTask::query()->create([
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'assigned_to_user_id' => $this->owner->id,
            'title' => 'Due Today Check',
            'category' => ClinicServiceCategory::ClinicalCheck,
            'due_date' => '2026-12-23',
            'status' => CareTaskStatus::Pending,
        ]);

        ClinicalCareTask::query()->create([
            'case_id' => $this->case->id,
            'patient_id' => $this->patient->id,
            'assigned_to_user_id' => $this->owner->id,
            'title' => 'Overdue Dressing',
            'category' => ClinicServiceCategory::WoundCare,
            'due_date' => '2026-12-22',
            'status' => CareTaskStatus::Pending,
        ]);

        $tenantManager->reset();

        $this->travelTo(Carbon::parse('2026-12-23 08:01:00', 'UTC'));

        $this->artisan('care-plan:send-reminders', ['--tenant' => 'alphavet'])
            ->assertExitCode(0);

        // Run a second time in the same slot window -> must NOT duplicate
        $this->artisan('care-plan:send-reminders', ['--tenant' => 'alphavet'])
            ->assertExitCode(0);

        $tenantManager->switch($this->alphaTenant);
        $notifications = TenantDatabaseNotification::query()
            ->where('notifiable_id', $this->owner->id)
            ->get();

        $this->assertCount(1, $notifications);
        $data = $notifications->first()->data;
        $this->assertSame('care_plan_daily_digest', $data['type']);
        $this->assertSame(2, $data['meta']['pending_tasks_count']);
        $this->assertSame(1, $data['meta']['overdue_tasks_count']);
        $this->assertArrayHasKey('ar', $data['meta']['translations']);
        $this->assertArrayHasKey('en', $data['meta']['translations']);

        // Disable toggle -> next slot sends 0
        $settings->notify_on_care_plan_due = false;
        $settings->save();
        $tenantManager->reset();

        $this->travelTo(Carbon::parse('2026-12-23 18:01:00', 'UTC'));
        $this->artisan('care-plan:send-reminders', ['--tenant' => 'alphavet'])
            ->assertExitCode(0);

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(1, TenantDatabaseNotification::query()->count());
        $tenantManager->reset();
    }
}
