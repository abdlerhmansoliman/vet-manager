<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    /**
     * Display the clinic Roles & Permissions management matrix.
     */
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->hasPermission('roles.manage') ?? false, 403);

        $roles = Role::query()
            ->with('permissions:id,name')
            ->withCount('users')
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get()
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'users_count' => $role->users_count,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ]);

        $permissions = Permission::query()
            ->orderBy('group')
            ->orderBy('name')
            ->get(['id', 'name', 'group', 'description']);

        return Inertia::render('Staff/Roles', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Create a new custom role for this clinic's hierarchy.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('roles.manage') ?? false, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:tenant.roles,name'],
            'display_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'exists:tenant.permissions,name'],
        ]);

        $role = Role::query()->create([
            'id' => (string) Str::uuid(),
            'name' => $validated['name'],
            'display_name' => $validated['display_name'],
            'description' => $validated['description'] ?? null,
            'is_system' => false,
        ]);

        if (! empty($validated['permissions'])) {
            $permIds = Permission::query()
                ->whereIn('name', $validated['permissions'])
                ->pluck('id')
                ->all();
            $role->permissions()->sync($permIds);
        }

        return redirect()->route('portal.roles.index')->with(
            'success',
            __('Custom role :name created successfully.', ['name' => $role->display_name])
        );
    }

    /**
     * Update a role's metadata and assigned permissions.
     */
    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('roles.manage') ?? false, 403);

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'exists:tenant.permissions,name'],
        ]);

        $role->fill([
            'display_name' => $validated['display_name'],
            'description' => $validated['description'] ?? null,
        ]);
        $role->save();

        $permIds = Permission::query()
            ->whereIn('name', $validated['permissions'])
            ->pluck('id')
            ->all();
        $role->permissions()->sync($permIds);

        $role->users()->get()->each(fn (User $user) => $user->flushPermissionCache());

        return redirect()->route('portal.roles.index')->with(
            'success',
            __('Permissions updated for :name.', ['name' => $role->display_name])
        );
    }

    /**
     * Delete a custom (non-system) role with no assigned staff members.
     */
    public function destroy(Request $request, Role $role): RedirectResponse
    {
        abort_unless($request->user()?->hasPermission('roles.manage') ?? false, 403);

        if ($role->is_system) {
            return redirect()->route('portal.roles.index')->withErrors([
                'role' => __('System roles cannot be deleted.'),
            ]);
        }

        if ($role->users()->exists()) {
            return redirect()->route('portal.roles.index')->withErrors([
                'role' => __('Cannot delete a role that is still assigned to staff members.'),
            ]);
        }

        $role->delete();

        return redirect()->route('portal.roles.index')->with(
            'success',
            __('Role deleted successfully.')
        );
    }
}
