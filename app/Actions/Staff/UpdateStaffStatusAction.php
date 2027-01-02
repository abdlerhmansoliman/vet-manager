<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateStaffStatusAction
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    /**
     * Activate or deactivate a clinic staff member.
     */
    public function execute(User $user, bool $isActive, User $actor): User
    {
        if ($user->id === $actor->id && ! $isActive) {
            throw ValidationException::withMessages([
                'user' => [__('You cannot deactivate your own account.')],
            ]);
        }

        if ($isActive && ! $user->is_active) {
            DB::connection('tenant')->transaction(function () use ($user): void {
                $currentTenant = $this->tenantManager->current();
                if ($currentTenant !== null) {
                    $tenant = Tenant::query()->find($currentTenant->id) ?? $currentTenant;
                    $maxStaff = $tenant->maxStaffLimit();

                    if ($maxStaff !== null) {
                        $activeStaffCount = User::query()
                            ->where('is_active', true)
                            ->lockForUpdate()
                            ->count();

                        if ($activeStaffCount >= $maxStaff) {
                            throw ValidationException::withMessages([
                                'user' => [__('Your current plan allows a maximum of :max active staff members. Please upgrade your plan to activate more staff.', ['max' => $maxStaff])],
                            ]);
                        }
                    }
                }

                $user->update(['is_active' => true]);
            });
        } else {
            $user->update(['is_active' => $isActive]);
        }

        return $user->refresh()->load('profile');
    }
}
