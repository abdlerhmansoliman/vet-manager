<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\StaffRole;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait HasTenantRbac
{
    /**
     * Automatically link role_id and flush cached permissions on model lifecycle events.
     */
    protected static function bootHasTenantRbac(): void
    {
        static::creating(function (Model $model): void {
            if ($model->role_id === null && $model->role !== null) {
                try {
                    if (DB::connection('tenant')->getSchemaBuilder()->hasTable('roles')) {
                        $roleKey = $model->role instanceof StaffRole ? $model->role->value : (string) $model->role;
                        $roleId = Role::query()->where('name', $roleKey)->value('id');
                        if ($roleId !== null) {
                            $model->role_id = (string) $roleId;
                        }
                    }
                } catch (\Throwable) {
                    // Fallback gracefully when tenant schema is not initialized.
                }
            }
        });

        static::saved(function (Model $model): void {
            if (method_exists($model, 'flushPermissionCache')) {
                $model->flushPermissionCache();
            }
        });
    }

    /**
     * Dynamic RBAC role assigned to this staff member.
     */
    public function assignedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Per-user permission overrides (granted = true/false).
     */
    public function permissionOverrides(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_permissions', 'user_id', 'permission_id')
            ->withPivot('granted');
    }

    /**
     * Resolve all effective permission names for this user in the active tenant.
     *
     * @return list<string>
     */
    public function resolvedPermissions(): array
    {
        $tenantId = app(TenantManager::class)->current()?->id ?? 'global';
        $cacheKey = "tenant:{$tenantId}:user:{$this->id}:rbac_permissions";

        return Cache::remember($cacheKey, now()->addMinutes(10), function (): array {
            $fallback = $this->role instanceof StaffRole
                ? $this->role->defaultPermissions()
                : (StaffRole::tryFrom((string) $this->role)?->defaultPermissions() ?? []);

            try {
                if (! DB::connection('tenant')->getSchemaBuilder()->hasTable('roles')) {
                    return $fallback;
                }

                $role = $this->role_id
                    ? Role::query()->with('permissions:id,name')->find($this->role_id)
                    : null;

                if (! $role instanceof Role) {
                    $roleKey = $this->role instanceof StaffRole ? $this->role->value : (string) $this->role;
                    $role = Role::query()->with('permissions:id,name')->where('name', $roleKey)->first();
                }

                if (! $role instanceof Role) {
                    return $fallback;
                }

                $effective = $role->permissions->pluck('name')->all();

                $overrides = DB::connection('tenant')
                    ->table('user_permissions as up')
                    ->join('permissions as p', 'up.permission_id', '=', 'p.id')
                    ->where('up.user_id', $this->id)
                    ->get(['p.name', 'up.granted']);

                foreach ($overrides as $override) {
                    $permName = (string) $override->name;
                    if ((bool) $override->granted) {
                        if (! in_array($permName, $effective, true)) {
                            $effective[] = $permName;
                        }
                    } else {
                        $effective = array_values(array_filter(
                            $effective,
                            fn (string $item): bool => $item !== $permName
                        ));
                    }
                }

                return array_values(array_unique($effective));
            } catch (\Throwable) {
                return $fallback;
            }
        });
    }

    /**
     * Determine whether the user holds a specific permission.
     */
    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->resolvedPermissions(), true);
    }

    /**
     * Build the dynamic capability matrix backed by resolved RBAC permissions.
     *
     * @return array<string, bool>
     */
    public function capabilities(): array
    {
        $perms = $this->resolvedPermissions();
        $base = $this->role instanceof StaffRole
            ? $this->role->capabilities()
            : (StaffRole::tryFrom((string) $this->role)?->capabilities() ?? [
                'is_doctor' => false,
                'is_assistant' => false,
                'is_counter' => false,
            ]);

        return [
            ...$base,
            'can_manage_staff' => in_array('staff.manage', $perms, true),
            'can_witness_controlled_substances' => in_array('clinical.witness_controlled', $perms, true),
            'can_access_owner_dashboard' => in_array('dashboard.owner', $perms, true),
            'can_prescribe_medication' => in_array('clinical.prescribe', $perms, true),
            'can_perform_surgery' => in_array('clinical.surgery', $perms, true),
            'can_manage_billing' => in_array('billing.manage', $perms, true),
            'can_assign_case_doctor' => in_array('cases.assign_doctor', $perms, true),
            'can_manage_roles' => in_array('roles.manage', $perms, true),
        ];
    }

    /**
     * Flush cached RBAC permissions for this user in the active tenant.
     */
    public function flushPermissionCache(): void
    {
        $tenantId = app(TenantManager::class)->current()?->id ?? 'global';
        Cache::forget("tenant:{$tenantId}:user:{$this->id}:rbac_permissions");
    }
}
