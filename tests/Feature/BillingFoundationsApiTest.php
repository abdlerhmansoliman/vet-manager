<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingScope;
use App\Enums\DiscountType;
use App\Enums\StaffRole;
use App\Models\Discount;
use App\Models\Permission;
use App\Models\Supplier;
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

class BillingFoundationsApiTest extends TestCase
{
    private string $token;

    private Tenant $alphaTenant;

    private Tenant $equineTenant;

    private User $owner;

    /** @var list<string> */
    private array $createdSupplierIds = [];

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
        $this->equineTenant = Tenant::query()->where('slug', 'equinecare')->firstOrFail();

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

        if ($this->createdSupplierIds !== []) {
            Supplier::withTrashed()->whereIn('id', $this->createdSupplierIds)->forceDelete();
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
     * @return array<string, string>
     */
    private function authHeaders(?string $token = null, string $tenantSlug = 'alphavet'): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'X-Tenant-ID' => $tenantSlug,
            'Accept' => 'application/json',
        ];
    }

    public function test_suppliers_crud_and_search(): void
    {
        $createRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/suppliers', [
                'name' => 'Al-Noor Vet Pharma',
                'contact_person' => 'Ahmed Hassan',
                'phone' => '+201012345678',
                'email' => 'sales@alnoor.example.com',
                'address' => 'Cairo, Nasr City',
                'tax_number' => 'TAX-998877',
                'notes' => 'Primary antibiotic distributor',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.name', 'Al-Noor Vet Pharma')
            ->assertJsonPath('data.contact_person', 'Ahmed Hassan')
            ->assertJsonPath('data.tax_number', 'TAX-998877');

        $supplierId = (string) $createRes->json('data.id');
        $this->createdSupplierIds[] = $supplierId;

        $otherRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/suppliers', [
                'name' => 'Delta Medical Supplies',
                'phone' => '+201099998888',
            ]);
        $otherRes->assertStatus(201);
        $this->createdSupplierIds[] = (string) $otherRes->json('data.id');

        $listRes = $this->withHeaders($this->authHeaders())
            ->getJson('/api/v1/suppliers?search=Noor');
        $listRes->assertStatus(200);
        $names = collect($listRes->json('data'))->pluck('name')->all();
        $this->assertContains('Al-Noor Vet Pharma', $names);
        $this->assertNotContains('Delta Medical Supplies', $names);

        $showRes = $this->withHeaders($this->authHeaders())
            ->getJson("/api/v1/suppliers/{$supplierId}");
        $showRes->assertStatus(200)
            ->assertJsonPath('data.id', $supplierId);

        $updateRes = $this->withHeaders($this->authHeaders())
            ->putJson("/api/v1/suppliers/{$supplierId}", [
                'name' => 'Al-Noor Vet Pharma Updated',
                'contact_person' => 'Mahmoud Ali',
            ]);
        $updateRes->assertStatus(200)
            ->assertJsonPath('data.name', 'Al-Noor Vet Pharma Updated')
            ->assertJsonPath('data.contact_person', 'Mahmoud Ali');

        $deleteRes = $this->withHeaders($this->authHeaders())
            ->deleteJson("/api/v1/suppliers/{$supplierId}");
        $deleteRes->assertStatus(200);

        app(TenantManager::class)->switch($this->alphaTenant);
        $this->assertSoftDeleted('suppliers', ['id' => $supplierId], 'tenant');
        app(TenantManager::class)->reset();
    }

    public function test_taxes_crud_scope_filtering_and_validation(): void
    {
        $vatRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/taxes', [
                'name' => 'VAT 14%',
                'rate' => 14,
                'scope' => BillingScope::Both->value,
                'is_active' => true,
            ]);
        $vatRes->assertStatus(201)
            ->assertJsonPath('data.name', 'VAT 14%')
            ->assertJsonPath('data.scope', 'both')
            ->assertJsonPath('data.is_active', true);
        $vatId = (string) $vatRes->json('data.id');
        $this->createdTaxIds[] = $vatId;

        $salesTaxRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/taxes', [
                'name' => 'Sales Service Tax 5%',
                'rate' => 5.5,
                'scope' => BillingScope::Sales->value,
                'is_active' => true,
            ]);
        $salesTaxRes->assertStatus(201);
        $salesTaxId = (string) $salesTaxRes->json('data.id');
        $this->createdTaxIds[] = $salesTaxId;

        $purchaseTaxRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/taxes', [
                'name' => 'Purchase Inactive Tax',
                'rate' => 1,
                'scope' => BillingScope::Purchases->value,
                'is_active' => false,
            ]);
        $purchaseTaxRes->assertStatus(201);
        $purchaseTaxId = (string) $purchaseTaxRes->json('data.id');
        $this->createdTaxIds[] = $purchaseTaxId;

        // Scope = sales should return 'sales' AND 'both', NOT 'purchases'
        $salesList = $this->withHeaders($this->authHeaders())
            ->getJson('/api/v1/taxes?scope=sales&active_only=1');
        $salesList->assertStatus(200);
        $salesIds = collect($salesList->json('data'))->pluck('id')->all();
        $this->assertContains($vatId, $salesIds);
        $this->assertContains($salesTaxId, $salesIds);
        $this->assertNotContains($purchaseTaxId, $salesIds);

        // Validation: percentage rate > 100 or < 0 rejected; fixed tax > 100 allowed
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/taxes', [
                'name' => 'Invalid High Tax',
                'type' => 'percentage',
                'rate' => 120,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rate']);

        $fixedTaxRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/taxes', [
                'name' => 'Fixed Stamp Duty',
                'type' => 'fixed',
                'rate' => 250,
                'scope' => BillingScope::Purchases->value,
            ]);
        $fixedTaxRes->assertStatus(201)
            ->assertJsonPath('data.type', 'fixed')
            ->assertJsonPath('data.rate', '250.00');
        $this->createdTaxIds[] = (string) $fixedTaxRes->json('data.id');

        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/taxes', [
                'name' => 'Invalid Negative Tax',
                'rate' => -5,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['rate']);

        // Update & soft delete
        $this->withHeaders($this->authHeaders())
            ->putJson("/api/v1/taxes/{$vatId}", [
                'name' => 'VAT 15%',
                'rate' => 15,
                'scope' => BillingScope::Both->value,
                'is_active' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'VAT 15%')
            ->assertJsonPath('data.is_active', false);

        $this->withHeaders($this->authHeaders())
            ->deleteJson("/api/v1/taxes/{$vatId}")
            ->assertStatus(200);

        app(TenantManager::class)->switch($this->alphaTenant);
        $this->assertSoftDeleted('taxes', ['id' => $vatId], 'tenant');
        app(TenantManager::class)->reset();
    }

    public function test_discounts_crud_scope_filtering_and_validation(): void
    {
        $pctRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/discounts', [
                'name' => 'Farm VIP 10%',
                'type' => DiscountType::Percentage->value,
                'value' => 10,
                'scope' => BillingScope::Sales->value,
                'is_active' => true,
            ]);
        $pctRes->assertStatus(201)
            ->assertJsonPath('data.type', 'percentage')
            ->assertJsonPath('data.scope', 'sales');
        $pctId = (string) $pctRes->json('data.id');
        $this->createdDiscountIds[] = $pctId;

        $fixedRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/discounts', [
                'name' => 'Supplier Bulk Rebate 250',
                'type' => DiscountType::Fixed->value,
                'value' => 250,
                'scope' => BillingScope::Purchases->value,
                'is_active' => true,
            ]);
        $fixedRes->assertStatus(201)
            ->assertJsonPath('data.type', 'fixed')
            ->assertJsonPath('data.scope', 'purchases');
        $fixedId = (string) $fixedRes->json('data.id');
        $this->createdDiscountIds[] = $fixedId;

        $bothRes = $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/discounts', [
                'name' => 'Cash 5%',
                'type' => DiscountType::Percentage->value,
                'value' => 5,
                'scope' => BillingScope::Both->value,
                'is_active' => true,
            ]);
        $bothRes->assertStatus(201);
        $bothId = (string) $bothRes->json('data.id');
        $this->createdDiscountIds[] = $bothId;

        // Scope = purchases returns fixed (purchases) + both, NOT pct (sales)
        $purchasesList = $this->withHeaders($this->authHeaders())
            ->getJson('/api/v1/discounts?scope=purchases&active_only=1');
        $purchasesList->assertStatus(200);
        $purchaseIds = collect($purchasesList->json('data'))->pluck('id')->all();
        $this->assertContains($fixedId, $purchaseIds);
        $this->assertContains($bothId, $purchaseIds);
        $this->assertNotContains($pctId, $purchaseIds);

        // Percentage > 100 rejected, negative fixed rejected
        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/discounts', [
                'name' => 'Too High %',
                'type' => DiscountType::Percentage->value,
                'value' => 150,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['value']);

        $this->withHeaders($this->authHeaders())
            ->postJson('/api/v1/discounts', [
                'name' => 'Negative Fixed',
                'type' => DiscountType::Fixed->value,
                'value' => -10,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['value']);

        $this->withHeaders($this->authHeaders())
            ->putJson("/api/v1/discounts/{$pctId}", [
                'name' => 'Farm VIP 12%',
                'type' => DiscountType::Percentage->value,
                'value' => 12,
                'scope' => BillingScope::Both->value,
                'is_active' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Farm VIP 12%');

        $this->withHeaders($this->authHeaders())
            ->deleteJson("/api/v1/discounts/{$pctId}")
            ->assertStatus(200);

        app(TenantManager::class)->switch($this->alphaTenant);
        $this->assertSoftDeleted('discounts', ['id' => $pctId], 'tenant');
        app(TenantManager::class)->reset();
    }

    public function test_rbac_enforces_billing_manage_permission_and_tenant_isolation(): void
    {
        app(TenantManager::class)->switch($this->alphaTenant);
        $doctor = User::query()->create([
            'name' => 'Dr. Regular',
            'email' => 'dr.regular.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Doctor,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $doctor->id;

        $counter = User::query()->create([
            'name' => 'Counter Staff',
            'email' => 'counter.'.uniqid().'@alphavet.com',
            'password' => Hash::make('password123'),
            'role' => StaffRole::Counter,
            'is_active' => true,
        ]);
        $this->createdUserIds[] = $counter->id;
        app(TenantManager::class)->reset();

        $doctorToken = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => $doctor->email,
                'password' => 'password123',
            ])
            ->json('token');

        $counterToken = $this->withHeader('X-Tenant-ID', 'alphavet')
            ->postJson('/api/v1/auth/login', [
                'email' => $counter->email,
                'password' => 'password123',
            ])
            ->json('token');

        // Doctor can read (200) but cannot create (403)
        $this->withHeaders($this->authHeaders((string) $doctorToken))
            ->getJson('/api/v1/suppliers')
            ->assertStatus(200);

        $this->withHeaders($this->authHeaders((string) $doctorToken))
            ->postJson('/api/v1/suppliers', ['name' => 'Blocked Supplier'])
            ->assertStatus(403);

        $this->withHeaders($this->authHeaders((string) $doctorToken))
            ->postJson('/api/v1/taxes', ['name' => 'Blocked Tax', 'rate' => 10])
            ->assertStatus(403);

        $this->withHeaders($this->authHeaders((string) $doctorToken))
            ->postJson('/api/v1/discounts', ['name' => 'Blocked Discount', 'type' => 'percentage', 'value' => 10])
            ->assertStatus(403);

        // Counter has billing.manage by default -> can create (201)
        $this->app['auth']->forgetGuards();
        $counterSup = $this->withHeaders($this->authHeaders((string) $counterToken))
            ->postJson('/api/v1/suppliers', ['name' => 'Counter Created Supplier']);
        $counterSup->assertStatus(201);
        $supId = (string) $counterSup->json('data.id');
        $this->createdSupplierIds[] = $supId;

        // Granting billing.manage override to doctor allows writes
        app(TenantManager::class)->switch($this->alphaTenant);
        $perm = Permission::query()->where('name', 'billing.manage')->firstOrFail();
        $doctor->permissionOverrides()->attach($perm->id, ['granted' => true]);
        $doctor->flushPermissionCache();
        app(TenantManager::class)->reset();

        $this->app['auth']->forgetGuards();
        $docTax = $this->withHeaders($this->authHeaders((string) $doctorToken))
            ->postJson('/api/v1/taxes', ['name' => 'Override Tax', 'rate' => 5]);
        $docTax->assertStatus(201);
        $this->createdTaxIds[] = (string) $docTax->json('data.id');

        // Tenant isolation: equinecare cannot see alphavet supplier
        $equineToken = $this->withHeader('X-Tenant-ID', 'equinecare')
            ->postJson('/api/v1/auth/login', [
                'email' => 'sarah.connor@equinecare.com',
                'password' => 'password123',
            ])
            ->json('token');

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->authHeaders((string) $equineToken, 'equinecare'))
            ->getJson("/api/v1/suppliers/{$supId}")
            ->assertStatus(404);
    }
}
