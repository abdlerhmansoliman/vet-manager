<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

class Image extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'tenant';

    protected $table = 'images';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'imageable_type',
        'imageable_id',
        'url',
        'title',
        'category',
        'mime_type',
        'file_size_bytes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
        ];
    }

    /**
     * Get the owning imageable model (User, ClinicalCase, Patient, etc.).
     */
    public function imageable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Extract a relative managed storage key from either a key or a legacy object-storage URL.
     */
    public static function extractStorageKey(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        if (! str_starts_with($trimmed, 'http://') && ! str_starts_with($trimmed, 'https://')) {
            $key = ltrim(rawurldecode($trimmed), '/');

            return $key !== '' ? $key : null;
        }

        $path = parse_url($trimmed, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return null;
        }

        $key = ltrim(rawurldecode($path), '/');
        $diskName = (string) config('filesystems.media_disk', 's3');
        $bucket = (string) config("filesystems.disks.{$diskName}.bucket", 'vet-media');

        if ($bucket !== '' && str_starts_with($key, "{$bucket}/")) {
            $key = substr($key, strlen("{$bucket}/"));
        } elseif (str_starts_with($key, 'vet-media/')) {
            $key = substr($key, strlen('vet-media/'));
        }

        if (str_starts_with($key, 'media/') || str_starts_with($key, 'branding/')) {
            return $key;
        }

        return null;
    }

    /**
     * Build a public or signed URL for a managed storage key.
     */
    public static function buildUrlForKey(string $key): string
    {
        $diskName = (string) config('filesystems.media_disk', 's3');
        $disk = Storage::disk($diskName);

        if ((bool) config('filesystems.media_signed_urls', false)) {
            $ttl = max(1, (int) config('filesystems.media_signed_url_ttl', 30));

            return $disk->temporaryUrl($key, now()->addMinutes($ttl));
        }

        return $disk->url($key);
    }

    /**
     * Resolve the relative storage key from the raw database column.
     */
    public function storageKey(): ?string
    {
        $raw = $this->getRawOriginal('url');

        return is_string($raw) ? self::extractStorageKey($raw) : null;
    }

    /**
     * Resolve the runtime URL (signed or public) for this image.
     */
    public function resolvedUrl(): ?string
    {
        $raw = $this->getRawOriginal('url');
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $key = self::extractStorageKey($raw);

        return $key !== null ? self::buildUrlForKey($key) : $raw;
    }

    /**
     * Resolve managed storage keys dynamically while preserving external URLs.
     */
    protected function url(): Attribute
    {
        return Attribute::make(
            get: function (?string $value): ?string {
                if ($value === null || $value === '') {
                    return $value;
                }

                $key = self::extractStorageKey($value);

                return $key !== null ? self::buildUrlForKey($key) : $value;
            },
        );
    }
}
