<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    public function store(Tenant $tenant, Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'uuid', Rule::exists('landlord.plans', 'id')],
            'billing_cycle' => ['required', Rule::enum(BillingCycle::class)],
            'status' => ['required', Rule::in([SubscriptionStatus::Active->value, SubscriptionStatus::Trialing->value])],
            'price_paid' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var Plan $plan */
        $plan = Plan::query()->findOrFail($validated['plan_id']);
        $billingCycle = BillingCycle::from((string) $validated['billing_cycle']);
        $status = SubscriptionStatus::from((string) $validated['status']);

        $startsAt = ! empty($validated['starts_at']) ? now()->parse($validated['starts_at']) : now();
        $endsAt = ! empty($validated['ends_at'])
            ? now()->parse($validated['ends_at'])
            : match ($billingCycle) {
                BillingCycle::Yearly => $startsAt->copy()->addYear(),
                BillingCycle::Monthly => $startsAt->copy()->addMonth(),
                BillingCycle::Custom => null,
            };

        $pricePaid = $validated['price_paid'] ?? match ($billingCycle) {
            BillingCycle::Yearly => $plan->price_yearly,
            default => $plan->price_monthly,
        };

        $tenant->subscriptions()
            ->whereIn('status', SubscriptionStatus::usableValues())
            ->update([
                'status' => SubscriptionStatus::Canceled,
                'canceled_at' => now(),
            ]);

        Subscription::query()->create([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'status' => $status,
            'billing_cycle' => $billingCycle,
            'price_paid' => $pricePaid,
            'currency' => $plan->currency,
            'trial_ends_at' => $status === SubscriptionStatus::Trialing ? $endsAt : null,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'notes' => $validated['notes'] ?? null,
        ]);

        $tenant->update([
            'storage_limit_bytes' => $plan->storage_limit_bytes,
        ]);

        return back()->with('success', __("Subscription updated to ':plan' for ':tenant'.", [
            'plan' => $plan->name,
            'tenant' => $tenant->name,
        ]));
    }

    public function cancel(Subscription $subscription): RedirectResponse
    {
        $subscription->update([
            'status' => SubscriptionStatus::Canceled,
            'canceled_at' => now(),
        ]);

        return back()->with('success', __('Subscription canceled.'));
    }
}
