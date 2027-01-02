<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\UpdateLandlordPasswordRequest;
use App\Http\Requests\Landlord\UpdateLandlordProfileRequest;
use App\Models\LandlordUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Show the authenticated landlord administrator profile & security page.
     */
    public function edit(Request $request): View
    {
        /** @var LandlordUser $admin */
        $admin = $request->user('landlord');

        return view('landlord.profile.edit', [
            'admin' => $admin,
        ]);
    }

    /**
     * Update the authenticated landlord administrator's name and email.
     */
    public function update(UpdateLandlordProfileRequest $request): RedirectResponse
    {
        /** @var LandlordUser $user */
        $user = $request->user('landlord');

        $user->update([
            'name' => trim((string) $request->validated('name')),
            'email' => strtolower(trim((string) $request->validated('email'))),
        ]);

        return redirect()->route('landlord.profile.edit')->with(
            'success',
            __('Profile updated successfully.')
        );
    }

    /**
     * Update the authenticated landlord administrator's password.
     */
    public function updatePassword(UpdateLandlordPasswordRequest $request): RedirectResponse
    {
        /** @var LandlordUser $user */
        $user = $request->user('landlord');

        $user->update([
            'password' => (string) $request->validated('password'),
        ]);

        $request->session()->regenerate();

        return redirect()->route('landlord.profile.edit')->with(
            'success',
            __('Password updated successfully.')
        );
    }
}
