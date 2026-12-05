<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\StaffRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RbacSeeder extends Seeder
{
    /**
     * Canonical permissions grouped by domain.
     *
     * @return list<array{name: string, group: string, description: string}>
     */
    public static function canonicalPermissions(): array
    {
        return [
            ['name' => 'cases.assign_doctor', 'group' => 'cases', 'description' => 'Assign or reassign attending veterinarian on clinical cases'],
            ['name' => 'staff.manage', 'group' => 'staff', 'description' => 'Create, update, activate/deactivate, and delete staff members'],
            ['name' => 'roles.manage', 'group' => 'staff', 'description' => 'Create custom roles and manage role permissions'],
            ['name' => 'clinic.manage_settings', 'group' => 'clinic', 'description' => 'Update clinic branding, logo, and general settings'],
            ['name' => 'dashboard.owner', 'group' => 'clinic', 'description' => 'Access owner analytics and financial dashboard'],
            ['name' => 'clinical.prescribe', 'group' => 'clinical', 'description' => 'Prescribe and administer clinical medications'],
            ['name' => 'clinical.surgery', 'group' => 'clinical', 'description' => 'Perform surgical procedures'],
            ['name' => 'clinical.witness_controlled', 'group' => 'clinical', 'description' => 'Witness controlled substance administration'],
            ['name' => 'inventory.edit_batches', 'group' => 'inventory', 'description' => 'Edit inventory batches and expiry records'],
            ['name' => 'billing.manage', 'group' => 'billing', 'description' => 'Manage invoices, payments, and counter billing'],
        ];
    }

    public function run(): void
    {
        self::seedTenant();
    }

    /**
     * Idempotently seed canonical permissions, default system roles, and link existing users.
     */
    public static function seedTenant(): void
    {
        if (! DB::connection('tenant')->getSchemaBuilder()->hasTable('roles')) {
            return;
        }

        $permissionIdsByName = [];
        foreach (self::canonicalPermissions() as $permData) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permData['name']],
                [
                    'id' => (string) Str::uuid(),
                    'group' => $permData['group'],
                    'description' => $permData['description'],
                ]
            );
            $permissionIdsByName[$permission->name] = $permission->id;
        }

        $roleIdsByName = [];
        foreach (StaffRole::cases() as $staffRole) {
            $role = Role::query()->firstOrCreate(
                ['name' => $staffRole->value],
                [
                    'id' => (string) Str::uuid(),
                    'display_name' => $staffRole->label(),
                    'description' => 'System default role for '.$staffRole->label(),
                    'is_system' => true,
                ]
            );

            $roleIdsByName[$role->name] = $role->id;

            $defaultPermIds = array_values(array_filter(array_map(
                fn (string $permName): ?string => $permissionIdsByName[$permName] ?? null,
                $staffRole->defaultPermissions()
            )));

            if ($defaultPermIds !== []) {
                $role->permissions()->syncWithoutDetaching($defaultPermIds);
            }
        }

        // Backfill role_id for any existing users without one.
        User::query()->whereNull('role_id')->get()->each(function (User $user) use ($roleIdsByName): void {
            $roleKey = $user->role instanceof StaffRole ? $user->role->value : (string) $user->role;
            if (isset($roleIdsByName[$roleKey])) {
                $user->forceFill(['role_id' => $roleIdsByName[$roleKey]])->saveQuietly();
            }
        });
    }
}
