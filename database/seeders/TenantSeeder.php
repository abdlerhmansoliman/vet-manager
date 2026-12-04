<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TenantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tenants = [
            [
                'name' => 'Alpha Pet Hospital',
                'slug' => 'alphavet',
                'database_name' => 'vet_tenant_alphavet',
                'status' => TenantStatus::Active,
                'storage_limit_bytes' => 100 * 1024 * 1024 * 1024,
                'default_plan_slug' => 'hospital',
            ],
            [
                'name' => 'Equine & Farm Ambulatory Care',
                'slug' => 'equinecare',
                'database_name' => 'vet_tenant_equinecare',
                'status' => TenantStatus::Active,
                'storage_limit_bytes' => 20 * 1024 * 1024 * 1024,
                'default_plan_slug' => 'clinic',
            ],
        ];

        foreach ($tenants as $data) {
            $planSlug = $data['default_plan_slug'];
            unset($data['default_plan_slug']);

            $tenant = Tenant::query()->firstOrCreate(
                ['slug' => $data['slug']],
                array_merge($data, ['id' => (string) Str::uuid()])
            );

            if (! $tenant->activeSubscription()->exists()) {
                $plan = Plan::query()->where('slug', $planSlug)->first();
                if ($plan) {
                    Subscription::query()->create([
                        'id' => (string) Str::uuid(),
                        'tenant_id' => $tenant->id,
                        'plan_id' => $plan->id,
                        'status' => SubscriptionStatus::Active,
                        'billing_cycle' => BillingCycle::Monthly,
                        'price_paid' => $plan->price_monthly,
                        'currency' => $plan->currency,
                        'starts_at' => now(),
                        'ends_at' => now()->addMonth(),
                    ]);
                }
            }
        }
    }
}
