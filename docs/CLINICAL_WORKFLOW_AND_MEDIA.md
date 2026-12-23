# VetManager Backend — Clinical Hierarchy & MinIO S3 Media Integration

> **Notice for Developers & AI Agents**:
> This document specifies the backend architectural contract for Clinical Cases, Visits, and MinIO S3 Media Storage in **VetManager Laravel**. Any AI assistant or developer working on the API or web admin MUST follow these specifications.

---

## 1. Relational Model & Hierarchy

The backend implements the strict 3-tier clinical record model:

```
Tenant
  └── Patient (Animal Profile)
        └── ClinicalCase (Medical Problem Umbrella: e.g. "Leg Fracture")
              ├── Visit 1 (Initial Consultation Encounter)
              │     ├── ClinicalProgressNote (type: 'soap')
              │     ├── DoseAdministration (High-precision pharmacy inventory usage)
              │     └── Images (Polymorphic: imageable_type = 'visits', imageable_id = visit_id)
              │
              ├── Visit 2 (Follow-up Checkup Encounter)
              │     └── Images (Post-treatment X-Rays/Photos)
              │
              └── Visit N (Discharge)
```

---

## 2. MinIO S3 Architecture & Presigned URLs

### 2.1 Storage Configuration (MinIO Local & Cloudflare R2 Production)
All media files (radiographs, ultrasound, cytology, wound photos) and clinic branding logos are strictly stored on S3-compatible object storage (**MinIO** locally or **Cloudflare R2** in production). Local disk storage (`public` disk / `storage:link`) is **strictly prohibited**.

- **Configured Media Disk**: `config('filesystems.media_disk', 's3')` via `MEDIA_DISK` (default `s3`).
- **Signed Read URLs (Private Buckets)**: Controlled by `MEDIA_SIGNED_URLS` (`true`/`false`) and `MEDIA_SIGNED_URL_TTL` (default `30` minutes). When enabled, `Image::url` and `ClinicSettings::logoUrl()` dynamically emit presigned `GET` URLs via `Storage::disk($disk)->temporaryUrl()`.
- **Local Emulator Presign Override**: Controlled by `AWS_TEMPORARY_URL` on the `s3` disk (e.g., `http://10.0.3.2:9000` for Android emulator) so Laravel signs presigned URLs natively without post-sign host string replacement.
- **Relative Key Persistence**: `images.url` stores the relative storage key (`media/{tenant_id}/...`) rather than an environment-specific full URL. `Image::extractStorageKey()` and the `Image::url` accessor resolve managed keys (and legacy MinIO/tunnel URLs) dynamically at read time while passing external URLs through unchanged.
- **S3 Object Path Convention**:
  ```
  media/{tenant_id}/cases/{case_id}/visits/{visit_id}/{uuid}.{ext}
  ```

### 2.2 Presigned Direct Upload Pipeline
To eliminate server CPU/memory bottlenecks from binary photo streaming, clients upload directly to MinIO / Cloudflare R2 via AWS Signature v4 Presigned URLs:

#### Endpoint 1: Request Presigned URL
`POST /api/v1/cases/{caseId}/media/presigned-url`

- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
- **Request Body & Validation**:
  - `filename`: required; extension must be in `jpg, jpeg, png, webp, pdf` (disallowed extensions such as `.svg` or `.html` are rejected with `422`).
  - `content_type`: optional (defaults to `image/webp`); must be in `image/jpeg, image/png, image/webp, application/pdf`.
  ```json
  {
    "filename": "xray_foreleg.webp",
    "content_type": "image/webp",
    "visit_id": "019313ea-7e23-7000-8000-000000000001",
    "title": "Lateral Forelimb Radiograph"
  }
  ```
- **Response**:
  ```json
  {
    "message": "Presigned MinIO S3 upload URL generated successfully.",
    "data": {
      "upload_url": "https://<account>.r2.cloudflarestorage.com/vet-media/media/...?...X-Amz-Signature=...",
      "file_url": "https://media.example.com/media/...",
      "headers": {
        "Content-Type": "image/webp"
      },
      "key": "media/...",
      "filename": "uuid.webp"
    }
  }
  ```
- **Offline-First Tolerance**:
  - The route authorizes via the parent `{caseId}`.
  - If `visit_id` was created offline on mobile and does not yet exist in MySQL, the endpoint still issues the presigned S3 URL without returning a 404!

#### Endpoint 2: Direct Binary PUT Stream (Client to MinIO / R2)
The mobile app streams binary bytes directly to `upload_url`:
- **HTTP Method**: `PUT`
- **Headers**: `Content-Type` matching the signed header returned in `headers` (stripped of `Host` and deduplicated in `R2DirectUploader`), plus `Content-Length: <bytes>`.
- **Mobile Offline Cache**: `CachedNetworkImage` and `CachedNetworkImageProvider` use `cacheKey: image.id` so cached images remain valid even when `MEDIA_SIGNED_URLS=true` rotates query signatures.

#### Endpoint 3: Confirm Upload
`POST /api/v1/cases/{caseId}/media/confirm`

- **Request Body**:
  ```json
  {
    "file_url": "media/{tenant_id}/cases/{case_id}/visits/{visit_id}/uuid.webp",
    "visit_id": "019313ea-7e23-7000-8000-000000000001",
    "image_id": "019313ea-...",
    "title": "Lateral Forelimb Radiograph",
    "file_size_bytes": 1048576,
    "mime_type": "image/webp"
  }
  ```
- **Security & Quota Enforcement**:
  - Extracts the storage key via `Image::extractStorageKey($fileUrl)` and rejects path traversal (`..`) or any key outside `media/{tenant_id}/cases/{case_id}/` (`422`).
  - Verifies existence in object storage (`exists($key)`), reads the authoritative byte size directly from S3/R2 (`size($key)`), persists the relative `$key` in `images.url`, and increments `tenants.storage_used_bytes` only when newly created (idempotent on retries).

---

## 3. Database Schema Reference

### `clients` & `patients` Tables
- `is_placeholder` (boolean, default `false`): Flags auto-provisioned entities created offline as placeholders until full entity records arrive.

### `cases` Table
- `id` (UUID v7, primary key)
- `tenant_id` (UUID foreign key)
- `case_number` (string, e.g. `CAS-2026-0042`)
- `patient_id` (UUID foreign key)
- `chief_complaint` (text)
- `priority` (enum: `routine`, `urgent`, `critical`)
- `status` (enum: `open`, `in_progress`, `closed`)
- `is_placeholder` (boolean, default `false`)
- `admitted_at`, `discharged_at` (timestamps)

### `visits` Table
- `id` (UUID v7, primary key)
- `tenant_id` (UUID foreign key)
- `case_id` (UUID foreign key to `cases`)
- `patient_id` (UUID foreign key to `patients`)
- `title` (string, e.g. "Initial Consultation", "Follow-up Visit")
- `visit_type` (enum: `consultation`, `follow_up`, `emergency`, `surgery`)
- `status` (enum: `open`, `completed`, `cancelled`)
- `is_signed` (boolean)
- `signed_at` (timestamp, set strictly server-side on signing)
- `signed_by` (string, UUID of authenticated user, set strictly server-side on signing)
- `visit_date` (timestamp)

### `dose_administrations` Table
- `id` (UUID v7, primary key)
- `tenant_id` (UUID foreign key)
- `case_id` (UUID foreign key to `cases`)
- `visit_id` (UUID foreign key to `visits`, nullable, cascade on delete)
- `product_id` (UUID foreign key)
- `dose_amount_base_units` (decimal)
- `route_administered` (string)
- `administered_at` (timestamp)

### `medication_orders` Table (Level 2 Case Medication Courses)
- `id` (UUID, primary key)
- `case_id` (UUID foreign key to `cases`)
- `patient_id` (UUID foreign key to `patients`)
- `product_id` (UUID foreign key to `inventory_products`)
- `prescribed_by_user_id` (UUID foreign key to `users`)
- `dose_amount_base_units` (decimal 12,4)
- `route` (string, nullable)
- `frequency` (enum: `once`, `q6h`, `q8h`, `q12h`, `q24h`, `q48h`)
- `interval_hours`, `duration_days`, `total_doses` (unsigned small integers)
- `started_at` (timestamp — anchored to Dose #1 administration time `T0`)
- `status` (enum: `active`, `completed`, `discontinued`)
- `discontinued_at`, `discontinued_by_user_id`, `discontinuation_reason`, `instructions`

### `scheduled_doses` Table (MAR Schedule Rows)
- `id` (UUID, primary key)
- `medication_order_id` (UUID foreign key to `medication_orders`, cascade on delete)
- `case_id`, `patient_id`, `product_id` (UUID foreign keys)
- `sequence_number` (unsigned small integer)
- `scheduled_at` (timestamp — `T0 + (sequence_number - 1) * interval_hours`)
- `status` (enum: `pending`, `administered`, `skipped`, `cancelled`)
- `dose_administration_id` (UUID nullable foreign key to `dose_administrations`; null until administered)
- `administered_at`, `administered_by_user_id`, `skipped_at`, `skipped_by_user_id`, `skip_reason`, `reminder_sent_at`

### `medication_reminder_logs` Table
- `id` (UUID, primary key)
- `user_id` (UUID foreign key to `users`)
- `reminder_date` (date), `slot_time` (HH:MM), `sent_at` (timestamp) — prevents duplicate shift digest notifications.

### `sync_mutation_receipts` Table
- `id` (UUID v7, primary key)
- `tenant_id` (UUID foreign key)
- `idempotency_key` (string, unique)
- `mutation_id` (string, indexed)
- `entity_type` (string)
- `entity_id` (string, nullable)
- `user_id` (UUID, nullable)
- `batch_id` (UUID, nullable)
- `created_at` (timestamp)

### `images` Table (Polymorphic)
- `id` (UUID primary key)
- `imageable_type` (string: `'visits'` or `'cases'`)
- `imageable_id` (string: `visit_id` or `case_id`)
- `url` (string: MinIO canonical S3 URL)
- `title` (string)
- `file_size_bytes` (integer)
- `mime_type` (string)

---

## 4. Visit CRUD API Specifications

### 4.1 List Visits for Case
`GET /api/v1/cases/{caseId}/visits`
- **Response**: List of visits belonging to this clinical case ordered by `visit_date DESC`.

### 4.2 Create Visit
`POST /api/v1/cases/{caseId}/visits`
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
  - `Idempotency-Key: <uuid_v7>`
- **Request Body**:
  ```json
  {
    "title": "Initial Consultation",
    "visit_type": "consultation",
    "visit_date": "2026-11-10T14:30:00Z",
    "reason_for_visit": "Persistent limping on right foreleg"
  }
  ```
- **Validation**:
  - `title`: `required|string|max:255`
  - `visit_type`: `required|string|in:consultation,follow_up,emergency,surgery`
  - `visit_date`: `nullable|date`
  - `reason_for_visit`: `nullable|string`
- **Response `201 Created`**: Returns created `VisitTransformer` payload.

### 4.3 Get Visit Details
`GET /api/v1/visits/{visitId}`
- **Response `200 OK`**: Returns visit details, SOAP progress notes, doses administered, and attached MinIO images.

### 4.4 Update Visit Details
`PUT /api/v1/visits/{visitId}`
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
  - `Idempotency-Key: <uuid_v7>`
- **Request Body**:
  ```json
  {
    "title": "Follow-up Checkup & Suture Removal",
    "visit_type": "follow_up",
    "reason_for_visit": "Splint removal and wound assessment"
  }
  ```
- **Constraint & Security**:
  - Cannot modify a visit once it has been signed and locked (`is_signed = true`). Any update attempt returns `422 Unprocessable Content`.
  - Client-supplied `signed_by` and `signed_at` fields are strictly ignored/stripped by `UpdateVisitRequest`. When `is_signed` transitions to `true`, the server securely assigns `signed_at = now()` and `signed_by = (string) $actor->id`.
  - **Clinical Immutability Invariant**: Progress notes (`ClinicalProgressNote`) and dose administrations (`DoseAdministration`) belonging to a signed visit cannot be modified, moved to another visit (`visit_id`), or deleted. New notes or doses cannot be attached to an already signed visit.
- **Response `200 OK`**: Returns updated visit object.

---

## 5. Universal 3-Level Edit Capabilities

| Level | Entity | Modifiable Attributes | Endpoint | Lock / Immutability Rule |
| :--- | :--- | :--- | :--- | :--- |
| **Level 1** | **Patient Profile** | Name, species, breed, DOB, weight, microchip, allergies JSON, client owner | `PUT /api/v1/patients/{id}` | Editable at any time |
| **Level 2** | **Clinical Case** | Chief complaint, provisional/final diagnoses, triage priority, encounter status | `PUT /api/v1/cases/{id}` | Editable at any time; preserves medical umbrella history |
| **Level 3** | **Visit Encounter** | Title, visit type, reason for visit | `PUT /api/v1/visits/{id}` | Editable only BEFORE record signing; permanently locked upon signing |

---

## 6. Bidirectional Sync Engine Parity

  - **Delta Pull (`GET /api/v1/sync/pull`)**:
    - `SyncController.php` queries `visits`, `medication_orders`, `scheduled_doses`, and other domain entities modified since `since` timestamp, and includes `clinic_settings` reminder configuration (`notify_on_medication_due`, `medication_reminder_lead_minutes`, `medication_reminder_times`).
    ```php
    'visits' => Visit::where('tenant_id', $tenantId)
        ->where('updated_at', '>', $since)
        ->get()
    ```
- **Mutation Ingestion (`POST /api/v1/sync/push`)**:
  - `ProcessSyncMutationsJob.php` processes mutation batches asynchronously.
  - **Savepoint Isolation**: Each individual mutation is wrapped inside a dedicated database transaction savepoint (`DB::transaction(...)`). If an invalid mutation throws an exception, it rolls back only its own savepoint, isolating failures and preventing blast-radius cascade across the batch chunk.
  - **Transactional Idempotency**: Deduplication keys are committed to the `sync_mutation_receipts` table inside the tenant database in the exact same transaction/savepoint as the mutation data, preventing phantom deduplication on rollback.
  - **Offline Self-Healing Fallback & Placeholders**: If an offline client pushes an entity referencing missing parent entities (e.g., patient missing client, or visit missing case), the ingestion job automatically provisions umbrella placeholder records with `is_placeholder = true`. When real entity records arrive, `is_placeholder` is cleared to `false`.
  - **Clinical Immutability Enforcement**: The sync job rejects any mutation attempting to modify or delete clinical progress notes or dose administrations belonging to a signed/locked visit, or assign notes/doses to a signed visit. Client-supplied signing timestamps and identities on visits and notes are stripped in favor of the authenticated user's ID and server time.
  - **Private Scoped Realtime Broadcasting**: When the mutation batch completes, `SyncBatchCompletedEvent` is broadcast exclusively over a private channel scoped to the tenant and user: `tenant.{tenantId}.user.{userId}`.

---

## 7. Clinic Service Catalog & Daily/Weekly Clinical Care Plan

- **Service Catalog (`clinic_services`)**: Stores standardized clinic procedures (`name`, `code`, `category` via `ClinicServiceCategory`, `default_price`, `is_active`, `description`).
- **Clinical Care Tasks (`clinical_care_tasks`)**: Case-level scheduled clinical care tasks (e.g., wound dressing change, suture removal, clinical recheck) with optional `clinic_service_id`, snapshotted `unit_price` and `category`, recurrence (`once`, `daily`, `every_2_days`, `every_3_days`, `weekly`), `due_date`, `due_time`, `status` (`pending`, `completed`, `skipped`, `cancelled`), `linked_visit_id`, and `completion_notes`.
- **Zero-Dollar Invoice Transparency Rule**: Every `completed` care task is eligible for future invoicing at its snapshotted `unit_price` (even `0.00`, displayed as `Free / Included`); `pending`, `skipped`, and `cancelled` tasks never enter invoices.
- **Auto-Cancel on Case Close/Discharge**: Updating a case's status to `closed` or `discharged` (`UpdateCaseAction` / Mobile `ClinicalCaseDao.updateCaseStatus`) automatically cancels all `pending` care tasks on that case while preserving `completed` history.
- **Daily & Weekly Clinical Plan Aggregation (`ClinicalPlanQueryService` / `CarePlanDao`)**: Groups due items by `case_id` for a selected day inside a Saturday–Friday weekly strip with case count badges, combining `clinical_care_tasks`, open scheduled `visits` (`is_signed = false`), `reproductive_cases.next_visit_date`, and a lightweight `pending_medication_doses_count` badge.
- **Offline Sync & Reminders**: Both `clinic_services` and `clinical_care_tasks` are registered in `SyncController` (delta pull) and `ProcessSyncMutationsJob` (push ingestion) and mirrored in Mobile Drift v9 (`ClinicServicesTable`, `ClinicalCareTasksTable`, `CarePlanDao`, `CarePlanReminderService`). `SendCarePlanRemindersCommand` sends daily shift digests when `ClinicSettings::$notify_on_care_plan_due` is enabled.

