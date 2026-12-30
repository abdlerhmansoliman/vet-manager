<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingScope;
use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Enums\TaxType;
use App\Models\Client;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalesInvoicesPortalTest extends TestCase
{
    private Tenant $alphaTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdInvoiceIds = [];

    /** @var list<string> */
    private array $createdCaseIds = [];

    /** @var list<string> */
    private array $createdPatientIds = [];

    /** @var list<string> */
    private array $createdClientIds = [];

    /** @var list<string> */
    private array $createdServiceIds = [];

    /** @var list<string> */
    private array $createdTaxIds = [];

    /** @var list<string> */
    private array $createdUserIds = [];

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

        $tenantManager->reset();
    }

    protected function tearDown(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        if ($this->createdInvoiceIds !== []) {
            Payment::query()
                ->where('payable_type', 'sales_invoice')
                ->whereIn('payable_id', $this->createdInvoiceIds)
                ->delete();
            SalesInvoice::withTrashed()->whereIn('id', $this->createdInvoiceIds)->forceDelete();
        }
        if ($this->createdCaseIds !== []) {
            ClinicalCareTask::withTrashed()->whereIn('case_id', $this->createdCaseIds)->forceDelete();
            ClinicalCase::withTrashed()->whereIn('id', $this->createdCaseIds)->forceDelete();
        }
        if ($this->createdPatientIds !== []) {
            Patient::withTrashed()->whereIn('id', $this->createdPatientIds)->forceDelete();
        }
        if ($this->createdClientIds !== []) {
            Client::withTrashed()->whereIn('id', $this->createdClientIds)->forceDelete();
        }
        if ($this->createdServiceIds !== []) {
            ClinicService::withTrashed()->whereIn('id', $this->createdServiceIds)->forceDelete();
        }
        if ($this->createdTaxIds !== []) {
            Tax::withTrashed()->whereIn('id', $this->createdTaxIds)->forceDelete();
        }
        if ($this->createdUserIds !== []) {
            User::query()->whereIn('id', $this->createdUserIds)->forceDelete();
        }

        $tenantManager->reset();
        parent::tearDown();
    }

    public function test_sales_portal_pages_and_case_billing_flow(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $tax = Tax::query()->create([
            'name' => 'Portal Sales Tax 10%',
            'type' => TaxType::Percentage,
            'rate' => '10.0000',
            'scope' => BillingScope::Sales,
            'is_active' => true,
        ]);
        $this->createdTaxIds[] = $tax->id;

        $service = ClinicService::factory()->create([
            'name' => 'Portal Checkup',
            'category' => ClinicServiceCategory::ClinicalCheck,
            'default_price' => '200.00',
            'tax_id' => $tax->id,
        ]);
        $this->createdServiceIds[] = $service->id;

        $client = Client::factory()->create();
        $this->createdClientIds[] = $client->id;
        $patient = Patient::factory()->create(['client_id' => $client->id]);
        $this->createdPatientIds[] = $patient->id;
        $case = ClinicalCase::factory()->create([
            'patient_id' => $patient->id,
            'primary_veterinarian_id' => $this->owner->id,
        ]);
        $this->createdCaseIds[] = $case->id;

        $task = ClinicalCareTask::query()->create([
            'case_id' => $case->id,
            'patient_id' => $patient->id,
            'clinic_service_id' => $service->id,
            'assigned_to_user_id' => $this->owner->id,
            'created_by_user_id' => $this->owner->id,
            'title' => 'Portal Checkup',
            'category' => ClinicServiceCategory::ClinicalCheck,
            'due_date' => now()->toDateString(),
            'unit_price' => '200.00',
            'status' => CareTaskStatus::Completed,
            'completed_at' => now(),
            'completed_by_user_id' => $this->owner->id,
        ]);
        $tenantManager->reset();

        $session = ['active_tenant_id' => $this->alphaTenant->id];

        // 1. Index page renders Sales/Index with unbilledCases
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/sales')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/Index')
                ->has('invoices')
                ->has('unbilledCases')
                ->has('stats')
            );

        // 2. Case detail page includes unbilledItemsCount = 1
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/cases/{$case->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cases/Show')
                ->where('unbilledItemsCount', 1)
                ->has('salesInvoices')
            );

        // 3. Create page with ?case_id= pre-populates unbilled items
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/sales/create?case_id={$case->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/Create')
                ->where('selectedCaseId', $case->id)
                ->has('initialItems', 1)
            );

        // 4. Store & Post with partial payment via Portal
        $storeResp = $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->post('/portal/sales', [
                'client_id' => $client->id,
                'patient_id' => $patient->id,
                'case_id' => $case->id,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(7)->toDateString(),
                'save_and_post' => true,
                'payment_mode' => 'partial',
                'initial_payment_amount' => 100,
                'initial_payment_method' => PaymentMethod::Cash->value,
                'items' => [
                    [
                        'item_type' => 'service',
                        'billable_type' => 'care_task',
                        'billable_id' => $task->id,
                        'clinic_service_id' => $service->id,
                        'description' => 'Portal Checkup',
                        'quantity' => 1,
                        'unit_label' => 'service',
                        'unit_price' => 200,
                        'tax_id' => $tax->id,
                    ],
                ],
            ]);

        $storeResp->assertRedirect();
        $tenantManager->switch($this->alphaTenant);
        $invoice = SalesInvoice::query()->where('case_id', $case->id)->latest('created_at')->firstOrFail();
        $this->createdInvoiceIds[] = $invoice->id;
        $this->assertSame('posted', $invoice->status->value);
        $this->assertSame('220.0000', $invoice->total_amount);
        $this->assertSame('100.0000', $invoice->paid_amount);
        $tenantManager->reset();

        // 5. Show page renders
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get("/portal/sales/{$invoice->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Sales/Show')
                ->where('invoice.id', $invoice->id)
            );

        // 6. Services page accepts tax_id
        $this->actingAs($this->owner, 'web')
            ->withSession($session)
            ->get('/portal/services')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Services/Index')
                ->has('taxes')
            );
    }

    public function test_unauthorized_staff_gets_403_on_sales_write(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $doctor = User::query()->create([
            'name' => 'Dr. Portal NoBilling',
            'email' => 'doc.portal.sales.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;

        $client = Client::factory()->create();
        $this->createdClientIds[] = $client->id;
        $tenantManager->reset();

        $this->actingAs($doctor, 'web')
            ->withSession(['active_tenant_id' => $this->alphaTenant->id])
            ->post('/portal/sales', [
                'client_id' => $client->id,
                'invoice_date' => now()->toDateString(),
                'items' => [
                    ['item_type' => 'service', 'description' => 'Test', 'quantity' => 1, 'unit_price' => 50],
                ],
            ])
            ->assertForbidden();
    }
}
