# Client Attachments (Images & PDF)

- **Trello Card**: `#23` — `اضافة ملحقات للعميل` (`6b36a90f01c3b44056d8f4cf`)
- **Backend/Web Branch**: `feat/client-attachments`
- **Mobile Branch**: `feat/client-attachments`
- **Status**: Completed (Verified)

---

## 1. Scope & Architecture
Allow clinics to attach, view, and delete **Images** (`jpg`, `jpeg`, `png`, `webp`) and **PDF documents** (`pdf`) directly on a **Client** profile across Web Portal, REST API, and Mobile (offline-first queue + online sync).

- **Storage & Database Reuse**: Reuses the existing polymorphic `images` tenant table (`imageable_type = 'clients'`, `imageable_id = client.id`, `category = 'client_attachment'`) and `MediaService` (MinIO S3 / Cloudflare R2).
- **Quota Enforcement**: All uploads go through `MediaService::uploadForClient()` -> `uploadForModel()`, enforcing `tenants.storage_limit_bytes` (`422` if exceeded) and updating `tenants.storage_used_bytes` + invalidating `TenantManager` cache on upload and delete.

---

## 2. Backend Contracts
### Models & Services
- `App\Models\Client::attachments(): MorphMany` -> `$this->morphMany(Image::class, 'imageable')`.
- `App\Services\Media\MediaService`:
  - `uploadForClient(Client $client, UploadedFile $file, ?string $title = null, ?string $tenantId = null, string $errorKey = 'file'): Image`
  - `belongsToClient(Image $image, Client $client): bool`
- `App\Http\Requests\Client\UploadClientAttachmentRequest`:
  - `file`: `required|file|mimes:jpg,jpeg,png,webp,pdf|max:20480`
  - `title`: `nullable|string|max:191`

### REST API (`/api/v1`)
- `GET /api/v1/clients/{client}/attachments` -> `200 { data: Image[] }`
- `POST /api/v1/clients/{client}/attachments` -> `201 { message, data: Image }` (`422` on invalid file or storage quota exceeded)
- `DELETE /api/v1/clients/{client}/attachments/{image}` -> `200 { message }` (`404` if image does not belong to `{client}`)

### Web Portal (`/portal`)
- `GET /portal/clients/{client}` -> passes `attachments` prop (`ImageTransformer::items(...)`)
- `POST /portal/clients/{client}/attachments` (`portal.clients.attachments.store`)
- `DELETE /portal/clients/{client}/attachments/{image}` (`portal.clients.attachments.destroy`)

---

## 3. Mobile Parity (`vet-manager-mobile`)
- **Package**: `file_picker` added to `pubspec.yaml` for PDF selection alongside `image_picker` (camera/gallery) and `printing` (PDF viewing/sharing).
- **Drift Schema v10**: `MediaUploadQueueTable` gains nullable `clientId` (`client_id TEXT REFERENCES clients(id)`).
- **Entity**: `DiagnosticImageEntity` gains `isPending` (`bool`) and `isPdf` getter.
- **Repository (`IMediaRepository` / `MediaRepositoryImpl`)**:
  - `getAttachmentsForClient(clientId)` (merges local queue + `GET /clients/$clientId/attachments`)
  - `uploadClientAttachment(...)` (compresses images to WebP; hashes & persists PDFs; posts multipart to `POST /clients/$clientId/attachments`; cleans up local row on `422`; falls back to `pending` when offline)
  - `deleteClientAttachment(clientId, attachmentId)`
  - `downloadAttachmentBytes(attachment)` (fetches presigned URLs via clean `Dio` without auth header conflicts)
- **UI**:
  - `ClientAttachmentSheet` (Camera, Gallery, PDF + optional title + progress)
  - `ClientDetailScreen` attachments section (image preview -> `PhotoViewerScreen`, PDF preview -> `Printing.layoutPdf`, delete confirmation dialog)

---

## 4. Localization & Verification
- Web: `lang/en.json` & `lang/ar.json` parity verified by `TranslationCompletenessTest`.
- Mobile: `lib/l10n/app_en.arb` & `lib/l10n/app_ar.arb` + `flutter gen-l10n`.
- Backend Tests: `tests/Feature/ClientAttachmentsTest.php`.
- Mobile Tests: `test/features/clients_patients/client_attachments_test.dart`, `flutter analyze`, `flutter test`.
