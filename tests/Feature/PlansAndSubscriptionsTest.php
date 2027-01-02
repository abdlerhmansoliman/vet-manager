<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\LandlordUser;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Database\Seeders\LandlordUserSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PlansAndSubscriptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->seed(PlanSeeder::class);
        $this->seed(TenantSeeder::class);
    }

    public function test_plan_seeder_creates_default_plans_with_features(): void
    {
        $this->assertDatabaseHas('plans', ['slug' => 'solo'], 'landlord');
        $this->assertDatabaseHas('plans', ['slug' => 'clinic'], 'landlord');
        $this->assertDatabaseHas('plans', ['slug' => 'hospital'], 'landlord');
        $this->assertDatabaseHas('plans', ['slug' => 'enterprise'], 'landlord');

        $enterprise = Plan::query()->where('slug', 'enterprise')->firstOrFail();
        $this->assertNull($enterprise->max_staff);
        $this->assertTrue((bool) ($enterprise->features['custom_branding'] ?? false));
        $this->assertSame('500 GB', $enterprise->formattedStorageLimit());
    }

    public function test_custom_plan_can_be_created_dynamically(): void
    {
        $plan = Plan::factory()->create([
            'name' => 'Mobile Vet Pro',
            'slug' => 'mobile-vet-pro-'.uniqid(),
            'price_monthly' => 59.00,
            'price_yearly' => 590.00,
            'storage_limit_bytes' => 50 * 1024 * 1024 * 1024,
            'max_staff' => 5,
            'features' => ['gps_dispatch' => true, 'offline_sync' => true],
        ]);

        $this->assertDatabaseHas('plans', ['id' => $plan->id, 'name' => 'Mobile Vet Pro'], 'landlord');
        $this->assertSame('50 GB', $plan->formattedStorageLimit());
    }

    public function test_tenant_can_have_active_subscription_and_subscription_history(): void
    {
        $tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();
        $clinicPlan = Plan::query()->where('slug', 'clinic')->firstOrFail();
        $hospitalPlan = Plan::query()->where('slug', 'hospital')->firstOrFail();

        $tenant->subscriptions()
            ->whereIn('status', SubscriptionStatus::usableValues())
            ->update([
                'status' => SubscriptionStatus::Canceled,
                'canceled_at' => now(),
            ]);

        Subscription::factory()->create([
            'tenant_id' => $tenant->id,
            'plan_id' => $clinicPlan->id,
            'status' => SubscriptionStatus::Canceled,
            'billing_cycle' => BillingCycle::Monthly,
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->subMonth(),
            'canceled_at' => now()->subMonth(),
        ]);

        $activeSub = Subscription::factory()->create([
            'tenant_id' => $tenant->id,
            'plan_id' => $hospitalPlan->id,
            'status' => SubscriptionStatus::Active,
            'billing_cycle' => BillingCycle::Yearly,
            'price_paid' => $hospitalPlan->price_yearly,
            'starts_at' => now(),
            'ends_at' => now()->addYear(),
        ]);

        $tenant->refresh();

        $this->assertSame($activeSub->id, $tenant->activeSubscription?->id);
        $this->assertSame('hospital', $tenant->activeSubscription?->plan?->slug);
        $this->assertTrue($activeSub->isActiveOrTrialing());
    }

    public function test_expired_subscription_is_not_considered_active(): void
    {
        $plan = Plan::query()->where('slug', 'solo')->firstOrFail();
        $sub = Subscription::factory()->create([
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::Active,
            'starts_at' => now()->subMonths(2),
            'ends_at' => now()->subDay(),
        ]);

        $this->assertFalse($sub->isActiveOrTrialing());
    }

    public function test_landlord_admin_can_create_edit_and_toggle_plans_and_manage_subscriptions(): void
    {
        $this->seed(LandlordUserSeeder::class);
        $admin = LandlordUser::query()->where('email', 'admin@vetmanager.io')->firstOrFail();
        $tenant = Tenant::query()->where('slug', 'alphavet')->firstOrFail();

        $this->actingAs($admin, 'landlord')
            ->get('/central/plans')
            ->assertStatus(200);

        $slug = 'custom-tier-'.uniqid();

        $this->actingAs($admin, 'landlord')
            ->withSession(['_token' => 'test-csrf'])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->post('/central/plans', [
                'name' => 'Custom Tier',
                'slug' => $slug,
                'price_monthly' => 99,
                'price_yearly' => 990,
                'currency' => 'USD',
                'storage_limit_gb' => 40,
                'max_staff' => 25,
                'is_active' => 1,
            ])
            ->assertRedirect('/central/plans');

        $plan = Plan::query()->where('slug', $slug)->firstOrFail();
        $this->assertSame(40 * 1024 * 1024 * 1024, $plan->storage_limit_bytes);

        $this->actingAs($admin, 'landlord')
            ->withSession(['_token' => 'test-csrf'])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->patch("/central/plans/{$plan->id}/toggle")
            ->assertRedirect();

        $this->assertFalse($plan->fresh()->is_active);

        $this->actingAs($admin, 'landlord')
            ->withSession(['_token' => 'test-csrf'])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf')
            ->post("/central/tenants/{$tenant->id}/subscriptions", [
                'plan_id' => $plan->id,
                'billing_cycle' => 'yearly',
                'status' => 'active',
            ])
            ->assertRedirect();

        $tenant->refresh();
        $this->assertSame($slug, $tenant->planSlug());
        $this->assertSame($plan->storage_limit_bytes, $tenant->storage_limit_bytes);
        $this->assertSame($plan->id, $tenant->activeSubscription?->plan_id);
    }
}
