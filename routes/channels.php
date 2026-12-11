<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\Tenancy\TenantManager;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('tenant.{tenantId}.user.{userId}', function (User $user, string $tenantId, string $userId): bool {
    $currentTenant = app(TenantManager::class)->current();

    return $currentTenant !== null
        && (string) $currentTenant->id === (string) $tenantId
        && (string) $user->id === (string) $userId;
});
