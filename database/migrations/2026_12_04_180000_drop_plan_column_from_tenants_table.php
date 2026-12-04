<?php

declare(strict_types=1);

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::connection('landlord')->hasColumn('tenants', 'plan')) {
            $plansBySlug = Plan::query()->get()->keyBy('slug');
            $fallbackPlan = $plansBySlug->get('clinic') ?? $plansBySlug->first();

            if ($fallbackPlan) {
                foreach (Tenant::query()->get() as $tenant) {
                    $hasUsableSub = Subscription::query()
                        ->where('tenant_id', $tenant->id)
                        ->whereIn('status', SubscriptionStatus::usableValues())
                        ->exists();

                    if (! $hasUsableSub) {
                        $planSlug = (string) $tenant->getRawOriginal('plan');
                        $plan = $plansBySlug->get($planSlug) ?? $fallbackPlan;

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

            Schema::connection('landlord')->table('tenants', function (Blueprint $table): void {
                $table->dropColumn('plan');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::connection('landlord')->hasColumn('tenants', 'plan')) {
            Schema::connection('landlord')->table('tenants', function (Blueprint $table): void {
                $table->string('plan')->default('clinic')->after('status');
            });
        }
    }
};
