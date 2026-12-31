<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CareTaskStatus;
use App\Enums\ClinicServiceCategory;
use App\Enums\MeasurementBaseUnit;
use App\Models\Client;
use App\Models\ClinicalCareTask;
use App\Models\ClinicalCase;
use App\Models\ClinicService;
use App\Models\DoseAdministration;
use App\Models\InventoryProduct;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItemBillable;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RbacSeeder;
use Database\Seeders\TenantSeeder;
use Database\Seeders\TenantStaffSeeder;
use Tests\TestCase;

class GroupedUnbilledInvoiceItemsTest extends TestCase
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
            InventoryProduct::withTrashed()->whereIn('id', $this->createdProductIds)->forceDelete();
        }

        $tenantManager->reset();

        parent::tearDown();
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'X-Tenant-ID' => 'alphavet',
            'Accept' => 'application/json',
        ];
    }

    public function test_unbilled_items_groups_repeated_doses_and_identical_care_tasks(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $client = Client::factory()->create();
        $this->createdClientIds[] = $client->id;

        $patient = Patient::factory()->create(['client_id' => $client->id]);
        $this->createdPatientIds[] = $patient->id;

        $case = ClinicalCase::query()->create([
            'patient_id' => $patient->id,
            'case_number' => 'CAS-GRP-001',
            'chief_complaint' => 'Repeated doses & tasks grouping',
            'primary_veterinarian_id' => $this->owner->id,
            'status' => 'open',
            'triage_priority' => 'normal',
        ]);
        $this->createdCaseIds[] = $case->id;

        $productA = InventoryProduct::query()->create([
            'name' => 'Med A',
            'sku' => 'GRP-MED-A-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'selling_price' => '200.0000',
        ]);
        $this->createdProductIds[] = $productA->id;

        $productB = InventoryProduct::query()->create([
            'name' => 'Med B',
            'sku' => 'GRP-MED-B-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '50.0000',
            'selling_price' => '100.0000',
        ]);
        $this->createdProductIds[] = $productB->id;

        for ($i = 0; $i < 4; $i++) {
            DoseAdministration::query()->create([
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'product_id' => $productA->id,
                'administered_by_user_id' => $this->owner->id,
                'dose_amount_base_units' => '10.0000',
                'route_administered' => 'IV',
            ]);
        }

        DoseAdministration::query()->create([
            'case_id' => $case->id,
            'patient_id' => $patient->id,
            'product_id' => $productB->id,
            'administered_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '5.0000',
            'route_administered' => 'IM',
        ]);

        $service = ClinicService::query()->create([
            'name' => 'Follow-up Check',
            'category' => ClinicServiceCategory::ClinicalCheck,
            'default_price' => '100.00',
            'is_active' => true,
        ]);
        $this->createdServiceIds[] = $service->id;

        for ($i = 0; $i < 2; $i++) {
            ClinicalCareTask::query()->create([
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'clinic_service_id' => $service->id,
                'assigned_to_user_id' => $this->owner->id,
                'created_by_user_id' => $this->owner->id,
                'title' => 'Follow-up Check',
                'due_date' => '2026-12-30',
                'unit_price' => '100.00',
                'status' => CareTaskStatus::Completed,
                'completed_at' => now(),
                'completed_by_user_id' => $this->owner->id,
            ]);
        }

        ClinicalCareTask::query()->create([
            'case_id' => $case->id,
            'patient_id' => $patient->id,
            'clinic_service_id' => $service->id,
            'assigned_to_user_id' => $this->owner->id,
            'created_by_user_id' => $this->owner->id,
            'title' => 'Follow-up Check',
            'due_date' => '2026-12-30',
            'unit_price' => '150.00',
            'status' => CareTaskStatus::Completed,
            'completed_at' => now(),
            'completed_by_user_id' => $this->owner->id,
        ]);

        $tenantManager->reset();

        $response = $this->withHeaders($this->headers())
            ->getJson("/api/v1/sales/cases/{$case->id}/unbilled-items");

        $response->assertStatus(200)
            ->assertJsonCount(4, 'data');

        $items = collect($response->json('data'));

        $medA = $items->firstWhere('product_id', $productA->id);
        $this->assertNotNull($medA);
        $this->assertSame('40.0000', $medA['quantity']);
        $this->assertSame(4, $medA['grouped_count']);
        $this->assertCount(4, $medA['billable_ids']);
        $this->assertSame('Med A (4 doses)', $medA['description']);

        $medB = $items->firstWhere('product_id', $productB->id);
        $this->assertNotNull($medB);
        $this->assertSame('5.0000', $medB['quantity']);
        $this->assertSame(1, $medB['grouped_count']);
        $this->assertCount(1, $medB['billable_ids']);
        $this->assertSame('Med B', $medB['description']);

        $taskGroup100 = $items->first(fn (array $item): bool => $item['billable_type'] === 'care_task' && $item['unit_price'] === '100.0000');
        $this->assertNotNull($taskGroup100);
        $this->assertSame('2.0000', $taskGroup100['quantity']);
        $this->assertSame(2, $taskGroup100['grouped_count']);
        $this->assertCount(2, $taskGroup100['billable_ids']);

        $taskSingle150 = $items->first(fn (array $item): bool => $item['billable_type'] === 'care_task' && $item['unit_price'] === '150.0000');
        $this->assertNotNull($taskSingle150);
        $this->assertSame('1.0000', $taskSingle150['quantity']);
        $this->assertSame(1, $taskSingle150['grouped_count']);
        $this->assertCount(1, $taskSingle150['billable_ids']);

        $casesResp = $this->withHeaders($this->headers())
            ->getJson('/api/v1/sales/unbilled-cases');

        $casesResp->assertStatus(200);
        $this->assertTrue(
            collect($casesResp->json('data'))->contains('id', $case->id),
        );
    }

    public function test_creating_invoice_with_grouped_billables_prevents_double_billing_and_supports_draft_delete_and_incremental_billing(): void
    {
        $tenantManager = app(TenantManager::class);
        $tenantManager->switch($this->alphaTenant);

        $client = Client::factory()->create();
        $this->createdClientIds[] = $client->id;

        $patient = Patient::factory()->create(['client_id' => $client->id]);
        $this->createdPatientIds[] = $patient->id;

        $case = ClinicalCase::query()->create([
            'patient_id' => $patient->id,
            'case_number' => 'CAS-GRP-002',
            'chief_complaint' => 'Double billing guard & incremental',
            'primary_veterinarian_id' => $this->owner->id,
            'status' => 'open',
            'triage_priority' => 'normal',
        ]);
        $this->createdCaseIds[] = $case->id;

        $product = InventoryProduct::query()->create([
            'name' => 'Med Guard',
            'sku' => 'GRP-MED-G-'.uniqid(),
            'base_unit' => MeasurementBaseUnit::Ml,
            'packaging_factor' => '100.0000',
            'selling_price' => '200.0000',
        ]);
        $this->createdProductIds[] = $product->id;

        $doseIds = [];
        for ($i = 0; $i < 4; $i++) {
            $dose = DoseAdministration::query()->create([
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'product_id' => $product->id,
                'administered_by_user_id' => $this->owner->id,
                'dose_amount_base_units' => '10.0000',
                'route_administered' => 'IV',
            ]);
            $doseIds[] = $dose->id;
        }

        $service = ClinicService::query()->create([
            'name' => 'Care Check',
            'category' => ClinicServiceCategory::ClinicalCheck,
            'default_price' => '100.00',
            'is_active' => true,
        ]);
        $this->createdServiceIds[] = $service->id;

        $taskIds = [];
        for ($i = 0; $i < 2; $i++) {
            $task = ClinicalCareTask::query()->create([
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'clinic_service_id' => $service->id,
                'assigned_to_user_id' => $this->owner->id,
                'created_by_user_id' => $this->owner->id,
                'title' => 'Care Check',
                'due_date' => '2026-12-30',
                'unit_price' => '100.00',
                'status' => CareTaskStatus::Completed,
                'completed_at' => now(),
                'completed_by_user_id' => $this->owner->id,
            ]);
            $taskIds[] = $task->id;
        }

        $tenantManager->reset();

        $unbilledResp = $this->withHeaders($this->headers())
            ->getJson("/api/v1/sales/cases/{$case->id}/unbilled-items");
        $unbilledResp->assertStatus(200)->assertJsonCount(2, 'data');
        $groupedItems = $unbilledResp->json('data');

        $createDraftResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => 'clinical',
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'client_id' => $client->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => false,
                'items' => $groupedItems,
            ]);

        $createDraftResp->assertStatus(201);
        $draftId = (string) $createDraftResp->json('data.id');
        $this->createdInvoiceIds[] = $draftId;

        $tenantManager->switch($this->alphaTenant);
        $itemIds = SalesInvoice::query()->findOrFail($draftId)->items()->pluck('id');
        $this->assertSame(6, SalesInvoiceItemBillable::query()->whereIn('sales_invoice_item_id', $itemIds)->count());
        $tenantManager->reset();

        $this->withHeaders($this->headers())
            ->getJson("/api/v1/sales/cases/{$case->id}/unbilled-items")
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $casesAfterDraft = $this->withHeaders($this->headers())
            ->getJson('/api/v1/sales/unbilled-cases');
        $this->assertFalse(
            collect($casesAfterDraft->json('data'))->contains('id', $case->id),
        );

        // Attempting to re-bill a single dose from the grouped invoice must fail with 422
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => 'clinical',
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'client_id' => $client->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => false,
                'items' => [
                    [
                        'line_type' => 'administered_dose',
                        'billable_type' => 'dose_administration',
                        'billable_id' => $doseIds[1],
                        'product_id' => $product->id,
                        'description' => 'Med Guard',
                        'quantity' => 10,
                        'unit_price' => 2,
                    ],
                ],
            ])
            ->assertStatus(422);

        // Attempting to re-bill a single care task from the grouped invoice must fail with 422
        $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => 'clinical',
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'client_id' => $client->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => false,
                'items' => [
                    [
                        'line_type' => 'service',
                        'billable_type' => 'care_task',
                        'billable_id' => $taskIds[1],
                        'clinic_service_id' => $service->id,
                        'description' => 'Care Check',
                        'quantity' => 1,
                        'unit_price' => 100,
                    ],
                ],
            ])
            ->assertStatus(422);

        // Deleting the draft frees all 4 doses and 2 tasks
        $this->withHeaders($this->headers())
            ->deleteJson("/api/v1/sales/{$draftId}")
            ->assertStatus(200);

        $this->withHeaders($this->headers())
            ->getJson("/api/v1/sales/cases/{$case->id}/unbilled-items")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        // Re-create & post invoice, then add a 5th dose -> only 5th dose appears unbilled
        $postResp = $this->withHeaders($this->headers())
            ->postJson('/api/v1/sales', [
                'sale_type' => 'clinical',
                'case_id' => $case->id,
                'patient_id' => $patient->id,
                'client_id' => $client->id,
                'invoice_date' => '2026-12-30',
                'save_and_post' => true,
                'items' => $groupedItems,
            ]);

        $postResp->assertStatus(201);
        $this->createdInvoiceIds[] = (string) $postResp->json('data.id');

        $tenantManager->switch($this->alphaTenant);
        $fifthDose = DoseAdministration::query()->create([
            'case_id' => $case->id,
            'patient_id' => $patient->id,
            'product_id' => $product->id,
            'administered_by_user_id' => $this->owner->id,
            'dose_amount_base_units' => '10.0000',
            'route_administered' => 'IV',
        ]);
        $tenantManager->reset();

        $incrementalResp = $this->withHeaders($this->headers())
            ->getJson("/api/v1/sales/cases/{$case->id}/unbilled-items");

        $incrementalResp->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.quantity', '10.0000')
            ->assertJsonPath('data.0.grouped_count', 1)
            ->assertJsonPath('data.0.billable_ids', [$fifthDose->id]);
    }
}
