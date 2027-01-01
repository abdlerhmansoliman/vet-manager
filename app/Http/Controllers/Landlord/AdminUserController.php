<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landlord;

use App\Enums\LandlordRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\StoreLandlordAdminRequest;
use App\Http\Requests\Landlord\UpdateLandlordAdminRequest;
use App\Models\LandlordUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    /**
     * Display the list of central platform administrators.
     */
    public function index(Request $request): View
    {
        $query = LandlordUser::query();

        if ($request->filled('search')) {
            $search = '%'.trim((string) $request->input('search')).'%';
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', $search)
                    ->orWhere('email', 'like', $search);
            });
        }

        $currentRole = (string) $request->input('role', 'all');
        if ($currentRole !== '' && $currentRole !== 'all') {
            $roleEnum = LandlordRole::tryFrom($currentRole);
            if ($roleEnum !== null) {
                $query->where('role', $roleEnum);
            }
        }

        $admins = $query->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        $activeSuperAdminCount = LandlordUser::query()
            ->where('role', LandlordRole::SuperAdmin)
            ->where('is_active', true)
            ->count();

        return view('landlord.admins.index', [
            'admins' => $admins,
            'roles' => LandlordRole::cases(),
            'searchQuery' => (string) $request->input('search', ''),
            'currentRole' => $currentRole,
            'activeSuperAdminCount' => $activeSuperAdminCount,
        ]);
    }

    /**
     * Show the form to create a new central administrator.
     */
    public function create(): View
    {
        return view('landlord.admins.create', [
            'roles' => LandlordRole::cases(),
        ]);
    }

    /**
     * Store a newly created central administrator.
     */
    public function store(StoreLandlordAdminRequest $request): RedirectResponse
    {
        $admin = LandlordUser::query()->create([
            'id' => (string) Str::uuid(),
            'name' => trim((string) $request->validated('name')),
            'email' => strtolower(trim((string) $request->validated('email'))),
            'password' => (string) $request->validated('password'),
            'role' => LandlordRole::from((string) $request->validated('role')),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('landlord.admins.index')->with(
            'success',
            __('Central administrator :name created successfully.', ['name' => $admin->name])
        );
    }

    /**
     * Show the form to edit an existing central administrator.
     */
    public function edit(LandlordUser $admin): View
    {
        return view('landlord.admins.edit', [
            'admin' => $admin,
            'roles' => LandlordRole::cases(),
        ]);
    }

    /**
     * Update an existing central administrator.
     */
    public function update(LandlordUser $admin, UpdateLandlordAdminRequest $request): RedirectResponse
    {
        /** @var LandlordUser $currentUser */
        $currentUser = $request->user('landlord');
        $newRole = LandlordRole::from((string) $request->validated('role'));
        $newActive = $request->boolean('is_active');

        if ($admin->id === $currentUser->id) {
            if (! $newActive) {
                return back()->withInput()->withErrors([
                    'is_active' => __('You cannot deactivate your own account.'),
                ]);
            }

            if (! $newRole->isSuperAdmin()) {
                return back()->withInput()->withErrors([
                    'role' => __('You cannot demote your own Super Administrator role.'),
                ]);
            }
        }

        if ($admin->role->isSuperAdmin() && $admin->is_active && (! $newRole->isSuperAdmin() || ! $newActive)) {
            if ($this->activeSuperAdminCount() <= 1) {
                return back()->withInput()->withErrors([
                    'role' => __('At least one active Super Administrator is required.'),
                ]);
            }
        }

        $attributes = [
            'name' => trim((string) $request->validated('name')),
            'email' => strtolower(trim((string) $request->validated('email'))),
            'role' => $newRole,
            'is_active' => $newActive,
        ];

        if ($request->filled('password')) {
            $attributes['password'] = (string) $request->validated('password');
        }

        $admin->update($attributes);

        return redirect()->route('landlord.admins.index')->with(
            'success',
            __('Central administrator :name updated successfully.', ['name' => $admin->name])
        );
    }

    /**
     * Toggle active status of a central administrator.
     */
    public function toggle(LandlordUser $admin, Request $request): RedirectResponse
    {
        /** @var LandlordUser $currentUser */
        $currentUser = $request->user('landlord');

        if ($admin->id === $currentUser->id) {
            return back()->withErrors([
                'admin' => __('You cannot deactivate your own account.'),
            ]);
        }

        if ($admin->role->isSuperAdmin() && $admin->is_active && $this->activeSuperAdminCount() <= 1) {
            return back()->withErrors([
                'admin' => __('At least one active Super Administrator is required.'),
            ]);
        }

        $admin->update([
            'is_active' => ! $admin->is_active,
        ]);

        $message = $admin->is_active
            ? __('Central administrator :name activated.', ['name' => $admin->name])
            : __('Central administrator :name deactivated.', ['name' => $admin->name]);

        return back()->with('success', $message);
    }

    /**
     * Delete a central administrator account.
     */
    public function destroy(LandlordUser $admin, Request $request): RedirectResponse
    {
        /** @var LandlordUser $currentUser */
        $currentUser = $request->user('landlord');

        if ($admin->id === $currentUser->id) {
            return back()->withErrors([
                'admin' => __('You cannot delete your own account.'),
            ]);
        }

        if ($admin->role->isSuperAdmin() && $admin->is_active && $this->activeSuperAdminCount() <= 1) {
            return back()->withErrors([
                'admin' => __('At least one active Super Administrator is required.'),
            ]);
        }

        $name = $admin->name;
        $admin->delete();

        return redirect()->route('landlord.admins.index')->with(
            'success',
            __('Central administrator :name deleted.', ['name' => $name])
        );
    }

    private function activeSuperAdminCount(): int
    {
        return LandlordUser::query()
            ->where('role', LandlordRole::SuperAdmin)
            ->where('is_active', true)
            ->count();
    }
}
