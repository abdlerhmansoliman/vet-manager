<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Services\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'landlord';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'name',
        'phone',
        'email',
        'address',
        'slug',
        'database_name',
        'storage_limit_bytes',
        'storage_used_bytes',
        'status',
    ];

    /**
     * Bootstrap the model and its events.
     */
    protected static function booted(): void
    {
        static::saved(function (Tenant $tenant): void {
            app(TenantManager::class)->forgetCache($tenant);

            if ($tenant->wasChanged('slug') && $tenant->getOriginal('slug')) {
                app(TenantManager::class)->forgetCache((string) $tenant->getOriginal('slug'));
            }
        });

        static::deleted(function (Tenant $tenant): void {
            app(TenantManager::class)->forgetCache($tenant);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'storage_limit_bytes' => 'integer',
            'storage_used_bytes' => 'integer',
        ];
    }

    /**
     * Staff directory lookup entries linked to this clinic.
     */
    public function staffLookups(): HasMany
    {
        return $this->hasMany(TenantStaffLookup::class, 'tenant_id');
    }

    /**
     * All subscription records for this clinic.
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'tenant_id');
    }

    /**
     * Most recent active or trialing subscription for this clinic.
     */
    public function activeSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'tenant_id')
            ->whereIn('status', SubscriptionStatus::usableValues())
            ->orderByDesc('starts_at')
            ->orderByDesc('created_at');
    }

    public function planSlug(): ?string
    {
        return $this->activeSubscription?->plan?->slug;
    }

    public function planName(): string
    {
        return $this->activeSubscription?->plan?->name ?? 'Standard';
    }

    /**
     * Resolve the active plan's maximum active staff limit (null = unlimited or no active plan).
     */
    public function maxStaffLimit(): ?int
    {
        $subscription = $this->activeSubscription()->with('plan')->first();

        return $subscription?->plan?->max_staff;
    }

    /**
     * Determine if the clinic can add or activate another staff member under its active plan.
     */
    public function canAddStaff(int $currentActiveStaffCount): bool
    {
        $limit = $this->maxStaffLimit();

        return $limit === null || $currentActiveStaffCount < $limit;
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }

    public function isSuspended(): bool
    {
        return $this->status === TenantStatus::Suspended;
    }

    public function isProvisioning(): bool
    {
        return $this->status === TenantStatus::Provisioning;
    }

    public function isFailed(): bool
    {
        return $this->status === TenantStatus::Failed;
    }

    /**
     * Determine if tenant has sufficient storage quota for an upcoming upload.
     */
    public function hasStorageAvailable(int $incomingBytes): bool
    {
        return ($this->storage_used_bytes + $incomingBytes) <= $this->storage_limit_bytes;
    }

    /**
     * Storage consumption percentage.
     */
    public function storageUsagePercentage(): float
    {
        if ($this->storage_limit_bytes <= 0) {
            return 100.0;
        }

        return round(($this->storage_used_bytes / $this->storage_limit_bytes) * 100, 2);
    }

    /**
     * Human-readable storage usage format (e.g. 1.25 GB).
     */
    public function formattedStorageUsed(): string
    {
        return $this->formatBytes($this->storage_used_bytes);
    }

    /**
     * Human-readable storage limit format (e.g. 20 GB).
     */
    public function formattedStorageLimit(): string
    {
        return $this->formatBytes($this->storage_limit_bytes);
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 2).' GB';
        }

        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2).' MB';
        }

        if ($bytes >= 1024) {
            return round($bytes / 1024, 2).' KB';
        }

        return $bytes.' B';
    }
}
