<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\DTOs\Staff\CreateStaffDTO;
use App\Models\Tenant;
use App\Models\User;
use App\Models\VeterinarianProfile;
use App\Services\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CreateStaffAction
{
    public function __construct(
        private readonly TenantManager $tenantManager
    ) {}

    /**
     * Create a new clinic staff member and their clinical veterinarian profile.
     */
    public function execute(CreateStaffDTO $dto): User
    {
        return DB::connection('tenant')->transaction(function () use ($dto): User {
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
                            'staff' => [__('Your current plan allows a maximum of :max active staff members. Please upgrade your plan to add more staff.', ['max' => $maxStaff])],
                        ]);
                    }
                }
            }

            $user = User::query()->create([
                'name' => $dto->name,
                'email' => $dto->email,
                'password' => Hash::make($dto->password),
                'role' => $dto->role,
                'phone' => $dto->phone,
                'pin' => $dto->pin !== null && $dto->pin !== '' ? Hash::make($dto->pin) : null,
                'is_active' => true,
            ]);

            VeterinarianProfile::query()->create([
                'user_id' => $user->id,
                'job_title' => $dto->jobTitle,
                'specialty' => $dto->specialty,
                'license_number' => $dto->licenseNumber,
                'date_of_birth' => $dto->dateOfBirth,
                'bio' => $dto->bio,
                'is_available' => $dto->isAvailable,
            ]);

            return $user->load('profile');
        });
    }
}
