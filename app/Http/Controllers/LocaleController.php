<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocaleMiddleware;
use App\Http\Requests\UpdateLocaleRequest;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

class LocaleController extends Controller
{
    /**
     * Persist the user's selected UI locale in session, persistent cookie, and (when authenticated) DB.
     */
    public function update(UpdateLocaleRequest $request, TenantManager $tenantManager): RedirectResponse
    {
        $locale = (string) $request->validated('locale');

        $activeTenantId = $request->hasSession() ? $request->session()->get('active_tenant_id') : null;
        if (is_string($activeTenantId) && $activeTenantId !== '' && $tenantManager->current() === null) {
            $tenant = $tenantManager->resolve($activeTenantId);
            if ($tenant !== null) {
                $tenantManager->switch($tenant);
            }
        }

        if ($tenantManager->current() !== null) {
            $user = Auth::guard('web')->user();
            if ($user instanceof User) {
                $user->forceFill(['locale' => $locale])->save();
            }
        }

        App::setLocale($locale);
        if ($request->hasSession()) {
            $request->session()->put('locale', $locale);
        }

        return back()->withCookie(
            cookie(
                SetLocaleMiddleware::COOKIE_NAME,
                $locale,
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
}
