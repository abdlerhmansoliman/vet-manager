<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        $plans = Plan::query()
            ->withCount('subscriptions')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return view('landlord.plans.index', [
            'plans' => $plans,
        ]);
    }

    public function create(): View
    {
        return view('landlord.plans.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('landlord.plans', 'slug')],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'storage_limit_gb' => ['required', 'integer', 'min:1', 'max:10000'],
            'max_staff' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $plan = Plan::query()->create([
            'id' => (string) Str::uuid(),
            'name' => trim((string) $validated['name']),
            'slug' => strtolower(trim((string) $validated['slug'])),
            'description' => $validated['description'] ?? null,
            'price_monthly' => $validated['price_monthly'],
            'price_yearly' => $validated['price_yearly'],
            'currency' => strtoupper(trim((string) $validated['currency'])),
            'storage_limit_bytes' => (int) $validated['storage_limit_gb'] * 1024 * 1024 * 1024,
            'max_staff' => $validated['max_staff'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return redirect()->route('landlord.plans.index')->with(
            'success',
            __("Plan ':name' created successfully.", ['name' => $plan->name])
        );
    }

    public function edit(Plan $plan): View
    {
        return view('landlord.plans.edit', [
            'plan' => $plan,
        ]);
    }

    public function update(Plan $plan, Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:10'],
            'storage_limit_gb' => ['required', 'integer', 'min:1', 'max:10000'],
            'max_staff' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $plan->update([
            'name' => trim((string) $validated['name']),
            'description' => $validated['description'] ?? null,
            'price_monthly' => $validated['price_monthly'],
            'price_yearly' => $validated['price_yearly'],
            'currency' => strtoupper(trim((string) $validated['currency'])),
            'storage_limit_bytes' => (int) $validated['storage_limit_gb'] * 1024 * 1024 * 1024,
            'max_staff' => $validated['max_staff'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('landlord.plans.index')->with(
            'success',
            __("Plan ':name' updated successfully.", ['name' => $plan->name])
        );
    }

    public function toggle(Plan $plan): RedirectResponse
    {
        $plan->update([
            'is_active' => ! $plan->is_active,
        ]);

        $message = $plan->is_active
            ? __("Plan ':name' activated.", ['name' => $plan->name])
            : __("Plan ':name' deactivated.", ['name' => $plan->name]);

        return back()->with('success', $message);
    }
}
