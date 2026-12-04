<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Models\Tenant;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DeleteClinicLogoAction
{
    public function execute(Tenant $tenant, ClinicSettings $settings): ClinicSettings
    {
        if ($settings->logo_path) {
            $oldBytes = 0;
            try {
                $oldBytes = (int) Storage::disk('s3')->size($settings->logo_path);
            } catch (Throwable) {
                $oldBytes = 0;
            }

            Storage::disk('s3')->delete($settings->logo_path);

            $settings->logo_path = null;
            $settings->save();

            if ($oldBytes > 0 && $tenant->storage_used_bytes > 0) {
                $tenant->decrement('storage_used_bytes', min((int) $tenant->storage_used_bytes, $oldBytes));
                $tenant->refresh();
                app(TenantManager::class)->forgetCache($tenant);
            }
        }

        return $settings;
    }
}
