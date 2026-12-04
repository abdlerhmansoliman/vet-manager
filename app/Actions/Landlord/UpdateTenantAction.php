<?php

declare(strict_types=1);

namespace App\Actions\Landlord;

use App\DTOs\Landlord\UpdateTenantDTO;
use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Support\Str;

class UpdateTenantAction
{
    public function execute(Tenant $tenant, UpdateTenantDTO $dto): Tenant
    {
        $tenant->update([
            'name' => $dto->name,
            'storage_limit_bytes' => $dto->storageLimitBytes,
        ]);

        $currentSubscription = $tenant->activeSubscription()->first();

        if (! $currentSubscription || $currentSubscription->plan_id !== $dto->plan->id) {
            $tenant->subscriptions()
                ->whereIn('status', SubscriptionStatus::usableValues())
                ->update([
                    'status' => SubscriptionStatus::Canceled,
                    'canceled_at' => now(),
                ]);

            Subscription::query()->create([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenant->id,
                'plan_id' => $dto->plan->id,
                'status' => SubscriptionStatus::Active,
                'billing_cycle' => BillingCycle::Monthly,
                'price_paid' => $dto->plan->price_monthly,
                'currency' => $dto->plan->currency,
                'starts_at' => now(),
                'ends_at' => now()->addMonth(),
            ]);
        }

        return $tenant->fresh() ?? $tenant;
    }
}
