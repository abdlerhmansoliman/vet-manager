<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\CarePlan\CreateClinicServiceAction;
use App\Actions\CarePlan\DeleteClinicServiceAction;
use App\Actions\CarePlan\UpdateClinicServiceAction;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\CarePlan\ManageClinicServiceRequest;
use App\Models\ClinicService;
use App\Models\User;
use App\Settings\ClinicSettings;
use App\Transformers\ClinicServiceTransformer;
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

        $services = ClinicService::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return Inertia::render('Services/Index', [
            'services' => ClinicServiceTransformer::items($services),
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
