<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\CreateTaxAction;
use App\Actions\Billing\DeleteTaxAction;
use App\Actions\Billing\UpdateTaxAction;
use App\Enums\BillingScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageTaxRequest;
use App\Models\Tax;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\TaxTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaxController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');

        $scope = (string) $request->input('scope', 'all');
        if (! in_array($scope, [BillingScope::Both->value, BillingScope::Sales->value, BillingScope::Purchases->value], true)) {
            $scope = 'all';
        }

        $allowedSorts = ['name', 'type', 'rate', 'scope', 'is_active', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'is_active';
        $sortDir = $request->filled('sort_dir')
            ? (strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc')
            : ($sortBy === 'is_active' ? 'desc' : 'asc');

        $paginator = Tax::query()
            ->when($scope !== 'all', fn ($q) => $q->where('scope', $scope))
            ->orderBy($sortBy, $sortDir)
            ->when($sortBy !== 'name', fn ($q) => $q->orderBy('name'))
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Taxes/Index', [
            'taxes' => TaxTransformer::items(collect($paginator->items())),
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
        ManageTaxRequest $request,
        CreateTaxAction $action,
    ): RedirectResponse {
        $action->execute($request->validated());

        return back()->with('success', __('Tax created successfully.'));
    }

    public function update(
        ManageTaxRequest $request,
        Tax $tax,
        UpdateTaxAction $action,
    ): RedirectResponse {
        $action->execute($tax, $request->validated());

        return back()->with('success', __('Tax updated successfully.'));
    }

    public function destroy(
        ManageTaxRequest $request,
        Tax $tax,
        DeleteTaxAction $action,
    ): RedirectResponse {
        $action->execute($tax);

        return back()->with('success', __('Tax archived successfully.'));
    }
}
