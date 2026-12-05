<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RoleController extends Controller
{
    /**
     * List all roles and canonical permissions for the active clinic.
     */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('roles.manage') ?? false, 403);

        $roles = Role::query()
            ->with('permissions:id,name,group,description')
            ->orderByDesc('is_system')
            ->orderBy('display_name')
            ->get()
            ->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ]);

        $permissions = Permission::query()
            ->orderBy('group')
            ->orderBy('name')
            ->get(['id', 'name', 'group', 'description']);

        return response()->json([
            'data' => [
                'roles' => $roles,
                'permissions' => $permissions,
            ],
        ]);
    }

    /**
     * Create a custom role for this clinic's hierarchy.
     */
    public function store(Request $request): JsonResponse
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

        $role->load('permissions:id,name');

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ],
        ], 201);
    }

    /**
     * Update a role's display metadata or assigned permissions.
     */
    public function update(Request $request, Role $role): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('roles.manage') ?? false, 403);

        $validated = $request->validate([
            'display_name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'exists:tenant.permissions,name'],
        ]);

        $role->fill(array_intersect_key($validated, array_flip(['display_name', 'description'])));
        $role->save();

        if (array_key_exists('permissions', $validated)) {
            $permIds = Permission::query()
                ->whereIn('name', $validated['permissions'])
                ->pluck('id')
                ->all();
            $role->permissions()->sync($permIds);

            $role->users()->get()->each(fn (User $user) => $user->flushPermissionCache());
        }

        $role->load('permissions:id,name');

        return response()->json([
            'data' => [
                'id' => $role->id,
                'name' => $role->name,
                'display_name' => $role->display_name,
                'description' => $role->description,
                'is_system' => $role->is_system,
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ],
        ]);
    }

    /**
     * Delete a custom (non-system) role if no users are assigned to it.
     */
    public function destroy(Request $request, Role $role): JsonResponse
    {
        abort_unless($request->user()?->hasPermission('roles.manage') ?? false, 403);

        if ($role->is_system) {
            return response()->json(['message' => 'System roles cannot be deleted.'], 422);
        }

        if ($role->users()->exists()) {
            return response()->json(['message' => 'Cannot delete a role that is still assigned to staff members.'], 422);
        }

        $role->delete();

        return response()->json(status: 204);
    }
}
