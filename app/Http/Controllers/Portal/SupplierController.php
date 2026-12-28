<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Billing\CreateSupplierAction;
use App\Actions\Billing\DeleteSupplierAction;
use App\Actions\Billing\UpdateSupplierAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ManageSupplierRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Transformers\SupplierTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        $search = trim((string) $request->query('search', ''));

        $allowedSorts = ['name', 'contact_person', 'phone', 'email', 'tax_number', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'name';
        $sortDir = strtolower((string) $request->input('sort_dir')) === 'desc' ? 'desc' : 'asc';

        $paginator = Supplier::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('contact_person', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('tax_number', 'like', $like);
                });
            })
            ->orderBy($sortBy, $sortDir)
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Suppliers/Index', [
            'suppliers' => SupplierTransformer::items(collect($paginator->items())),
            'pagination' => [
                'links' => $paginator->linkCollection()->toArray(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'search' => $search,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'canManageBilling' => $user?->hasPermission('billing.manage') ?? false,
        ]);
    }

    public function create(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        abort_unless($user instanceof User && $user->hasPermission('billing.manage'), 403);

        return Inertia::render('Suppliers/Create');
    }

    public function store(
        ManageSupplierRequest $request,
        CreateSupplierAction $action,
    ): RedirectResponse {
        $action->execute($request->validated());

        return redirect('/portal/suppliers')->with('success', __('Supplier created successfully.'));
    }

    public function edit(Request $request, Supplier $supplier): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        abort_unless($user instanceof User && $user->hasPermission('billing.manage'), 403);

        return Inertia::render('Suppliers/Edit', [
            'supplier' => SupplierTransformer::item($supplier),
        ]);
    }

    public function update(
        ManageSupplierRequest $request,
        Supplier $supplier,
        UpdateSupplierAction $action,
    ): RedirectResponse {
        $action->execute($supplier, $request->validated());

        return redirect('/portal/suppliers')->with('success', __('Supplier updated successfully.'));
    }

    public function destroy(
        ManageSupplierRequest $request,
        Supplier $supplier,
        DeleteSupplierAction $action,
    ): RedirectResponse {
        $action->execute($supplier);

        return back()->with('success', __('Supplier archived successfully.'));
    }
}
