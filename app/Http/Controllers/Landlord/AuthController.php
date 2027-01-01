<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Actions\Landlord\LandlordLoginAction;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetLocaleMiddleware;
use App\Http\Requests\Landlord\LandlordLoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * Show the landlord superadmin login form.
     */
    public function create(): View|RedirectResponse
    {
        if (Auth::guard('landlord')->check()) {
            return redirect()->route('landlord.dashboard');
        }

        return view('landlord.auth.login');
    }

    /**
     * Handle incoming authentication request.
     */
    public function store(LandlordLoginRequest $request, LandlordLoginAction $action): RedirectResponse
    {
        $action->execute($request->toDTO());

        $request->session()->regenerate();

        $intended = $request->session()->pull('url.intended');
        if ($intended !== null && str_contains($intended, '/central') && ! str_contains($intended, '/central/login')) {
            return redirect()->to($intended)->with(
                'success',
                __('Welcome back to the Central Platform Console.')
            );
        }

        return redirect()->route('landlord.dashboard')->with(
            'success',
            __('Welcome back to the Central Platform Console.')
        );
    }

    /**
     * Destroy the authenticated landlord session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $preferredLocale = $request->session()->get('locale')
            ?? $request->cookie(SetLocaleMiddleware::COOKIE_NAME);

        Auth::guard('landlord')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (is_string($preferredLocale) && in_array($preferredLocale, SetLocaleMiddleware::SUPPORTED_LOCALES, true)) {
            $request->session()->put('locale', $preferredLocale);
            app()->setLocale($preferredLocale);
        }

        return redirect()->route('landlord.login')->with(
            'success',
            __('You have been logged out of the Operations Console.')
        );
    }
}
