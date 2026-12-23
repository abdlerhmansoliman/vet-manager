<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MeasurementBaseUnit;
use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\DoseAdministration;
use App\Models\InventoryBatch;
use App\Models\InventoryProduct;
use App\Models\MedicationOrder;
use App\Models\Patient;
use App\Models\ScheduledDose;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MedicationSchedulePortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

    private Client $client;

    private Patient $patient;

    private ClinicalCase $case;

    /** @var list<string> */
    private array $createdProductIds = [];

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
            'name_or_tag' => 'Portal Mare',
        ]);
        $this->case = ClinicalCase::query()->create([
            'case_number' => 'CAS-PORTAL-MED-'.uniqid(),
            'patient_id' => $this->patient->id,
            'primary_veterinarian_id' => $this->owner->id,
            'case_type' => 'inpatient',
            'status' => 'open',
            'priority' => 'routine',
            'chief_complaint' => 'Laceration repair',
            'admitted_at' => now(),
        ]);

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        ScheduledDose::query()->where('case_id', $this->case->id)->delete();
        MedicationOrder::withTrashed()->where('case_id', $this->case->id)->forceDelete();
        DoseAdministration::query()->where('case_id', $this->case->id)->delete();
        ClinicalCase::withTrashed()->where('id', $this->case->id)->forceDelete();

        if ($this->createdProductIds !== []) {
            InventoryBatch::query()->whereIn('product_id', $this->createdProductIds)->update(['current_base_balance' => '0.0000']);
        }

        $this->patient->forceDelete();
        $this->client->forceDelete();

        $settings = app(ClinicSettings::class);
        $settings->notify_on_medication_due = true;
        $settings->medication_reminder_lead_minutes = 5;
        $settings->medication_reminder_times = ['08:00', '18:00'];
        $settings->save();

        $tenantManager->reset();

        parent::tearDown();
    }

    private function createProductWithStock(): string
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $product = InventoryProduct::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Portal Penicillin',
            'sku' => 'PMED-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'is_active' => true,
        ]);
        $this->createdProductIds[] = (string) $product->id;

        InventoryBatch::query()->create([
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'batch_number' => 'PLOT-'.uniqid(),
            'expiration_date' => '2028-12-31',
            'initial_base_quantity' => '100.0000',
            'current_base_balance' => '100.0000',
            'cost_per_base_unit' => '1.0000',
        ]);

        $tenantManager->reset();

        return (string) $product->id;
    }

    public function test_portal_case_show_renders_medication_schedule_props_and_actions_work_end_to_end(): void
    {
        $productId = $this->createProductWithStock();

        $this->actingAs($this->owner, 'web');

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->get("/portal/cases/{$this->case->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cases/Show')
                ->has('medicationOrders')
                ->has('activePatientMedications')
                ->has('products')
                ->where('canPrescribeMedication', true)
            );

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->post("/portal/cases/{$this->case->id}/medication-orders", [
                'product_id' => $productId,
                'dose_amount_base_units' => '10.0000',
                'route' => 'IM',
                'frequency' => 'q24h',
                'duration_days' => 4,
                'instructions' => 'Portal test course',
            ])->assertRedirect();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $order = MedicationOrder::query()->where('case_id', $this->case->id)->with('scheduledDoses')->firstOrFail();
        $this->assertCount(4, $order->scheduledDoses);
        $dose2 = $order->scheduledDoses[1];
        $dose3 = $order->scheduledDoses[2];
        $dose4 = $order->scheduledDoses[3];
        $tenantManager->reset();

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->post("/portal/scheduled-doses/{$dose2->id}/administer", [
                'clinical_notes' => 'Given via portal',
            ])->assertRedirect();

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->post("/portal/scheduled-doses/{$dose3->id}/skip", [
                'reason' => 'Animal resting',
            ])->assertRedirect();

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->post("/portal/medication-orders/{$order->id}/discontinue", [
                'reason' => 'Treatment complete early',
            ])->assertRedirect();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('administered', $dose2->fresh()->status->value);
        $this->assertSame('skipped', $dose3->fresh()->status->value);
        $this->assertSame('cancelled', $dose4->fresh()->status->value);
        $this->assertSame('discontinued', $order->fresh()->status->value);
        $this->assertSame('80.0000', InventoryBatch::query()->where('product_id', $productId)->firstOrFail()->current_base_balance);
        $tenantManager->reset();
    }

    public function test_portal_settings_update_persists_medication_reminder_options(): void
    {
        $this->actingAs($this->owner, 'web');

        $this->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->put('/portal/settings/clinic', [
                'name' => $this->alphaTenant->name,
                'timezone' => 'Africa/Cairo',
                'currency' => 'EGP',
                'weight_unit' => 'kg',
                'temperature_unit' => 'C',
                'default_locale' => 'ar',
                'notify_on_medication_due' => true,
                'medication_reminder_lead_minutes' => 15,
                'medication_reminder_times' => ['09:00', '21:00'],
            ])->assertRedirect();

        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);
        $settings = app(ClinicSettings::class);
        $this->assertTrue($settings->notify_on_medication_due);
        $this->assertSame(15, $settings->medication_reminder_lead_minutes);
        $this->assertSame(['09:00', '21:00'], $settings->medication_reminder_times);
        $tenantManager->reset();
    }
}
