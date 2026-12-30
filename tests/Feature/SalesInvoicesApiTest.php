<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingScope;
use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use App\Enums\DiscountType;
use App\Enums\MeasurementBaseUnit;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Enums\TaxType;
use App\Models\Client;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\Discount;
use App\Models\DoseAdministration;
use App\Models\InventoryBatch;
use App\Models\InventoryContainer;
use App\Models\InventoryMovementLedger;
use App\Models\InventoryProduct;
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
use Tests\TestCase;

class SalesInvoicesApiTest extends TestCase
{
    private string $token;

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
    private array $createdProductIds = [];

    /** @var list<string> */
    private array $createdTaxIds = [];

    /** @var list<string> */
    private array $createdDiscountIds = [];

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
            DoseAdministration::query()->whereIn('case_id', $this->createdCaseIds)->delete();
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

        if ($this->createdProductIds !== []) {
            $productsWithLedger = InventoryMovementLedger::query()
                ->whereIn('product_id', $this->createdProductIds)
                ->pluck('product_id')
                ->unique()
                ->all();
            $deletable = array_diff($this->createdProductIds, $productsWithLedger);
            if ($deletable !== []) {
                InventoryContainer::query()->whereIn('product_id', $deletable)->delete();
                InventoryBatch::query()->whereIn('product_id', $deletable)->delete();
                InventoryProduct::withTrashed()->whereIn('id', $deletable)->forceDelete();
            }
        }

        if ($this->createdTaxIds !== []) {
            Tax::withTrashed()->whereIn('id', $this->createdTaxIds)->forceDelete();
        }

        if ($this->createdDiscountIds !== []) {
            Discount::withTrashed()->whereIn('id', $this->createdDiscountIds)->forceDelete();
        }

        if ($this->createdUserIds !== []) {
            User::query()->whereIn('id', $this->createdUserIds)->forceDelete();
        }

        $tenantManager->reset();
        parent::tearDown();
    }

    /**
     * @return array{client: Client, patient: Patient, case: ClinicalCase}
     */
    private function createClinicalContext(): array
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $client = Client::factory()->create();
        $this->createdClientIds[] = $client->id;

        $patient = Patient::factory()->create(['client_id' => $client->id]);
        $this->createdPatientIds[] = $patient->id;

        $case = ClinicalCase::factory()->create([
            'patient_id' => $patient->id,
            'primary_veterinarian_id' => $this->owner->id,
        ]);
        $this->createdCaseIds[] = $case->id;

        $tenantManager->reset();

        return ['client' => $client, 'patient' => $patient, 'case' => $case];
    }

    public function test_clinic_service_supports_default_tax_id(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $tax = Tax::query()->create([
            'name' => 'Service VAT 14%',
            'type' => TaxType::Percentage,
            'rate' => '14.0000',
            'scope' => BillingScope::Sales,
            'is_active' => true,
        ]);
        $this->createdTaxIds[] = $tax->id;
        $tenantManager->reset();

        $createResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/clinic-services', [
            'name' => 'Ultrasound Scan',
            'code' => 'US-01',
            'category' => ClinicServiceCategory::Imaging->value,
            'default_price' => 300,
            'tax_id' => $tax->id,
        ]);

        $createResp->assertCreated()
            ->assertJsonPath('data.tax_id', $tax->id)
            ->assertJsonPath('data.tax_name', 'Service VAT 14%')
            ->assertJsonPath('data.tax_rate', '14.00');

        $serviceId = (string) $createResp->json('data.id');
        $this->createdServiceIds[] = $serviceId;
    }

    public function test_unbilled_cases_and_items_lifecycle_handles_doses_tasks_and_new_additions(): void
    {
        $ctx = $this->createClinicalContext();
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $vat = Tax::query()->create([
            'name' => 'Sales VAT 14%',
            'type' => TaxType::Percentage,
            'rate' => '14.0000',
            'scope' => BillingScope::Sales,
            'is_active' => true,
        ]);
        $this->createdTaxIds[] = $vat->id;

        $product = InventoryProduct::query()->create([
            'name' => 'Amoxicillin 100ml',
            'sku' => 'AMOX-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'selling_price' => '200.0000',
            'tax_id' => $vat->id,
            'reorder_threshold' => '50.0000',
        ]);
        $this->createdProductIds[] = $product->id;

        $service = ClinicService::factory()->create([
            'name' => 'Consultation',
            'default_price' => '150.00',
            'tax_id' => $vat->id,
        ]);
        $this->createdServiceIds[] = $service->id;

        $dose1 = DoseAdministration::query()->create([
            'case_id' => $ctx['case']->id,
            'patient_id' => $ctx['patient']->id,
            'product_id' => $product->id,
            'administered_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '5.0000',
            'route_administered' => 'IM',
        ]);

        $completedTask = ClinicalCareTask::query()->create([
            'case_id' => $ctx['case']->id,
            'patient_id' => $ctx['patient']->id,
            'clinic_service_id' => $service->id,
            'assigned_to_user_id' => $this->owner->id,
            'created_by_user_id' => $this->owner->id,
            'title' => 'Consultation Visit',
            'category' => ClinicServiceCategory::ClinicalCheck,
            'due_date' => now()->toDateString(),
            'unit_price' => '150.00',
            'status' => CareTaskStatus::Completed,
            'completed_at' => now(),
            'completed_by_user_id' => $this->owner->id,
        ]);

        // Pending task must NOT appear in unbilled items
        $pendingTask = ClinicalCareTask::query()->create([
            'case_id' => $ctx['case']->id,
            'patient_id' => $ctx['patient']->id,
            'clinic_service_id' => $service->id,
            'assigned_to_user_id' => $this->owner->id,
            'created_by_user_id' => $this->owner->id,
            'title' => 'Follow-up Pending',
            'category' => ClinicServiceCategory::FollowUp,
            'due_date' => now()->toDateString(),
            'unit_price' => '100.00',
            'status' => CareTaskStatus::Pending,
        ]);
        $tenantManager->reset();

        // 1. Unbilled cases queue includes this case with 2 unbilled items
        $queueResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->getJson('/api/v1/sales/unbilled-cases');

        $queueResp->assertOk();
        $caseRow = collect($queueResp->json('data'))->firstWhere('id', $ctx['case']->id);
        $this->assertNotNull($caseRow);
        $this->assertSame(2, $caseRow['unbilled_items_count']);

        // 2. Unbilled items endpoint returns dose (200/100 = 2.00 per ml) and completed task
        $itemsResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->getJson("/api/v1/sales/cases/{$ctx['case']->id}/unbilled-items");

        $itemsResp->assertOk();
        $items = collect($itemsResp->json('data'));
        $this->assertCount(2, $items);

        $doseItem = $items->firstWhere('billable_id', $dose1->id);
        $this->assertSame('administered_dose', $doseItem['item_type']);
        $this->assertSame('dose_administration', $doseItem['billable_type']);
        $this->assertSame('2.0000', $doseItem['unit_price']);
        $this->assertFalse($doseItem['deducts_inventory']);

        $taskItem = $items->firstWhere('billable_id', $completedTask->id);
        $this->assertSame('service', $taskItem['item_type']);
        $this->assertSame('care_task', $taskItem['billable_type']);
        $this->assertSame('150.0000', $taskItem['unit_price']);
        $this->assertFalse($taskItem['deducts_inventory']);
        $this->assertNull($items->firstWhere('billable_id', $pendingTask->id));

        // 3. Create Draft invoice billing both items
        $createResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'patient_id' => $ctx['patient']->id,
            'case_id' => $ctx['case']->id,
            'invoice_date' => now()->toDateString(),
            'save_and_post' => false,
            'items' => $items->all(),
        ]);

        $createResp->assertCreated();
        $invoiceId = (string) $createResp->json('data.id');
        $this->createdInvoiceIds[] = $invoiceId;

        // 4. Case disappears from unbilled-cases queue immediately
        $queueAfter = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->getJson('/api/v1/sales/unbilled-cases');
        $this->assertNull(collect($queueAfter->json('data'))->firstWhere('id', $ctx['case']->id));

        // 5. Double-billing the same dose in another invoice must fail with 422
        $dupResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'patient_id' => $ctx['patient']->id,
            'case_id' => $ctx['case']->id,
            'invoice_date' => now()->toDateString(),
            'save_and_post' => false,
            'items' => [$doseItem],
        ]);
        $dupResp->assertStatus(422);

        // 6. Add a new dose on the case -> case reappears with ONLY the new dose
        $tenantManager->switch($this->alphaTenant);
        $dose2 = DoseAdministration::query()->create([
            'case_id' => $ctx['case']->id,
            'patient_id' => $ctx['patient']->id,
            'product_id' => $product->id,
            'administered_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '10.0000',
            'route_administered' => 'IM',
        ]);
        $tenantManager->reset();

        $itemsAfterNewDose = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->getJson("/api/v1/sales/cases/{$ctx['case']->id}/unbilled-items");
        $itemsAfterNewDose->assertOk();
        $this->assertCount(1, $itemsAfterNewDose->json('data'));
        $this->assertSame($dose2->id, $itemsAfterNewDose->json('data.0.billable_id'));

        // 7. Deleting the draft invoice restores dose1 & completedTask as unbilled
        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->deleteJson("/api/v1/sales/{$invoiceId}")->assertOk();

        $restoredItems = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->getJson("/api/v1/sales/cases/{$ctx['case']->id}/unbilled-items");
        $restoredItems->assertOk();
        $this->assertCount(3, $restoredItems->json('data'));
    }

    public function test_posting_sales_invoice_deducts_only_pharmacy_products_and_records_default_paid_payment(): void
    {
        $ctx = $this->createClinicalContext();
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $product = InventoryProduct::query()->create([
            'name' => 'TakeHome Dewormer',
            'sku' => 'DEW-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Tablet,
            'packaging_factor' => '10.0000',
            'selling_price' => '50.0000',
            'reorder_threshold' => '20.0000',
        ]);
        $this->createdProductIds[] = $product->id;

        $batch = InventoryBatch::query()->create([
            'product_id' => $product->id,
            'batch_number' => 'BATCH-SALE-01',
            'expiration_date' => now()->addYear()->toDateString(),
            'received_at' => now(),
            'original_base_quantity' => '30.0000',
            'current_base_balance' => '30.0000',
            'package_buy_price' => '25.0000',
        ]);

        for ($i = 1; $i <= 3; $i++) {
            InventoryContainer::query()->create([
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'container_identifier' => "BATCH-SALE-01-#{$i}",
                'initial_base_quantity' => '10.0000',
                'current_base_balance' => '10.0000',
                'status' => 'sealed',
            ]);
        }

        $dose = DoseAdministration::query()->create([
            'case_id' => $ctx['case']->id,
            'patient_id' => $ctx['patient']->id,
            'product_id' => $product->id,
            'administered_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '2.0000',
            'route_administered' => 'PO',
        ]);
        $tenantManager->reset();

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('30.0000', $product->fresh()->calculateTotalStock());
        $tenantManager->reset();

        $resp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'patient_id' => $ctx['patient']->id,
            'case_id' => $ctx['case']->id,
            'invoice_date' => now()->toDateString(),
            'save_and_post' => true,
            'payment_mode' => 'paid',
            'initial_payment_method' => PaymentMethod::Cash->value,
            'items' => [
                [
                    'item_type' => 'administered_dose',
                    'billable_type' => 'dose_administration',
                    'billable_id' => $dose->id,
                    'product_id' => $product->id,
                    'description' => 'TakeHome Dewormer (Dose)',
                    'quantity' => 2,
                    'unit_label' => 'tablet',
                    'unit_price' => 5,
                ],
                [
                    'item_type' => 'pharmacy_product',
                    'product_id' => $product->id,
                    'description' => 'TakeHome Dewormer (Box)',
                    'quantity' => 2,
                    'unit_label' => 'box',
                    'unit_price' => 50,
                ],
            ],
        ]);

        $resp->assertCreated()
            ->assertJsonPath('data.status', 'posted')
            ->assertJsonPath('data.payment_status', 'paid')
            ->assertJsonPath('data.total_amount', '110.00')
            ->assertJsonPath('data.paid_amount', '110.00')
            ->assertJsonPath('data.remaining_amount', '0.00');

        $invoiceId = (string) $resp->json('data.id');
        $this->createdInvoiceIds[] = $invoiceId;

        // Only the 2 pharmacy boxes (2 * 10 = 20 tablets) were deducted; administered_dose did NOT deduct again
        $tenantManager->switch($this->alphaTenant);
        $this->assertSame('10.0000', $product->fresh()->calculateTotalStock());

        $payment = Payment::query()
            ->where('payable_type', 'sales_invoice')
            ->where('payable_id', $invoiceId)
            ->first();
        $this->assertNotNull($payment);
        $this->assertSame('in', $payment->direction->value);
        $this->assertSame('110.0000', $payment->amount);
        $tenantManager->reset();

        // Posted invoice cannot be updated or deleted
        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->deleteJson("/api/v1/sales/{$invoiceId}")->assertStatus(422);

        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->putJson("/api/v1/sales/{$invoiceId}", [
            'client_id' => $ctx['client']->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                [
                    'item_type' => 'service',
                    'description' => 'Try mutate',
                    'quantity' => 1,
                    'unit_price' => 10,
                ],
            ],
        ])->assertStatus(422);
    }

    public function test_insufficient_stock_blocks_posting_pharmacy_product(): void
    {
        $ctx = $this->createClinicalContext();
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $product = InventoryProduct::query()->create([
            'name' => 'Low Stock Syrup',
            'sku' => 'SYR-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'selling_price' => '80.0000',
            'reorder_threshold' => '10.0000',
        ]);
        $this->createdProductIds[] = $product->id;
        $tenantManager->reset();

        $resp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'invoice_date' => now()->toDateString(),
            'save_and_post' => true,
            'payment_mode' => 'paid',
            'items' => [
                [
                    'item_type' => 'pharmacy_product',
                    'product_id' => $product->id,
                    'description' => 'Low Stock Syrup',
                    'quantity' => 1,
                    'unit_price' => 80,
                ],
            ],
        ]);

        $resp->assertStatus(422);
    }

    public function test_partial_and_subsequent_payments_and_zero_total_invoice(): void
    {
        $ctx = $this->createClinicalContext();
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $discount = Discount::query()->create([
            'name' => '100% Charity',
            'type' => DiscountType::Percentage,
            'value' => '100.0000',
            'scope' => BillingScope::Sales,
            'is_active' => true,
        ]);
        $this->createdDiscountIds[] = $discount->id;
        $tenantManager->reset();

        // 1. Partial payment on post, then collect remaining
        $partialResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'save_and_post' => true,
            'payment_mode' => 'partial',
            'initial_payment_amount' => 40,
            'initial_payment_method' => PaymentMethod::Card->value,
            'items' => [
                [
                    'item_type' => 'service',
                    'description' => 'Surgery',
                    'quantity' => 1,
                    'unit_price' => 100,
                ],
            ],
        ]);

        $partialResp->assertCreated()
            ->assertJsonPath('data.payment_status', 'partial')
            ->assertJsonPath('data.paid_amount', '40.00')
            ->assertJsonPath('data.remaining_amount', '60.00');

        $invoiceId = (string) $partialResp->json('data.id');
        $this->createdInvoiceIds[] = $invoiceId;

        // Overpayment rejected
        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson("/api/v1/sales/{$invoiceId}/payments", [
            'amount' => 70,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::Cash->value,
        ])->assertStatus(422);

        // Pay remaining 60
        $payResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson("/api/v1/sales/{$invoiceId}/payments", [
            'amount' => 60,
            'payment_date' => now()->toDateString(),
            'payment_method' => PaymentMethod::Cash->value,
        ]);

        $payResp->assertCreated()
            ->assertJsonPath('invoice.payment_status', 'paid')
            ->assertJsonPath('invoice.paid_amount', '100.00')
            ->assertJsonPath('invoice.remaining_amount', '0.00');

        // 2. Zero-total posted invoice sets payment_status = paid without creating a 0-amount payment
        $zeroResp = $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'invoice_date' => now()->toDateString(),
            'discount_id' => $discount->id,
            'save_and_post' => true,
            'payment_mode' => 'paid',
            'items' => [
                [
                    'item_type' => 'service',
                    'description' => 'Free Checkup',
                    'quantity' => 1,
                    'unit_price' => 100,
                ],
            ],
        ]);

        $zeroResp->assertCreated()
            ->assertJsonPath('data.total_amount', '0.00')
            ->assertJsonPath('data.payment_status', 'paid');
        $zeroId = (string) $zeroResp->json('data.id');
        $this->createdInvoiceIds[] = $zeroId;

        $tenantManager->switch($this->alphaTenant);
        $this->assertSame(0, Payment::query()->where('payable_type', 'sales_invoice')->where('payable_id', $zeroId)->count());
        $tenantManager->reset();
    }

    public function test_rbac_blocks_unauthorized_doctor_and_rejects_negative_inputs(): void
    {
        $ctx = $this->createClinicalContext();
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $doctor = User::query()->create([
            'name' => 'Dr. Sales Unauthorized',
            'email' => 'doc.sales.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;
        $tenantManager->reset();

        $docLogin = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => $doctor->email,
                'password' => 'password123',
            ]);
        $docToken = (string) $docLogin->json('token');

        $this->withHeaders([
            'Authorization' => "Bearer {$docToken}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['item_type' => 'service', 'description' => 'Exam', 'quantity' => 1, 'unit_price' => 50],
            ],
        ])->assertForbidden();

        // Negative quantity / price rejected
        auth()->forgetGuards();
        $this->withHeaders([
            'Authorization' => "Bearer {$this->token}",
            'X-Tenant-ID' => 'alphavet',
        ])->postJson('/api/v1/sales', [
            'client_id' => $ctx['client']->id,
            'invoice_date' => now()->toDateString(),
            'items' => [
                ['item_type' => 'service', 'description' => 'Exam', 'quantity' => -1, 'unit_price' => -10],
            ],
        ])->assertStatus(422);
    }
}
