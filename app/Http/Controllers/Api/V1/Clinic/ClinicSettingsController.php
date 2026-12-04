<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Clinic;

use App\Actions\Clinic\DeleteClinicLogoAction;
use App\Actions\Clinic\UpdateClinicSettingsAction;
use App\Actions\Clinic\UploadClinicLogoAction;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinic\UpdateClinicSettingsRequest;
use App\Http\Requests\Clinic\UploadClinicLogoRequest;
use App\Models\Tenant;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClinicSettingsController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    public function show(Request $request, ClinicSettings $settings, UpdateClinicSettingsAction $action): JsonResponse
    {
        $tenant = $this->resolveTenant($request);

        return response()->json([
            'data' => $action->formatResponse($tenant, $settings),
        ]);
    }

    public function update(
        UpdateClinicSettingsRequest $request,
        ClinicSettings $settings,
        UpdateClinicSettingsAction $action
    ): JsonResponse {
        $tenant = $this->resolveTenant($request);
        $data = $action->execute($tenant, $settings, $request->validated());

        return response()->json([
            'message' => __('Clinic settings updated successfully.'),
            'data' => $data,
        ]);
    }

    public function uploadLogo(
        UploadClinicLogoRequest $request,
        ClinicSettings $settings,
        UploadClinicLogoAction $uploadAction,
        UpdateClinicSettingsAction $formatAction
    ): JsonResponse {
        $tenant = $this->resolveTenant($request);
        $updatedSettings = $uploadAction->execute($tenant, $settings, $request->file('logo'));

        return response()->json([
            'message' => __('Clinic logo updated successfully.'),
            'data' => $formatAction->formatResponse($tenant->fresh() ?? $tenant, $updatedSettings),
        ]);
    }

    public function deleteLogo(
        Request $request,
        ClinicSettings $settings,
        DeleteClinicLogoAction $deleteAction,
        UpdateClinicSettingsAction $formatAction
    ): JsonResponse {
        $user = $request->user();
        $role = $user?->role instanceof StaffRole
            ? $user->role
            : StaffRole::tryFrom((string) ($user?->role ?? ''));

        abort_unless($role?->canManageStaff() ?? false, 403, 'Only clinic owners or head veterinarians can manage branding.');

        $tenant = $this->resolveTenant($request);
        $updatedSettings = $deleteAction->execute($tenant, $settings);

        return response()->json([
            'message' => __('Clinic logo removed successfully.'),
            'data' => $formatAction->formatResponse($tenant->fresh() ?? $tenant, $updatedSettings),
        ]);
    }

    private function resolveTenant(Request $request): Tenant
    {
        $tenant = $this->tenantManager->current() ?? $request->attributes->get('tenant');
        abort_if(! $tenant instanceof Tenant, 404, 'Active clinic tenant could not be resolved.');

        return $tenant;
    }
}
