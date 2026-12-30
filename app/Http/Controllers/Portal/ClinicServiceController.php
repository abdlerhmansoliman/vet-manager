<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\CarePlan\CreateClinicServiceAction;
use App\Actions\CarePlan\DeleteClinicServiceAction;
use App\Actions\CarePlan\UpdateClinicServiceAction;
use App\Enums\BillingScope;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\CarePlan\ManageClinicServiceRequest;
use App\Models\ClinicService;
use App\Models\Tax;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\ClinicServiceTransformer;
use App\Transformers\TaxTransformer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClinicServiceController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user('web');
        $role = $user?->role instanceof StaffRole
            ? $user->role
            : ($user?->role ? StaffRole::tryFrom((string) $user->role) : null);

        $search = trim((string) $request->input('search', ''));
        $allowedSorts = ['name', 'code', 'category', 'default_price', 'is_active', 'created_at'];
        $sortBy = in_array((string) $request->input('sort_by'), $allowedSorts, true)
            ? (string) $request->input('sort_by')
            : 'is_active';
        $sortDir = $request->filled('sort_dir')
            ? (strtolower((string) $request->input('sort_dir')) === 'asc' ? 'asc' : 'desc')
            : ($sortBy === 'is_active' ? 'desc' : 'asc');

        $paginator = ClinicService::query()
            ->with('tax')
            ->when($search !== '', function ($query) use ($search): void {
                $like = "%{$search}%";
                $query->where(function ($q) use ($like): void {
                    $q->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like);
                });
            })
            ->orderBy($sortBy, $sortDir)
            ->when($sortBy !== 'name', fn ($q) => $q->orderBy('name'))
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Services/Index', [
            'services' => ClinicServiceTransformer::items(collect($paginator->items())),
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
            'taxes' => TaxTransformer::items(
                Tax::query()
                    ->where('is_active', true)
                    ->whereIn('scope', [BillingScope::Sales->value, BillingScope::Both->value])
                    ->orderBy('name')
                    ->get()
            ),
            'currency' => app(ClinicSettings::class)->currency,
            'canManageServices' => $role?->canManageStaff() ?? false,
        ]);
    }

    public function store(
        ManageClinicServiceRequest $request,
        CreateClinicServiceAction $action,
    ): RedirectResponse {
        $action->execute($request->validated());

        return back()->with('success', __('Clinic service created successfully.'));
    }

    public function update(
        ManageClinicServiceRequest $request,
        ClinicService $clinicService,
        UpdateClinicServiceAction $action,
    ): RedirectResponse {
        $action->execute($clinicService, $request->validated());

        return back()->with('success', __('Clinic service updated successfully.'));
    }

    public function destroy(
        ManageClinicServiceRequest $request,
        ClinicService $clinicService,
        DeleteClinicServiceAction $action,
    ): RedirectResponse {
        $action->execute($clinicService);

        return back()->with('success', __('Clinic service archived successfully.'));
    }
}
