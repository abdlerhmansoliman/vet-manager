<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Actions\Clinic\DeleteClinicLogoAction;
use App\Actions\Clinic\UpdateClinicSettingsAction;
use App\Actions\Clinic\UploadClinicLogoAction;
use App\Enums\StaffRole;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocaleMiddleware;
use App\Http\Requests\Clinic\UpdateClinicSettingsRequest;
use App\Http\Requests\Clinic\UploadClinicLogoRequest;
use App\Models\Tenant;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    public function index(Request $request, ClinicSettings $settings, UpdateClinicSettingsAction $action): Response
    {
        $tenant = $this->resolveTenant($request);
        $user = $request->user('web');
        $role = $user?->role instanceof StaffRole
            ? $user->role
            : StaffRole::tryFrom((string) ($user?->role ?? ''));

        return Inertia::render('Settings/Index', [
            'clinicSettings' => $action->formatResponse($tenant, $settings),
            'canManageClinic' => $role?->canManageStaff() ?? false,
            'timezones' => DateTimeZone::listIdentifiers(),
            'currencies' => ['EGP', 'SAR', 'AED', 'KWD', 'QAR', 'BHD', 'OMR', 'JOD', 'MAD', 'USD', 'EUR', 'GBP'],
        ]);
    }

    public function updateClinic(
        UpdateClinicSettingsRequest $request,
        ClinicSettings $settings,
        UpdateClinicSettingsAction $action
    ): RedirectResponse {
        $previousDefaultLocale = $settings->default_locale;
        $tenant = $this->resolveTenant($request);
        $action->execute($tenant, $settings, $request->validated());

        $response = back()->with('success', __('Clinic settings updated successfully.'));

        if (
            $settings->default_locale !== $previousDefaultLocale
            && in_array($settings->default_locale, SetLocaleMiddleware::SUPPORTED_LOCALES, true)
        ) {
            $request->session()->put('locale', $settings->default_locale);
            app()->setLocale($settings->default_locale);
            $response->withCookie(
                cookie(
                    SetLocaleMiddleware::COOKIE_NAME,
                    $settings->default_locale,
                    60 * 24 * 365,
                    '/',
                    null,
                    null,
                    false,
                    false,
                    'lax'
                )
            );
        }

        return $response;
    }

    public function uploadLogo(
        UploadClinicLogoRequest $request,
        ClinicSettings $settings,
        UploadClinicLogoAction $action
    ): RedirectResponse {
        $tenant = $this->resolveTenant($request);
        $action->execute($tenant, $settings, $request->file('logo'));

        return back()->with('success', __('Clinic logo updated successfully.'));
    }

    public function deleteLogo(
        Request $request,
        ClinicSettings $settings,
        DeleteClinicLogoAction $action
    ): RedirectResponse {
        $user = $request->user('web');
        $role = $user?->role instanceof StaffRole
            ? $user->role
            : StaffRole::tryFrom((string) ($user?->role ?? ''));

        abort_unless($role?->canManageStaff() ?? false, 403, 'Only clinic owners or head veterinarians can manage branding.');

        $tenant = $this->resolveTenant($request);
        $action->execute($tenant, $settings);

        return back()->with('success', __('Clinic logo removed successfully.'));
    }

    private function resolveTenant(Request $request): Tenant
    {
        $tenant = $this->tenantManager->current() ?? $request->attributes->get('tenant');
        abort_if(! $tenant instanceof Tenant, 404, 'Active clinic tenant could not be resolved.');

        return $tenant;
    }
}
