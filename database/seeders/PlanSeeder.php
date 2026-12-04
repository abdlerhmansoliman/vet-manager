<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PlanSeeder extends Seeder
{
    /**
     * Seed the default VetManager subscription plans.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Solo',
                'slug' => 'solo',
                'description' => 'For independent mobile and solo practitioners.',
                'price_monthly' => 29.00,
                'price_yearly' => 290.00,
                'currency' => 'USD',
                'storage_limit_bytes' => 5 * 1024 * 1024 * 1024,
                'max_staff' => 2,
                'features' => ['pdf_reports' => true, 'offline_sync' => true, 'realtime_notifications' => false],
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'name' => 'Clinic',
                'slug' => 'clinic',
                'description' => 'Full clinic EMR, inventory, and team collaboration.',
                'price_monthly' => 79.00,
                'price_yearly' => 790.00,
                'currency' => 'USD',
                'storage_limit_bytes' => 20 * 1024 * 1024 * 1024,
                'max_staff' => 15,
                'features' => ['pdf_reports' => true, 'offline_sync' => true, 'realtime_notifications' => true],
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'name' => 'Hospital',
                'slug' => 'hospital',
                'description' => 'High-capacity veterinary hospitals and multi-doctor teams.',
                'price_monthly' => 199.00,
                'price_yearly' => 1990.00,
                'currency' => 'USD',
                'storage_limit_bytes' => 100 * 1024 * 1024 * 1024,
                'max_staff' => 50,
                'features' => ['pdf_reports' => true, 'offline_sync' => true, 'realtime_notifications' => true, 'priority_support' => true],
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Custom multi-branch groups with unlimited staff and dedicated storage.',
                'price_monthly' => 499.00,
                'price_yearly' => 4990.00,
                'currency' => 'USD',
                'storage_limit_bytes' => 500 * 1024 * 1024 * 1024,
                'max_staff' => null,
                'features' => ['pdf_reports' => true, 'offline_sync' => true, 'realtime_notifications' => true, 'priority_support' => true, 'custom_branding' => true],
                'is_active' => true,
                'sort_order' => 4,
            ],
        ];

        foreach ($plans as $planData) {
            Plan::query()->firstOrCreate(
                ['slug' => $planData['slug']],
                array_merge($planData, ['id' => (string) Str::uuid()])
            );
        }
    }
}
