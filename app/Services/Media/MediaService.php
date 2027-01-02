<?php

declare(strict_types=1);

namespace App\Services\Media;

use App\Models\Client;
use App\Models\ClinicalCase;
use App\Models\Image;
use App\Models\ReproductiveVisit;
use App\Models\Tenant;
use App\Models\Visit;
use App\Services\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MediaService
{
    /**
     * @var list<string>
     */
    public const ALLOWED_UPLOAD_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];

    /**
     * @var list<string>
     */
    public const ALLOWED_UPLOAD_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    public function __construct(
        protected TenantManager $tenantManager
    ) {}

    protected function mediaDiskName(): string
    {
        return (string) config('filesystems.media_disk', 's3');
    }

    protected function resolveFreshTenant(?string $tenantId = null): ?Tenant
    {
        $id = $tenantId ?? $this->tenantManager->current()?->id;

        if ($id === null || $id === '' || $id === 'default') {
            return null;
        }

        return Tenant::query()->find($id);
    }

    protected function assertStorageAvailable(?Tenant $tenant, int $incomingBytes, string $errorKey = 'file'): void
    {
        if ($tenant !== null && ! $tenant->hasStorageAvailable($incomingBytes)) {
            throw ValidationException::withMessages([
                $errorKey => [__('Clinic storage quota exceeded. Please free up space or upgrade your plan.')],
            ]);
        }
    }

    protected function recordStorageDelta(Tenant $tenant, int $deltaBytes): void
    {
        if ($deltaBytes > 0) {
            $tenant->increment('storage_used_bytes', $deltaBytes);
        } elseif ($deltaBytes < 0) {
            $fresh = Tenant::query()->find($tenant->id) ?? $tenant;
            $decrement = min((int) $fresh->storage_used_bytes, abs($deltaBytes));
            if ($decrement > 0) {
                $fresh->decrement('storage_used_bytes', $decrement);
            }
        }

        $this->tenantManager->forgetCache($tenant);

        $current = $this->tenantManager->current();
        if ($current !== null && $current->id === $tenant->id) {
            $current->storage_used_bytes = (int) (Tenant::query()->whereKey($tenant->id)->value('storage_used_bytes') ?? 0);
        }
    }

    /**
     * Upload an image attached to any imageable model (Case, Visit, Patient, etc.) directly to MinIO S3.
     */
    public function uploadForModel(
        Model $model,
        UploadedFile $file,
        ?string $title = null,
        ?string $tenantId = null,
        ?string $typeAlias = null,
        string $category = 'clinical',
        string $errorKey = 'file'
    ): Image {
        $incomingBytes = (int) ($file->getSize() ?: 0);
        $tenantModel = $this->resolveFreshTenant($tenantId);
        $this->assertStorageAvailable($tenantModel, $incomingBytes, $errorKey);

        $effectiveTenantId = $tenantId
            ?? $this->tenantManager->current()?->id
            ?? 'default';

        $folder = match (true) {
            $model instanceof Client => 'clients',
            $model instanceof ClinicalCase => 'cases',
            $model instanceof Visit => 'visits',
            $model instanceof ReproductiveVisit => 'reproductive_visits',
            default => strtolower(class_basename($model)).'s',
        };

        $imageableType = $typeAlias ?? $folder;

        $ext = $file->getClientOriginalExtension() ?: 'webp';
        $filename = (string) Str::uuid().'.'.$ext;
        $path = "media/{$effectiveTenantId}/{$folder}/{$model->getKey()}/{$filename}";

        // Strictly stream directly to configured object storage disk
        $stored = Storage::disk($this->mediaDiskName())->putFileAs(
            dirname($path),
            $file,
            $filename
        );

        if ($stored === false) {
            throw new \RuntimeException('Failed to upload media file to object storage.');
        }

        $image = Image::query()->create([
            'id' => (string) Str::uuid(),
            'imageable_type' => $imageableType,
            'imageable_id' => (string) $model->getKey(),
            'url' => $path,
            'title' => $title ?? $file->getClientOriginalName(),
            'category' => $category,
            'mime_type' => $file->getMimeType(),
            'file_size_bytes' => $file->getSize(),
        ]);

        if ($tenantModel && ($image->file_size_bytes ?? 0) > 0) {
            $this->recordStorageDelta($tenantModel, (int) $image->file_size_bytes);
        }

        return $image;
    }

    /**
     * Upload an image attached to a Clinical Case.
     */
    public function uploadForCase(
        ClinicalCase $case,
        UploadedFile $file,
        ?string $title = null,
        ?string $tenantId = null
    ): Image {
        return $this->uploadForModel($case, $file, $title, $tenantId, 'cases');
    }

    /**
     * Upload an image attached to a Visit encounter.
     */
    public function uploadForVisit(
        Visit $visit,
        UploadedFile $file,
        ?string $title = null,
        ?string $tenantId = null,
        string $errorKey = 'file'
    ): Image {
        return $this->uploadForModel($visit, $file, $title, $tenantId, 'visits', 'clinical', $errorKey);
    }

    /**
     * Upload an ultrasound image attached to a Reproductive Visit encounter.
     */
    public function uploadForReproductiveVisit(
        ReproductiveVisit $visit,
        UploadedFile $file,
        ?string $title = null,
        ?string $tenantId = null
    ): Image {
        return $this->uploadForModel($visit, $file, $title, $tenantId, 'reproductive_visits', 'ultrasound');
    }

    /**
     * Upload an image or PDF attachment belonging to a Client profile.
     */
    public function uploadForClient(
        Client $client,
        UploadedFile $file,
        ?string $title = null,
        ?string $tenantId = null,
        string $errorKey = 'file'
    ): Image {
        return $this->uploadForModel($client, $file, $title, $tenantId, 'clients', 'client_attachment', $errorKey);
    }

    /**
     * Verify whether an Image record belongs to the given Client.
     */
    public function belongsToClient(Image $image, Client $client): bool
    {
        return in_array($image->imageable_type, ['clients', Client::class], true)
            && (string) $image->imageable_id === (string) $client->id;
    }

    /**
     * List all images attached to a model (matches both polymorphic alias and FQCN).
     *
     * @return Collection<int, Image>
     */
    public function getImagesForModel(Model $model, ?string $typeAlias = null): Collection
    {
        $alias = $typeAlias ?? match (true) {
            $model instanceof Client => 'clients',
            $model instanceof ClinicalCase => 'cases',
            $model instanceof Visit => 'visits',
            $model instanceof ReproductiveVisit => 'reproductive_visits',
            default => strtolower(class_basename($model)).'s',
        };

        return Image::query()
            ->where(function ($q) use ($model, $alias) {
                $q->where('imageable_type', $alias)
                    ->orWhere('imageable_type', get_class($model));
            })
            ->where('imageable_id', (string) $model->getKey())
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Batch-load images for a collection of ReproductiveVisit models without N+1 queries.
     *
     * @param  Collection<int, ReproductiveVisit>  $visits
     */
    public function attachImagesToReproductiveVisits(Collection $visits): void
    {
        if ($visits->isEmpty()) {
            return;
        }

        $grouped = Image::query()
            ->whereIn('imageable_type', ['reproductive_visits', ReproductiveVisit::class])
            ->whereIn('imageable_id', $visits->pluck('id')->all())
            ->orderByDesc('created_at')
            ->get()
            ->groupBy('imageable_id');

        foreach ($visits as $visit) {
            $visit->setRelation('images', $grouped->get($visit->id, new Collection));
        }
    }

    /**
     * Generate a Presigned Upload URL for direct MinIO S3 upload authorized by parent Case.
     * Allows uploading media for an encounter (visit) even if the visit was created offline
     * and has not yet synced to MySQL.
     *
     * @return array{upload_url: string, file_url: string, headers: array<string, mixed>, key: string, filename: string}
     */
    public function generatePresignedUploadUrl(
        ClinicalCase $case,
        ?string $visitId,
        string $filename,
        ?string $contentType = 'image/webp',
        ?string $title = null,
        ?string $tenantId = null,
        ?int $fileSizeBytes = null
    ): array {
        $effectiveTenantId = $tenantId
            ?? $this->tenantManager->current()?->id
            ?? 'default';

        $ext = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext === '' || ! in_array($ext, self::ALLOWED_UPLOAD_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'filename' => [__('Unsupported media file extension. Allowed: jpg, jpeg, png, webp, pdf.')],
            ]);
        }

        $effectiveContentType = $contentType ?: 'image/webp';
        if (! in_array($effectiveContentType, self::ALLOWED_UPLOAD_MIME_TYPES, true)) {
            throw ValidationException::withMessages([
                'content_type' => [__('Unsupported media content type.')],
            ]);
        }

        if ($visitId !== null && $visitId !== '' && ! preg_match('/^[A-Za-z0-9_-]+$/', $visitId)) {
            throw ValidationException::withMessages([
                'visit_id' => [__('Invalid visit identifier format.')],
            ]);
        }

        $tenantModel = $this->resolveFreshTenant($tenantId);
        $requiredBytes = ($fileSizeBytes !== null && $fileSizeBytes > 0) ? $fileSizeBytes : 1;
        $this->assertStorageAvailable($tenantModel, $requiredBytes, 'file_size_bytes');

        $uuid = (string) Str::uuid();
        $storedFilename = "{$uuid}.{$ext}";

        $subfolder = $visitId ? "visits/{$visitId}" : 'general';
        $path = "media/{$effectiveTenantId}/cases/{$case->getKey()}/{$subfolder}/{$storedFilename}";

        // Generate S3 temporary upload URL via Flysystem AWS S3 adapter (uses temporary_url config if set)
        $presigned = Storage::disk($this->mediaDiskName())->temporaryUploadUrl(
            $path,
            now()->addMinutes(15),
            ['ContentType' => $effectiveContentType]
        );

        $uploadUrl = $presigned['url'];
        $headers = [];
        $hasContentTypeHeader = false;
        if (! empty($presigned['headers'])) {
            foreach ($presigned['headers'] as $headerKey => $headerVal) {
                $headers[$headerKey] = is_array($headerVal) ? implode(', ', $headerVal) : (string) $headerVal;
                if (strtolower((string) $headerKey) === 'content-type') {
                    $hasContentTypeHeader = true;
                }
            }
        }
        if (! $hasContentTypeHeader) {
            $headers['Content-Type'] = $effectiveContentType;
        }

        $fileUrl = Image::buildUrlForKey($path);

        return [
            'upload_url' => $uploadUrl,
            'file_url' => $fileUrl,
            'headers' => $headers,
            'key' => $path,
            'filename' => $storedFilename,
            'case_id' => (string) $case->getKey(),
            'visit_id' => $visitId,
        ];
    }

    /**
     * Confirm a completed object-storage direct upload and record the Image metadata in MySQL.
     */
    public function confirmUpload(
        ClinicalCase $case,
        string $fileUrl,
        ?string $visitId = null,
        ?string $title = null,
        ?int $fileSizeBytes = null,
        ?string $mimeType = 'image/webp',
        ?string $imageId = null,
        string $category = 'clinical'
    ): Image {
        $key = Image::extractStorageKey($fileUrl);
        $tenantModel = $this->resolveFreshTenant();
        $effectiveTenantId = $tenantModel?->id ?? 'default';
        $expectedPrefix = "media/{$effectiveTenantId}/cases/{$case->getKey()}/";

        if ($key === null || str_contains($key, '..') || ! str_starts_with($key, $expectedPrefix)) {
            throw ValidationException::withMessages([
                'file_url' => [__('The media file path does not belong to this tenant or case.')],
            ]);
        }

        $disk = Storage::disk($this->mediaDiskName());
        if (! $disk->exists($key)) {
            throw ValidationException::withMessages([
                'file_url' => [__('The uploaded media file does not exist in storage.')],
            ]);
        }

        $actualSizeBytes = (int) $disk->size($key);
        $alreadyRecorded = Image::query()->where('url', $key)->exists();

        if (! $alreadyRecorded && $tenantModel !== null && $actualSizeBytes > 0 && ! $tenantModel->hasStorageAvailable($actualSizeBytes)) {
            $disk->delete($key);

            throw ValidationException::withMessages([
                'file_url' => [__('Clinic storage quota exceeded. Please free up space or upgrade your plan.')],
            ]);
        }

        $imageableType = $visitId ? 'visits' : 'cases';
        $imageableId = $visitId ?? (string) $case->getKey();

        $image = Image::query()->updateOrCreate(
            ['url' => $key],
            [
                'id' => $imageId ?? (string) Str::uuid(),
                'imageable_type' => $imageableType,
                'imageable_id' => $imageableId,
                'title' => $title ?? 'Diagnostic Image',
                'category' => $category,
                'mime_type' => $mimeType ?? 'image/webp',
                'file_size_bytes' => $actualSizeBytes,
            ]
        );

        if ($tenantModel && $image->wasRecentlyCreated && $actualSizeBytes > 0) {
            $this->recordStorageDelta($tenantModel, $actualSizeBytes);
        }

        return $image;
    }

    /**
     * Permanently delete an image from object storage and database.
     */
    public function deleteImage(Image $image): void
    {
        $path = $image->storageKey();
        if ($path !== null) {
            Storage::disk($this->mediaDiskName())->delete($path);
        }

        $tenantModel = $this->resolveFreshTenant();
        if ($tenantModel && ($image->file_size_bytes ?? 0) > 0) {
            $this->recordStorageDelta($tenantModel, -(int) $image->file_size_bytes);
        }

        $image->delete();
    }

    /**
     * Load image bytes from S3 and encode as a base64 data URI for secure offline PDF rendering.
     */
    public function toDataUri(Image $image): ?string
    {
        $mime = $image->mime_type ?: 'image/jpeg';
        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        $path = $image->storageKey();
        if ($path === null) {
            return null;
        }

        try {
            $bytes = Storage::disk($this->mediaDiskName())->get($path);
            if ($bytes === null || $bytes === '') {
                return null;
            }

            return "data:{$mime};base64,".base64_encode($bytes);
        } catch (\Throwable) {
            return null;
        }
    }
}
