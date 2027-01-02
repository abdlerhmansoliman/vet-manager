<?php

declare(strict_types=1);

namespace App\Actions\Clinic;

use App\Models\Tenant;
use App\Services\Tenancy\TenantManager;
use App\Settings\ClinicSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class UploadClinicLogoAction
{
    public function execute(Tenant $tenant, ClinicSettings $settings, UploadedFile $file): ClinicSettings
    {
        $tenant = Tenant::query()->find($tenant->id) ?? $tenant;
        $incomingBytes = (int) ($file->getSize() ?: 0);

        $diskName = (string) config('filesystems.media_disk', 's3');
        $disk = Storage::disk($diskName);

        $oldBytes = 0;
        if ($settings->logo_path) {
            try {
                $oldBytes = (int) $disk->size($settings->logo_path);
            } catch (Throwable) {
                $oldBytes = 0;
            }
        }

        if (! $tenant->hasStorageAvailable(max(0, $incomingBytes - $oldBytes))) {
            throw ValidationException::withMessages([
                'logo' => [__('Clinic storage quota exceeded. Please free up space or upgrade your plan.')],
            ]);
        }

        if ($settings->logo_path) {
            $disk->delete($settings->logo_path);
        }

        $ext = $file->getClientOriginalExtension() ?: 'png';
        $filename = 'logo-'.Str::uuid().'.'.$ext;
        $directory = "branding/{$tenant->id}";
        $path = "{$directory}/{$filename}";

        $disk->putFileAs($directory, $file, $filename);

        $settings->logo_path = $path;
        $settings->save();

        if ($oldBytes > 0 && $tenant->storage_used_bytes > 0) {
            $tenant->decrement('storage_used_bytes', min((int) $tenant->storage_used_bytes, $oldBytes));
            $tenant->refresh();
        }

        if ($incomingBytes > 0) {
            $tenant->increment('storage_used_bytes', $incomingBytes);
            $tenant->refresh();
        }

        app(TenantManager::class)->forgetCache($tenant);

        return $settings;
    }
}
