<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\CreateDiscountAction;
use App\Actions\Billing\DeleteDiscountAction;
use App\Actions\Billing\UpdateDiscountAction;
use App\Enums\BillingScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageDiscountRequest;
use App\Models\Discount;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\DiscountTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DiscountController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');

        $scope = (string) $request->input('scope', 'all');
        if (! in_array($scope, [BillingScope::Both->value, BillingScope::Sales->value, BillingScope::Purchases->value], true)) {
            $scope = 'all';
        }

        $allowedSorts = ['name', 'type', 'value', 'scope', 'is_active', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'is_active';
        $sortDir = $request->filled('sort_dir')
            ? (strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc')
            : ($sortBy === 'is_active' ? 'desc' : 'asc');

        $paginator = Discount::query()
            ->when($scope !== 'all', fn ($q) => $q->where('scope', $scope))
            ->orderBy($sortBy, $sortDir)
            ->when($sortBy !== 'name', fn ($q) => $q->orderBy('name'))
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Discounts/Index', [
            'discounts' => DiscountTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'scope' => $scope,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'currency' => app(ClinicSettings::class)->currency,
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function store(
        ManageDiscountRequest $request,
        CreateDiscountAction $action,
    ): RedirectResponse {
        $action->execute($request->validated());

        return back()->with('success', __('Discount created successfully.'));
    }

    public function update(
        ManageDiscountRequest $request,
        Discount $discount,
        UpdateDiscountAction $action,
    ): RedirectResponse {
        $action->execute($discount, $request->validated());

        return back()->with('success', __('Discount updated successfully.'));
    }

    public function destroy(
        ManageDiscountRequest $request,
        Discount $discount,
        DeleteDiscountAction $action,
    ): RedirectResponse {
        $action->execute($discount);

        return back()->with('success', __('Discount archived successfully.'));
    }
}
