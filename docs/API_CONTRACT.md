# VetManager: Complete RESTful API Specification (v1)

| Document Metadata | Specification Detail |
| :--- | :--- |
| **System** | VetManager (Multi-Tenant B2B SaaS for Veterinary Clinics & Hospitals) |
| **Status** | Production-Grade API Contract Specification (v1.0.0) |
| **Protocol** | RESTful HTTPS, JSON API, Bearer Token Authentication |
| **Base URL** | `https://api.vetmanager.io/api/v1` (or `https://{tenant-slug}.vetmanager.io/api/v1`) |
| **Document Path** | `/docs/API_CONTRACT.md` |

---

## 1. Global API Invariants & Conventions

### 1.1 Standard HTTP Headers
Every incoming API request must adhere to standard HTTP header specifications:

| Header Name | Type | Requirement | Description |
| :--- | :--- | :--- | :--- |
| `Content-Type` | `string` | Required on `POST`/`PUT`/`PATCH` | Must be `application/json` |
| `Accept` | `string` | Required | Must be `application/json` |
| `Authorization` | `string` | Required (except public auth) | `Bearer <sanctum_personal_access_token>` |
| `X-Tenant-ID` | `string` | Required (if not using subdomain) | Clinic UUID or slug (e.g. `alpha-pet-hospital`) |
| `Idempotency-Key` | `string` | Required on financial/stock/dose mutations | Client-generated UUID v4/v7 to prevent replay execution |
| `X-Client-Version`| `string` | Optional / Recommended | Flutter app semver (e.g. `1.4.2+102`) |
| `X-Device-ID` | `string` | Optional | Unique hardware identifier for audit logs |

### 1.2 Idempotency Replay Mechanics
When `Idempotency-Key` is provided on standard REST endpoints:
1. The server checks Redis cache key `idempotency:{tenant_id}:{key}`.
2. If currently executing, returns `409 Conflict` with `error_code: "MUTATION_IN_PROGRESS"`.
3. If previously executed within 24 hours, returns the cached HTTP status code and response payload with header:
   ```http
   Idempotent-Replay: true
   ```
4. If new, executes the database transaction, persists the `idempotency_key` in the database, caches the response in Redis for 86,400 seconds (24 hours), and returns the new resource.

*Note for Sync Push Batch Mutations*: Offline sync push mutations (`/api/v1/sync/push`) do not rely on Redis for idempotency; they commit receipts directly into the tenant's `sync_mutation_receipts` table within the same database transaction/savepoint as the mutation itself, guaranteeing that rollbacks roll back the idempotency record simultaneously.

### 1.3 Standard Response Formats

#### Success Envelope (Single Resource / Mutation)
```json
{
  "success": true,
  "data": {
    "id": "018f4a1c-9210-7212-a19e-e8c105658b10",
    "type": "dose_administration",
    "attributes": { ... }
  },
  "meta": {
    "timestamp": "2026-10-13T20:45:00.000000Z"
  }
}
```

#### Success Envelope (Paginated List)
```json
{
  "success": true,
  "data": [
    { ... },
    { ... }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 5,
    "per_page": 25,
    "total": 112,
    "timestamp": "2026-10-13T20:45:00.000000Z"
  },
  "links": {
    "first": "https://api.vetmanager.io/api/v1/cases?page=1",
    "last": "https://api.vetmanager.io/api/v1/cases?page=5",
    "prev": null,
    "next": "https://api.vetmanager.io/api/v1/cases?page=2"
  }
}
```

#### Standard Error Envelope
```json
{
  "success": false,
  "error_code": "INSUFFICIENT_STOCK",
  "message": "Available stock (1.2000 ml) is insufficient for required dose (2.5000 ml).",
  "errors": {
    "dose_amount_base_units": [
      "The requested quantity exceeds available physical stock in opened and sealed batches."
    ]
  },
  "timestamp": "2026-10-13T20:45:00.000000Z",
  "trace_id": "req_018f4a21-99af-7182-b7e1-aa11b819f4d1"
}
```

---

## 2. Authentication & Tenant Identity

### 2.1 Resolve Tenant
Resolves clinic identity, branding, and status from clinic slug or custom domain before presenting the login screen.

- **Method**: `POST`
- **Path**: `/api/v1/auth/resolve-tenant`
- **Auth**: Public (No token required)
- **Request Body**:
```json
{
  "identifier": "alpha-pet-hospital"
}
```
- **Validation**:
  * `identifier`: `required|string|max:191`
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": {
    "tenant_id": "018f4a00-1111-7000-8000-000000000001",
    "name": "Alpha Pet Hospital & Equine Center",
    "slug": "alpha-pet-hospital",
    "custom_domain": "clinic.alphavet.com",
    "status": "active",
    "currency": "USD",
    "timezone": "America/New_York",
    "branding": {
      "logo_url": "https://cdn.vetmanager.io/assets/alpha-logo.png",
      "primary_color": "#1E3A8A"
    }
  }
}
```
- **Error `404 Not Found`**:
```json
{
  "success": false,
  "error_code": "TENANT_NOT_FOUND",
  "message": "No active veterinary practice matched the provided identifier."
}
```

---

### 2.2 Staff Login
Authenticates a clinic employee against the resolved tenant database and issues a scoped Sanctum personal access token.

- **Method**: `POST`
- **Path**: `/api/v1/auth/login`
- **Headers**: `X-Tenant-ID: {tenant_uuid_or_slug}`
- **Request Body**:
```json
{
  "email": "dr.smith@alphavet.com",
  "password": "CorrectHorseBatteryStaple123!",
  "device_name": "Field-iPad-Pro-A485"
}
```
- **Validation**:
  * `email`: `required|email`
  * `password`: `required|string|min:8`
  * `device_name`: `required|string|max:100`
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": {
    "token": "1|8f9a2b4c6d8e0f1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d7e8f9a0b1c2d3e4f5a",
    "token_type": "Bearer",
    "expires_at": "2026-11-12T20:45:00.000000Z",
    "user": {
      "id": "018f4a02-2222-7000-8000-000000000002",
      "first_name": "Sarah",
      "last_name": "Smith",
      "email": "dr.smith@alphavet.com",
      "license_number": "VET-NY-90214",
      "role": "field_doctor",
      "permissions": [
        "cases.view_assigned",
        "cases.create",
        "progress_logs.create",
        "medications.prescribe",
        "medications.administer",
        "inventory.consume",
        "media.upload",
        "sync.offline_push"
      ]
    },
    "tenant": {
      "id": "018f4a00-1111-7000-8000-000000000001",
      "name": "Alpha Pet Hospital & Equine Center",
      "slug": "alpha-pet-hospital"
    }
  }
}
```
- **Error `401 Unauthorized`**:
```json
{
  "success": false,
  "error_code": "INVALID_CREDENTIALS",
  "message": "The provided email or password does not match clinic records."
}
```

---

### 2.3 Get Authenticated Profile (`/me`)
Returns the authenticated clinician's role, permissions, and active storage quota snapshot.

- **Method**: `GET`
- **Path**: `/api/v1/auth/me`
- **Headers**:
  * `Authorization: Bearer {token}`
  * `X-Tenant-ID: {tenant_id}`
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": {
    "user": {
      "id": "018f4a02-2222-7000-8000-000000000002",
      "first_name": "Sarah",
      "last_name": "Smith",
      "role": "field_doctor",
      "email": "dr.smith@alphavet.com"
    },
    "clinic_storage": {
      "total_allocated_bytes": 10737418240,
      "current_usage_bytes": 4124981024,
      "usage_percentage": 38.41,
      "warning_active": false
    }
  }
}
```

---

## 3. Clients & Patients Lifecycle

### 3.1 List Clients
- **Method**: `GET`
- **Path**: `/api/v1/clients`
- **Query Parameters**:
  * `client_type`: `individual`, `farm_manager`, `livestock_enterprise`
  * `search`: string (matches name, phone, email, tax ID)
  * `page`: integer (default 1)
  * `per_page`: integer (default 25)
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": [
    {
      "id": "018f4a05-3333-7000-8000-000000000005",
      "client_type": "farm_manager",
      "name": "Oakridge Equine & Cattle Farm",
      "contact_person": "Robert Jenkins",
      "phone_primary": "+1-555-019-2831",
      "phone_secondary": "+1-555-019-2832",
      "email": "rjenkins@oakridgefarms.com",
      "tax_vat_number": "AGRI-992182-US",
      "physical_address": "8421 Old Pasture Rd, Lexington, KY",
      "gps_latitude": 38.0405837,
      "gps_longitude": -84.5037164,
      "active_patients_count": 48,
      "created_at": "2026-01-15T10:00:00.000000Z"
    }
  ],
  "meta": { "total": 1 }
}
```

---

### 3.2 Create Client
- **Method**: `POST`
- **Path**: `/api/v1/clients`
- **Request Body**:
```json
{
  "client_type": "farm_manager",
  "name": "Bluegrass Breeding Stables",
  "contact_person": "Marcus Vance",
  "phone_primary": "+1-555-022-8811",
  "email": "marcus@bluegrassbreeding.com",
  "tax_vat_number": "VAT-US-881920",
  "physical_address": "1200 Derby Lane, Louisville, KY",
  "gps_latitude": 38.252677,
  "gps_longitude": -85.758456,
  "notes": "Biosecurity gate code: #4092. Clean truck tires at wash bay."
}
```
- **Validation**:
  * `client_type`: `required|in:individual,farm_manager,livestock_enterprise`
  * `name`: `required|string|max:191`
  * `phone_primary`: `required|string|max:32`
  * `email`: `nullable|email|max:191`
  * `gps_latitude`: `nullable|numeric|between:-90,90`
  * `gps_longitude`: `nullable|numeric|between:-180,180`
- **Response `201 Created`**: Returns created client object.

---

### 3.3 List Patients
- **Method**: `GET`
- **Path**: `/api/v1/patients`
- **Query Parameters**:
  * `client_id`: UUID
  * `species`: string (e.g. `Canine`, `Equine`, `Bovine`)
  * `search`: string (matches name, microchip, ear tag, passport)
  * `status`: `active`, `deceased`, `transferred`
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": [
    {
      "id": "018f4a08-4444-7000-8000-000000000008",
      "client_id": "018f4a05-3333-7000-8000-000000000005",
      "name_or_tag": "Thunderbolt Flight",
      "species": "Equine",
      "breed": "Thoroughbred",
      "gender": "intact_male",
      "date_of_birth": "2021-04-12",
      "is_approximate_age": false,
      "microchip_number": "985141002938192",
      "ear_tag_id": null,
      "passport_number": "FEI-USA-90182",
      "coat_color_markings": "Bay with white blaze on forehead",
      "current_weight_kg": 512.450,
      "weight_recorded_at": "2026-10-10T09:30:00.000000Z",
      "status": "active"
    }
  ]
}
```

---

### 3.4 Create Patient
- **Method**: `POST`
- **Path**: `/api/v1/patients`
- **Request Body**:
```json
{
  "client_id": "018f4a05-3333-7000-8000-000000000005",
  "name_or_tag": "Barn Tag #B-402",
  "species": "Bovine",
  "breed": "Angus Cross",
  "gender": "intact_female",
  "date_of_birth": "2023-02-18",
  "is_approximate_age": false,
  "ear_tag_id": "US-KY-402-991",
  "microchip_number": null,
  "current_weight_kg": 645.200,
  "coat_color_markings": "Solid black"
}
```
- **Validation**:
  * `client_id`: `required|uuid|exists:tenant.clients,id`
  * `name_or_tag`: `required|string|max:100`
  * `species`: `required|string|max:64`
  * `gender`: `required|in:intact_male,neutered_male,intact_female,spayed_female,unknown`
  * `microchip_number`: `nullable|string|max:32|unique:tenant.patients,microchip_number`
  * `current_weight_kg`: `nullable|numeric|between:0.001,5000.000`
- **Response `201 Created`**: Returns created patient object.

---

## 4. Clinical Cases & Immutable Timeline Logs

### 4.1 List Cases
- **Method**: `GET`
- **Path**: `/api/v1/cases`
- **Query Parameters**:
  * `status`: `open`, `under_observation`, `critical_care`, `discharged`, `closed`
  * `case_type`: `inpatient`, `outpatient`, `field_farm_visit`
  * `assigned_to_me`: `boolean` (filters by authenticated doctor)
  * `patient_id`: UUID
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": [
    {
      "id": "018f4a10-5555-7000-8000-000000000010",
      "case_number": "CAS-2026-00042",
      "case_type": "field_farm_visit",
      "status": "under_observation",
      "priority": "urgent",
      "chief_complaint": "Acute severe colic, pawing ground, elevated pulse",
      "admitted_at": "2026-10-13T14:20:00.000000Z",
      "patient": {
        "id": "018f4a08-4444-7000-8000-000000000008",
        "name_or_tag": "Thunderbolt Flight",
        "species": "Equine",
        "current_weight_kg": 512.450
      },
      "client": {
        "id": "018f4a05-3333-7000-8000-000000000005",
        "name": "Oakridge Equine & Cattle Farm",
        "phone_primary": "+1-555-019-2831"
      },
      "attending_veterinarian": {
        "id": "018f4a02-2222-7000-8000-000000000002",
        "name": "Dr. Sarah Smith"
      }
    }
  ]
}
```

---

### 4.2 Create Clinical Case
- **Method**: `POST`
- **Path**: `/api/v1/cases`
- **Headers**: `Idempotency-Key: {uuid}`
- **Request Body**:
```json
{
  "patient_id": "018f4a08-4444-7000-8000-000000000008",
  "case_type": "field_farm_visit",
  "priority": "urgent",
  "chief_complaint": "Acute colic with abdominal distention",
  "provisional_diagnosis": "Spasmodic / impaction colic"
}
```
- **Validation**:
  * `patient_id`: `required|uuid|exists:tenant.patients,id`
  * `case_type`: `required|in:inpatient,outpatient,field_farm_visit`
  * `priority`: `required|in:routine,urgent,emergency_critical`
  * `chief_complaint`: `required|string|max:255`
- **Response `201 Created`**: Returns created case object with generated `case_number`.

---

### 4.3 Get Case Chronological Timeline
Returns the immutable chronological feed merging progress notes, vital sign readings, administered dosages, diagnostic media, and surgical addenda.

- **Method**: `GET`
- **Path**: `/api/v1/cases/{id}/timeline`
- **Query Parameters**:
  * `order`: `asc` or `desc` (default `desc`)
  * `type`: optional filter (`soap_note`, `vital_signs`, `dose_administration`, `media_attachment`)
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": [
    {
      "id": "018f4a15-6666-7000-8000-000000000015",
      "entry_type": "clinical_progress_log",
      "log_type": "vital_signs",
      "logged_at": "2026-10-13T15:00:00.000000Z",
      "author": { "id": "018f4a02-2222-7000-8000-000000000002", "name": "Dr. Sarah Smith" },
      "vitals": {
        "temperature_celsius": 38.60,
        "heart_rate_bpm": 64,
        "respiratory_rate_bpm": 24,
        "mucosal_color": "pale",
        "capillary_refill_time_sec": 2.5,
        "systolic_bp_mmhg": 110,
        "diastolic_bp_mmhg": 70,
        "pain_score": 7,
        "recorded_weight_kg": 512.450
      },
      "soap": {
        "subjective": "Horse remains restless, persistent flank watching, slight sweating behind ears.",
        "objective": "Decreased borborygmi in all 4 quadrants. Nasogastric reflux yielded 1.5L net fluid.",
        "assessment": "Moderate pain refractory to initial sedation, probable large colon pelvic flexure impaction.",
        "plan": "Administer 1.1 mg/kg IV Flunixin meglumine. Maintain IV crystalloid infusion."
      },
      "is_immutable": true,
      "addenda": []
    },
    {
      "id": "018f4a16-7777-7000-8000-000000000016",
      "entry_type": "dose_administration",
      "administered_at": "2026-10-13T15:10:00.000000Z",
      "product_name": "Flunixin Meglumine 50 mg/ml",
      "dose_amount_base_units": 11.2500,
      "unit_of_measure": "ml",
      "route": "IV",
      "administered_by": "Dr. Sarah Smith",
      "is_controlled": false,
      "witnessed_by": null
    }
  ]
}
```

---

### 4.4 Append Daily Progress Log (SOAP / Vitals)
Creates an immutable progress log. The entry is legally locked at inception.

- **Method**: `POST`
- **Path**: `/api/v1/cases/{id}/timeline/logs`
- **Headers**: `Idempotency-Key: {uuid}`
- **Request Body**:
```json
{
  "log_type": "soap_note",
  "logged_at": "2026-10-13T16:30:00Z",
  "soap_subjective": "Horse is resting comfortably, borborygmi audible in right quadrants.",
  "soap_objective": "Heart rate decreased to 42 bpm. Gums moist and pink.",
  "soap_assessment": "Resolving spasmodic impaction.",
  "soap_plan": "Recheck in 4 hours. Offer small portion of soaked mash.",
  "temperature_celsius": 38.10,
  "heart_rate_bpm": 42,
  "respiratory_rate_bpm": 14,
  "mucosal_color": "pink",
  "capillary_refill_time_sec": 1.5,
  "pain_score": 1,
  "body_condition_score": 5
}
```
- **Validation**:
  * `log_type`: `required|in:soap_note,vital_signs,examination,triage_entry,surgical_note,nursing_care,discharge_summary`
  * `temperature_celsius`: `nullable|numeric|between:30.00,45.00`
  * `heart_rate_bpm`: `nullable|integer|between:10,350`
  * `mucosal_color`: `nullable|in:pink,pale,cyanotic,icteric,hyperemic,injected,muddy`
  * `capillary_refill_time_sec`: `nullable|numeric|between:0.5,10.0`
- **Response `201 Created`**: Returns created log with `is_immutable: true` and `signed_at` timestamp.

---

### 4.5 Append Addendum to Progress Log
Allows legal corrective addenda without modifying original clinical notes.

- **Method**: `POST`
- **Path**: `/api/v1/cases/{id}/timeline/logs/{log_id}/addenda`
- **Headers**: `Idempotency-Key: {uuid}`
- **Request Body**:
```json
{
  "soap_plan": "ADDENDUM Note: Rectal palpation re-performed at 16:45 confirms pelvic flexure evacuated.",
  "reason_for_addendum": "Supplemental physical examination finding omitted from initial SOAP submission."
}
```
- **Response `201 Created`**: Returns newly created child log with `addendum_to_log_id: {log_id}`.

---

### 4.6 Update Clinical Case
- **Method**: `PUT`
- **Path**: `/api/v1/cases/{caseId}`
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
  - `Idempotency-Key: <uuid_v7>`
- **Request Body**:
  ```json
  {
    "chief_complaint": "Persistent lameness on right foreleg, worsened after exercise",
    "provisional_diagnosis": "Distal metacarpal micro-fracture",
    "final_diagnosis": "Incomplete transverse fracture right third metacarpal bone",
    "priority": "urgent",
    "status": "under_observation"
  }
  ```
- **Validation**:
  - `chief_complaint`: `sometimes|string|max:255`
  - `priority`: `sometimes|in:routine,urgent,emergency_critical`
  - `status`: `sometimes|in:open,in_progress,under_observation,closed`
  - `provisional_diagnosis`: `nullable|string`
  - `final_diagnosis`: `nullable|string`
- **Response `200 OK`**: Returns updated clinical case object.

---

### 4.7 List Visits for Clinical Case
- **Method**: `GET`
- **Path**: `/api/v1/cases/{caseId}/visits`
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
- **Response `200 OK`**:
  ```json
  {
    "data": [
      {
        "id": "019313ea-7e23-7000-8000-000000000001",
        "case_id": "018f4a10-5555-7000-8000-000000000010",
        "patient_id": "018f4a08-4444-7000-8000-000000000008",
        "title": "Initial Consultation",
        "visit_type": "consultation",
        "status": "completed",
        "is_signed": true,
        "signed_at": "2026-11-10T15:00:00Z",
        "signed_by": "Dr. Sarah Smith",
        "visit_date": "2026-11-10T14:30:00Z",
        "reason_for_visit": "Acute severe limping after jumping fence",
        "notes_count": 1,
        "images_count": 2
      }
    ]
  }
  ```

---

### 4.8 Create Visit Under Clinical Case
- **Method**: `POST`
- **Path**: `/api/v1/cases/{caseId}/visits`
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
  - `Idempotency-Key: <uuid_v7>`
- **Request Body**:
  ```json
  {
    "title": "Follow-up Examination & Cast Removal",
    "visit_type": "follow_up",
    "visit_date": "2026-11-17T10:00:00Z",
    "reason_for_visit": "Check bone callus formation and remove fiberglass cast"
  }
  ```
- **Validation**:
  - `title`: `required|string|max:255`
  - `visit_type`: `required|string|in:consultation,follow_up,emergency,surgery`
  - `visit_date`: `nullable|date`
  - `reason_for_visit`: `nullable|string`
- **Response `201 Created`**: Returns created visit object.

---

### 4.9 Get Visit Details
- **Method**: `GET`
- **Path**: `/api/v1/visits/{visitId}`
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
- **Response `200 OK`**: Returns visit object with attached SOAP notes, dose administrations, and images.

---

### 4.10 Update Visit Details
- **Method**: `PUT`
- **Path**: `/api/v1/visits/{visitId}`
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
  - `Idempotency-Key: <uuid_v7>`
- **Request Body**:
  ```json
  {
    "title": "Follow-up & Splint Replacement",
    "visit_type": "follow_up",
    "reason_for_visit": "Splint became wet, replacement required"
  }
  ```
- **Constraints & Signature Security**:
  - Cannot modify a visit once it has been signed and locked (`is_signed = true`). Any update attempt returns `422 Unprocessable Content`.
  - Client-supplied `signed_by` and `signed_at` fields are stripped from the request. When `is_signed: true` is sent, the server securely assigns `signed_at = now()` and `signed_by = (string) $actor->id`.
  - Belonging clinical progress notes and dose administrations cannot be altered or moved after signing.
- **Response `200 OK`**: Returns updated visit object.

---

### 4.11 Export Official Single Visit Clinical Report (PDF)
- **Method**: `GET`
- **Path**: `/api/v1/visits/{visitId}/pdf`
- **Query Parameters**:
  - `download` (optional, boolean: `1` or `0`): Forces attachment download disposition instead of inline stream.
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
- **Response `200 OK`**:
  - `Content-Type: application/pdf`
  - `Content-Disposition: inline|attachment; filename="clinical-visit-{visitId}-{patientName}.pdf"`
  - `Cache-Control: no-store, private, max-age=0`
  - Body: Binary stream of the official single-visit encounter PDF report.

---

### 4.12 Export Comprehensive Clinical Case Dossier (PDF)
- **Method**: `GET`
- **Path**: `/api/v1/cases/{caseId}/pdf`
- **Query Parameters**:
  - `download` (optional, boolean: `1` or `0`): Forces attachment download disposition instead of inline stream.
- **Headers**:
  - `Authorization: Bearer <token>`
  - `X-Tenant-ID: <tenant_id>`
- **Response `200 OK`**:
  - `Content-Type: application/pdf`
  - `Content-Disposition: inline|attachment; filename="clinical-case-{caseNumber}-{patientName}.pdf"`
  - `Cache-Control: no-store, private, max-age=0`
  - Body: Binary stream of the comprehensive multi-visit medical case dossier PDF report.

---

## 5. Active Medications & High-Precision Dose Administration

### 5.1 Prescribe Active Medication Course & Schedule (Clinic MAR)
- **Method**: `POST`
- **Path**: `/api/v1/cases/{case}/medication-orders`
- **Behavior**: Atomically creates a `MedicationOrder`, administers Dose #1 immediately (creating `DoseAdministration` + deducting FEFO inventory), and schedules remaining doses as `pending` anchored to `T0`.
- **Clinic-Wide MAR Sheet Endpoint**:
  - `GET /api/v1/medication-orders` — Paginated clinic-wide list of medication courses (`search`, `status` [`active`|`completed`|`discontinued`|`all`], `scope` [`mine`|`all`], `due_filter` [`all`|`overdue`|`due_today`], `prescriber_id`, `sort_by`, `sort_dir`, `per_page`). Returns `{ data, meta, stats, filters }`.
- **Supporting Endpoints**:
  - `GET /api/v1/cases/{case}/medication-orders` (returns case courses + `active_patient_medications` across all cases)
  - `GET /api/v1/patients/{patient}/active-medications`
  - `POST /api/v1/medication-orders/{medicationOrder}/discontinue` (cancels remaining `pending` doses only)
  - `POST /api/v1/scheduled-doses/{scheduledDose}/administer` (deducts stock and auto-completes order on last dose)
  - `POST /api/v1/scheduled-doses/{scheduledDose}/skip` (marks skipped with reason, zero stock deduction)
- **Clinic Settings Reminder Fields (`PUT/PATCH /api/v1/clinic/settings`)**:
  - `notify_on_medication_due` (`boolean`, default `true`)
  - `medication_reminder_lead_minutes` (`integer 1..120`, default `5`)
  - `medication_reminder_times` (`array<string>` of `HH:MM`, max 6, default `["08:00", "18:00"]`)

---

### 5.2 Administer Dose (Atomic Deduction + Idempotency + Narcotic Check)
Deducts precise fractional units from physical stock via pessimistic locking (`lockForUpdate()`), enforces open containers first, and requires witness verification if the product has `is_controlled = true`.

- **Method**: `POST`
- **Path**: `/api/v1/cases/{id}/dose-administrations`
- **Headers**:
  * `Idempotency-Key: {uuid}` (Mandatory)
- **Request Body**:
```json
{
  "active_medication_id": "018f4a22-9999-7000-8000-000000000022",
  "visit_id": "018f4a15-4444-7000-8000-000000000015",
  "product_id": "018f4a20-8888-7000-8000-000000000020",
  "dose_amount_base_units": 2.5000,
  "route_administered": "IV",
  "patient_weight_at_dose_kg": 512.450,
  "witness_staff_id": "018f4a03-3333-7000-8000-000000000003",
  "witness_pin": "9821",
  "clinical_notes": "Administered slowly via left jugular catheter. No adverse reaction."
}
```
- **Validation**:
  * `visit_id`: `nullable|string|uuid|exists:tenant.visits,id` (must belong to an unsigned/open visit)
  * `product_id`: `required|uuid|exists:tenant.inventory_products,id`
  * `dose_amount_base_units`: `required|numeric|gt:0`
  * `route_administered`: `required|string|max:32`
  * `witness_staff_id`: `required_if:product.is_controlled,true|nullable|uuid`
  * `witness_pin`: `required_if:product.is_controlled,true|nullable|string|size:4`
- **Execution Lifecycle**:
  1. Validates witness credentials if `is_controlled == true`.
  2. If `visit_id` is provided, ensures the visit is not signed/locked.
  3. Begins DB Transaction (`FOR UPDATE`).
  4. Checks for active open container (`inventory_open_containers`).
  5. If open container exists, deducts `2.5000 ml` from it; if volume hits `0.0000`, marks status `depleted`.
  6. If no open container, executes FEFO query on batches (`inventory_batches ORDER BY expiration_date ASC`), opens container, and deducts stock.
  7. Inserts immutable record into `stock_movement_ledger`.
  8. Inserts into `dose_administrations` (with `visit_id`).
  9. Commits transaction and returns response.
- **Response `201 Created`**:
```json
{
  "success": true,
  "data": {
    "dose_administration_id": "018f4a25-aaaa-7000-8000-000000000025",
    "case_id": "018f4a10-5555-7000-8000-000000000010",
    "visit_id": "018f4a15-4444-7000-8000-000000000015",
    "product_name": "Diazepam 5 mg/ml Injection",
    "dose_amount_administered": 2.5000,
    "unit": "ml",
    "is_controlled": true,
    "witnessed_by": "Dr. Marcus Reed (Lic: VET-NY-8812)",
    "container_used": {
      "id": "018f4a24-bbbb-7000-8000-000000000024",
      "tag": "VIAL-DIAZ-014",
      "remaining_volume_base_units": 7.5000
    },
    "batch_details": {
      "batch_number": "LOT-DZ-2025-08",
      "expiration_date": "2027-04-30"
    },
    "ledger_movement_id": "018f4a26-cccc-7000-8000-000000000026",
    "administered_at": "2026-10-13T16:45:00.000000Z"
  }
}
```
- **Error `422 Unprocessable Content` (Insufficient Stock)**:
```json
{
  "success": false,
  "error_code": "INSUFFICIENT_STOCK",
  "message": "Only 1.2000 ml remaining across open containers and sealed batches. Cannot dispense 2.5000 ml."
}
```
- **Error `403 Forbidden` (Narcotic Witness Invalid)**:
```json
{
  "success": false,
  "error_code": "NARCOTIC_WITNESS_VERIFICATION_FAILED",
  "message": "The witness PIN provided does not match the credentials of Dr. Marcus Reed."
}
```

---

### 5.3 Manual Stock Movement & Waste Discard
Used for receiving stock, discarded syringe waste, or physical audit reconciliation.

- **Method**: `POST`
- **Path**: `/api/v1/inventory/movements`
- **Headers**: `Idempotency-Key: {uuid}`
- **Request Body**:
```json
{
  "product_id": "018f4a20-8888-7000-8000-000000000020",
  "batch_id": "018f4a23-bbbb-7000-8000-000000000023",
  "open_container_id": "018f4a24-bbbb-7000-8000-000000000024",
  "movement_type": "wastage_discard",
  "quantity_base_units": -0.5000,
  "reason_notes": "Syringe needle bent during draw; 0.5 ml discarded into biohazard narcotic disposal."
}
```
- **Response `201 Created`**: Returns ledger snapshot and resulting balance.

---

### 5.4 Controlled Substance Regulatory Audit Report
Generates digital logbook entries for state narcotics licensing and DEA inspections.

- **Method**: `GET`
- **Path**: `/api/v1/inventory/controlled-substances/audit-report`
- **Query Parameters**:
  * `product_id`: UUID (optional filter)
  * `start_date`: `YYYY-MM-DD`
  * `end_date`: `YYYY-MM-DD`
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": {
    "report_title": "Controlled Substance Dispensing & Wastage Ledger",
    "generated_at": "2026-10-13T20:45:00.000000Z",
    "entries": [
      {
        "timestamp": "2026-10-13T16:45:00.000000Z",
        "product_name": "Diazepam 5 mg/ml",
        "schedule": "Schedule IV",
        "patient_identifier": "Thunderbolt Flight (Equine #985141002938192)",
        "case_number": "CAS-2026-00042",
        "amount_dispensed": "2.5000 ml",
        "amount_wasted": "0.0000 ml",
        "balance_remaining": "7.5000 ml",
        "administered_by": "Dr. Sarah Smith",
        "witnessed_by": "Dr. Marcus Reed"
      }
    ]
  }
}
```

---

## 6. Clinical Media & Cloudflare R2 / MinIO Storage Contract

> **Storage Architecture Notes (R2 & MinIO Parity)**:
> - **Media Disk & Signed Read URLs**: Configured via `MEDIA_DISK` (default `s3`), `MEDIA_SIGNED_URLS` (`true`/`false`), `MEDIA_SIGNED_URL_TTL` (default `30` minutes), and `AWS_TEMPORARY_URL` (local emulator host override for `AwsS3V3Adapter` without post-sign string replacement).
> - **Relative Key Persistence**: Database column `images.url` persists the relative object key (`media/{tenant_id}/cases/{case_id}/...`). The `Image` model resolves managed keys (and legacy MinIO/tunnel URLs) dynamically to public or presigned `GET` URLs at serialization time while passing external URLs through unchanged.
> - **Mobile Offline Caching**: Flutter caches diagnostic images via `CachedNetworkImage(..., cacheKey: image.id)` and `CachedNetworkImageProvider(..., cacheKey: image.id)` so signed URL rotation does not invalidate offline caches. `R2DirectUploader.uploadToPresignedUrl` strips `Host` from signed headers and avoids duplicate `Content-Type` headers.

### 6.1 Case-Scoped Presigned Upload URL (`POST /api/v1/cases/{case}/media/presigned-url`)
Generates an AWS SigV4 presigned `PUT` URL bound to the signed `Content-Type` header.
- **Validation**:
  * `filename`: `required|string|max:255` with extension in `jpg, jpeg, png, webp, pdf` (disallowed extensions like `.svg`, `.html` return `422`).
  * `content_type`: `nullable|string|max:100` in `image/jpeg, image/png, image/webp, application/pdf` (defaults to `image/webp`).
  * `visit_id`: `nullable|string|max:50` (offline-generated visit UUIDs are tolerated without 404).
  * `file_size_bytes`: `nullable|integer|min:1`. Checked against `tenants.storage_limit_bytes - tenants.storage_used_bytes` before issuing the presigned URL (returns `422` on `file_size_bytes` if the clinic storage quota would be exceeded).
- **Response `200 OK`**: Returns `upload_url`, `file_url` (resolved public/signed URL), `headers` (includes `Content-Type`), `key`, `filename`, `case_id`, `visit_id`.

### 6.2 Confirm Direct Upload (`POST /api/v1/cases/{case}/media/confirm`)
Verifies and persists metadata after direct binary `PUT` to MinIO / Cloudflare R2.
- **Security & Quota Rules**:
  * Extracts the storage key via `Image::extractStorageKey($fileUrl)` and rejects path traversal (`..`) or keys outside `media/{tenant_id}/cases/{case_id}/` with `422` (`file_url`).
  * Verifies object existence (`exists($key)`) and reads the authoritative byte size from object storage (`size($key)`) rather than trusting client-supplied `file_size_bytes`.
  * Enforces `tenants.storage_used_bytes + actualSizeBytes <= tenants.storage_limit_bytes` for newly recorded objects; if exceeded, deletes the orphan object from storage and returns `422` (`file_url`).
  * Persists the relative key in `images.url`, increments `tenants.storage_used_bytes` only when `wasRecentlyCreated` is true (idempotent on retries), and invalidates the cached tenant metadata.
- **Direct Upload & Progress Note Endpoints**: `POST /api/v1/cases/{case}/images`, `POST /api/v1/visits/{visit}/images`, `POST /api/v1/reproductive-visits/{reproductiveVisit}/images`, and `POST /api/v1/cases/{case}/progress-notes` (with `images[].file_size_bytes`) also enforce `storage_limit_bytes` and return `422` if the clinic quota would be exceeded.
- **Client Attachments Endpoints**:
  * `GET /api/v1/clients/{client}/attachments` — List all images and PDF documents attached to the client (`imageable_type = 'clients'`, `category = 'client_attachment'`).
  * `POST /api/v1/clients/{client}/attachments` — Multipart upload (`file`: `required|file|mimes:jpg,jpeg,png,webp,pdf|max:20480`, `title`: `nullable|string|max:191`). Enforces `tenants.storage_limit_bytes` (`422` on quota exceeded or invalid file) and increments `tenants.storage_used_bytes`.
  * `DELETE /api/v1/clients/{client}/attachments/{image}` — Deletes the attachment from object storage and MySQL and decrements `tenants.storage_used_bytes` (`404` if the image does not belong to `{client}`).
- **Staff Plan Seat Limit**: `POST /api/v1/staff` and `PATCH /api/v1/staff/{user}/status` (re-activation) enforce the active subscription plan's `max_staff` limit on active staff (`is_active = true`) and return `422` (`staff` / `user`) when the seat limit is reached.
- **Clinical Case Notes (`cases.notes`)**: `POST /api/v1/cases`, `PUT /api/v1/cases/{case}`, `ClinicalCaseTransformer`, `/api/v1/sync/push` (`clinical_case` create/update), and `/api/v1/sync/pull` (`cases`) support optional `notes` (`nullable|string|max:5000`) for handover instructions visible to all doctors working on the case.

### 6.3 Legacy / Planned Quota-Guarded Media Spec (`POST /api/v1/media/presign`)
Validates tenant storage quotas before issuing an Amazon S3 / Cloudflare R2 presigned PUT URL.

- **Method**: `POST`
- **Path**: `/api/v1/media/presign`
- **Request Body**:
```json
{
  "case_id": "018f4a10-5555-7000-8000-000000000010",
  "file_name": "thoracic_radiograph_lateral.webp",
  "mime_type": "image/webp",
  "file_size_bytes": 4829104,
  "media_type": "radiograph_xray"
}
```
- **Validation**:
  * `case_id`: `required|uuid|exists:tenant.cases,id`
  * `file_name`: `required|string|max:255`
  * `mime_type`: `required|string|in:image/webp,image/jpeg,image/png,video/mp4,application/pdf,application/dicom`
  * `file_size_bytes`: `required|integer|min:1|max:104857600` (Max 100 MB per single file)
  * `media_type`: `required|in:radiograph_xray,ultrasound,surgical_photo,clinical_wound,lab_panel_report,ecg_strip,other`
- **Quota Verification Logic**:
  * Checks `tenant_storage_usage.current_usage_bytes + file_size_bytes <= total_allocated_bytes`.
  * If usage >= 90%, response includes header `X-Storage-Quota-Warning: 90%`.
  * If usage > 100%, request is rejected with `402 Payment Required`.
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": {
    "upload_url": "https://r2.vetmanager.io/tenants/018f4a00-1111-7000/cases/018f4a10-5555/018f4a30-dddd.webp?X-Amz-Signature=...",
    "storage_object_key": "tenants/018f4a00-1111-7000/cases/018f4a10-5555/018f4a30-dddd.webp",
    "http_method": "PUT",
    "expires_at": "2026-10-13T21:00:00.000000Z",
    "required_headers": {
      "Content-Type": "image/webp"
    }
  }
}
```
- **Error `402 Payment Required` (Quota Exceeded)**:
```json
{
  "success": false,
  "error_code": "STORAGE_QUOTA_EXCEEDED",
  "message": "Storage quota limit (10.00 GB) exceeded. Purchase a +50GB storage add-on package to continue uploading media.",
  "errors": {
    "current_usage_bytes": 10737418240,
    "total_allocated_bytes": 10737418240
  }
}
```

---

### 6.2 Confirm Uploaded Media
Executed by Flutter once the direct PUT upload to Cloudflare R2 succeeds. Verifies the file directly with Cloudflare R2 via an S3 `HEAD` request, atomically increments the tenant storage counter, and records the attachment.

- **Method**: `POST`
- **Path**: `/api/v1/media/confirm`
- **Request Body**:
```json
{
  "case_id": "018f4a10-5555-7000-8000-000000000010",
  "storage_object_key": "tenants/018f4a00-1111-7000/cases/018f4a10-5555/018f4a30-dddd.webp",
  "file_name": "thoracic_radiograph_lateral.webp",
  "mime_type": "image/webp",
  "media_type": "radiograph_xray",
  "clinical_progress_log_id": "018f4a15-6666-7000-8000-000000000015",
  "metadata": {
    "width": 2048,
    "height": 1536,
    "client_compressed": true
  }
}
```
- **Response `201 Created`**:
```json
{
  "success": true,
  "data": {
    "id": "018f4a31-eeee-7000-8000-000000000031",
    "case_id": "018f4a10-5555-7000-8000-000000000010",
    "file_name": "thoracic_radiograph_lateral.webp",
    "file_size_bytes": 4829104,
    "media_type": "radiograph_xray",
    "status": "verified_active",
    "view_url": "https://media.vetmanager.io/tenants/018f4a00-1111-7000/cases/018f4a10-5555/018f4a30-dddd.webp?token=...",
    "created_at": "2026-10-13T16:55:00.000000Z"
  }
}
```

---

## 7. Case Study Export Engine (Anonymized Clinical PDF)

### 7.1 Trigger De-Identified Case Study Export
Enqueues an asynchronous report generation job that strips owner identity and compiles clinical timeline, laboratory panels, vitals charts, and radiographs into a medical report.

- **Method**: `POST`
- **Path**: `/api/v1/cases/{id}/export-case-study`
- **Request Body**:
```json
{
  "title": "Medical Management of Pelvic Flexure Impaction Colic in an Adult Thoroughbred",
  "included_sections": [
    "signalment",
    "vitals_charts",
    "soap_timeline",
    "pharmacotherapy",
    "selected_media"
  ],
  "author_notes": "Case presentation prepared for the American Association of Equine Practitioners (AAEP) annual forum."
}
```
- **Response `202 Accepted`**:
```json
{
  "success": true,
  "data": {
    "export_id": "018f4a35-ffff-7000-8000-000000000035",
    "case_id": "018f4a10-5555-7000-8000-000000000010",
    "anonymized_subject_code": "EQUINE-SUBJECT-#EQ-904",
    "status": "queued",
    "estimated_seconds": 15,
    "check_status_url": "https://api.vetmanager.io/api/v1/case-study-exports/018f4a35-ffff-7000-8000-000000000035"
  }
}
```

---

### 7.2 Check Export Status & Retrieve Download URL
- **Method**: `GET`
- **Path**: `/api/v1/case-study-exports/{export_id}`
- **Response `200 OK` (When Completed)**:
```json
{
  "success": true,
  "data": {
    "export_id": "018f4a35-ffff-7000-8000-000000000035",
    "status": "completed",
    "anonymized_subject_code": "EQUINE-SUBJECT-#EQ-904",
    "pdf_file_size_bytes": 6291456,
    "download_url": "https://r2.vetmanager.io/exports/018f4a35-ffff.pdf?X-Amz-Expires=900&X-Amz-Signature=...",
    "download_url_expires_at": "2026-10-13T21:15:00.000000Z",
    "completed_at": "2026-10-13T21:00:12.000000Z"
  }
}
```

---

## 8. Offline-First Synchronization (Ambulatory Field Farm Visits)

Designed for veterinarians performing herd visits or equine evaluations without cellular reception.

### 8.1 Sync Push (Batch Offline Ingestion)
Transmits queued mutations created offline in local SQLite/Drift. Evaluates mutations sequentially inside a batch transaction with savepoint isolation per mutation.

- **Method**: `POST`
- **Path**: `/api/v1/sync/push`
- **Execution Architecture**:
  1. **Savepoint Isolation**: Each mutation executes within an individual transaction savepoint (`DB::transaction(...)`). A failure on one mutation rolls back only that mutation and records a failed receipt, without failing other mutations in the batch chunk.
  2. **Database Idempotency**: Deduplication keys are stored in the tenant table `sync_mutation_receipts`. If a mutation was already processed, it is skipped idempotently. If a mutation rolls back, its receipt rolls back atomically.
  3. **Auto-Provisioning & Placeholders**: Missing parent containers (clients, patients, cases) are auto-provisioned on-the-fly with `is_placeholder = true`. When real entities arrive, `is_placeholder` is cleared to `false`.
  4. **Clinical Immutability Enforcement**: Any mutation attempting to modify or delete clinical progress notes or doses on a signed visit is strictly rejected. In addition, client-supplied `signed_by` and `signed_at` fields on visits and notes are stripped and replaced with authenticated actor credentials.
  5. **Private Realtime Broadcasting**: On batch completion, `SyncBatchCompletedEvent` broadcasts to private channel `private-tenant.{tenantId}.user.{userId}`.
- **Request Body**:
```json
{
  "client_device_id": "iPad-Field-Vet-01",
  "batch_timestamp": "2026-10-13T20:30:00Z",
  "mutations": [
    {
      "mutation_id": "018f4a40-1111-7000-8000-000000000040",
      "idempotency_key": "idemp_field_dose_018f4a40",
      "entity_type": "dose_administration",
      "action": "create",
      "client_created_at": "2026-10-13T17:15:22Z",
      "payload": {
        "case_id": "018f4a10-5555-7000-8000-000000000010",
        "visit_id": "018f4a15-4444-7000-8000-000000000015",
        "product_id": "018f4a20-8888-7000-8000-000000000020",
        "dose_amount_base_units": 2.5000,
        "route_administered": "IV",
        "witness_staff_id": "018f4a03-3333-7000-8000-000000000003",
        "witness_pin": "9821"
      }
    },
    {
      "mutation_id": "018f4a41-2222-7000-8000-000000000041",
      "idempotency_key": "idemp_field_soap_018f4a41",
      "entity_type": "clinical_progress_log",
      "action": "create",
      "client_created_at": "2026-10-13T17:20:00Z",
      "payload": {
        "case_id": "018f4a10-5555-7000-8000-000000000010",
        "visit_id": "018f4a15-4444-7000-8000-000000000015",
        "log_type": "vital_signs",
        "temperature_celsius": 38.30,
        "heart_rate_bpm": 40,
        "respiratory_rate_bpm": 12,
        "pain_score": 0
      }
    }
  ]
}
```
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": {
    "processed_count": 2,
    "successful_mutations": [
      {
        "mutation_id": "018f4a40-1111-7000-8000-000000000040",
        "status": "applied",
        "server_id": "018f4a25-aaaa-7000-8000-000000000025"
      },
      {
        "mutation_id": "018f4a41-2222-7000-8000-000000000041",
        "status": "applied",
        "server_id": "018f4a50-3333-7000-8000-000000000050"
      }
    ],
    "failed_mutations": []
  }
}
```

---

### 8.2 Sync Pull (Incremental Delta Sync)
Downloads all entities updated on the clinic server since the doctor's last checkpoint.

- **Method**: `GET`
- **Path**: `/api/v1/sync/pull`
- **Query Parameters**:
  * `since`: ISO 8601 UTC timestamp (e.g. `2026-10-13T12:00:00Z`)
- **Response `200 OK`**:
```json
{
  "success": true,
  "data": {
    "sync_checkpoint": "2026-10-13T20:50:00.000000Z",
    "clients": { "created_or_updated": [], "deleted_ids": [] },
    "patients": { "created_or_updated": [], "deleted_ids": [] },
    "cases": { "created_or_updated": [], "deleted_ids": [] },
    "inventory_products": { "created_or_updated": [], "deleted_ids": [] }
  }
}
```


### 7.5 Inventory Movement History (Immutable Ledger)
- **Method**: `GET`
- **Path**: `/api/v1/inventory/movements`
- **Query Parameters**: `product_id`, `movement_type` (`receive`, `dispense`, `dose_administration`, `wastage_discard`, `audit_adjustment`, `transfer`), `search`, `date_from`, `date_to`, `per_page`
- **Response `200 OK`**: Paginated list of immutable `inventory_movement_ledger` entries with `product`, `batch`, `container_identifier`, `quantity`, `balance_after`, `recorded_by`, `witnessed_by`, and `reason`.

---

## 8. Dynamic Tenant-Native RBAC & Case Doctor Assignment

### 8.1 Resolved Permissions in Auth & Staff Payloads
- `POST /api/v1/auth/login`, `GET /api/v1/auth/me`, `GET /api/v1/staff`, and Inertia `auth.user` include:
  - `permissions`: `string[]` (effective permission keys resolved from the tenant `roles`, `role_permissions`, and per-user `user_permissions` overrides).
  - `capabilities`: `object` (boolean flags including `can_assign_case_doctor` and `can_manage_roles`).

### 8.2 Case Doctor Assignment Enforcement (`cases.assign_doctor`)
- `POST /api/v1/cases`, `PUT /api/v1/cases/{case}`, Portal case forms, and `POST /api/v1/sync/push` (`clinical_cases` mutations) enforce `cases.assign_doctor`:
  - Users **with** `cases.assign_doctor` (`owner`, `head_vet` by default, or any custom role/user override) may assign or reassign `primary_veterinarian_id`.
  - Users **without** `cases.assign_doctor` are automatically assigned to themselves on creation and cannot alter `primary_veterinarian_id` on update.

### 8.3 Dynamic Roles & Permissions Management (`roles.manage`)
- `GET /api/v1/roles` — List all clinic roles (system + custom) and canonical permissions.
- `POST /api/v1/roles` — Create a custom role (`name`, `display_name`, `description`, `permissions[]`).
- `PUT /api/v1/roles/{role}` — Update role metadata and sync `permissions[]` (flushes affected user permission caches).
- `DELETE /api/v1/roles/{role}` — Delete a custom (non-system) role with no assigned users.

---

## 9. Clinic Settings (`low_stock_threshold`) & Internal Real-Time Notifications

### 9.1 Clinic Settings (`GET / PUT / PATCH`)
- `GET /api/v1/clinic/settings` — Returns active clinic settings including `low_stock_threshold` (`string`, 4-decimal scale, default `"5.0000"`, `"0.0000"` disables low-stock alerts) and legacy `default_low_stock_threshold` (`int`).
- `PUT /api/v1/clinic/settings` & `PATCH /api/v1/clinic/settings` — Restricted to `Owner` and `HeadVet` roles (`canManageStaff`). `PATCH` supports partial updates (e.g., `{"low_stock_threshold": "2.5000"}`, validated as `numeric|min:0|max:99999999.9999`).

### 9.2 Tenant-Isolated Notifications REST API
All endpoints require `X-Tenant-ID` and `Authorization: Bearer <token>`:
- `GET /api/v1/notifications` — Paginated list (`per_page` 1..50, optional `unread_only=1`) + `unread_count`.
  Each item returns `{ id, type, title, body, entity_type, entity_id, meta, read_at, created_at }`, where `meta.translations` includes `ar` and `en` localized strings.
- `POST /api/v1/notifications/{id}/read` (also `PATCH`) — Marks a single notification owned by the authenticated user as read (`404` otherwise) and returns `{ data, unread_count }`.
- `POST /api/v1/notifications/read-all` — Marks all unread notifications for the authenticated user as read and returns `{ message, unread_count: 0 }`.
- `POST /api/v1/broadcasting/auth` — Authorizes Reverb private channel subscriptions only when the authenticated user matches `{userId}` AND the active resolved tenant matches `{tenantId}`.

### 9.3 Real-Time Reverb Broadcast Contract & Web Portal Endpoints
- **Channel**: `private-tenant.{tenantId}.user.{userId}`
- **Event Name**: `TenantNotificationCreated`
- **Supported `type` values**: `case_assigned`, `sync_mutation_rejected`, `low_stock`, `negative_stock`, `batch_expiring_soon`
- **Supported `entity_type` values**: `case`, `sync_log`, `inventory_product`, `inventory_batch`
- **Web Portal Session Endpoints** (`middleware: ['web', 'auth:web', 'tenant']`):
  - `GET /portal/notifications` — Renders Inertia `Notifications/Index` or returns JSON `{ data, unread_count, meta }` for topbar `NotificationBell.vue`.
  - `POST /portal/notifications/{id}/read` & `POST /portal/notifications/read-all` — Marks notification(s) read.
  - `POST /portal/broadcasting/auth` — Session-authenticated Reverb channel authorization for `useNotifications.js`.
- **Scheduled Command**: `php artisan inventory:check-expiring-batches {--days=30} {--tenant=}` (scheduled daily at `08:00` across active tenants).

---

## 10. Full Case Flowsheet & Complete Summary

### 10.1 REST & PDF Endpoints
- `GET /api/v1/cases/{case}/summary` — Returns the complete, unmerged case summary payload (`case`, `patient`, `client`, `vitals_flowsheet`, `medications_log`, `media_timeline`, `visits_timeline`) ordered chronologically (`visit_date` ASC).
- `GET /api/v1/cases/{case}/summary/pdf` — Generates and streams/downloads the Full Case Flowsheet & Complete Summary PDF (`?download=1` for attachment).
- `GET /portal/cases/{case}/summary` — Renders Inertia `Cases/Summary` page with sticky vitals flowsheet headers/columns.
- `GET /portal/cases/{case}/summary/pdf` — Generates and streams/downloads the same summary PDF from the web portal.





---

## Reproductive Module Endpoints (`/api/v1/...`)

- `GET /api/v1/patients/{patient}/reproductive-cases` — List reproductive cases for a patient.
- `GET /api/v1/reproductive-cases` — List reproductive cases with KPIs (`due_today`, `overdue`, `active_monitoring`, `confirmed_pregnant`) and filters (`patient_id`, `status`, `cycle_type`, `pregnancy_status`, `due=today|overdue|upcoming`, `search`).
- `POST /api/v1/reproductive-cases` — Create reproductive case (auto-generates `REP-YYYY-NNNN` and species-based `expected_delivery_date`).
- `GET /api/v1/reproductive-cases/{reproductiveCase}` — Show case with ordered visits, doses, and ultrasound images.
- `PUT /api/v1/reproductive-cases/{reproductiveCase}` — Update reproductive case.
- `DELETE /api/v1/reproductive-cases/{reproductiveCase}` — Soft-delete unsigned case (`409 Conflict` if any visit is signed).
- `GET /api/v1/reproductive-cases/{reproductiveCase}/pdf` — Stream or download (`?download=1`) official reproductive PDF report.
- `POST /api/v1/reproductive-cases/{reproductiveCase}/visits` — Create next sequential reproductive visit and roll up parent case.
- `GET /api/v1/reproductive-visits/{reproductiveVisit}` — Show reproductive visit.
- `PUT /api/v1/reproductive-visits/{reproductiveVisit}` — Update unsigned visit (`409 Conflict` if signed).
- `POST /api/v1/reproductive-visits/{reproductiveVisit}/sign` — Server-authoritative Sign & Lock.
- `DELETE /api/v1/reproductive-visits/{reproductiveVisit}` — Soft-delete unsigned visit and recalculate parent case rollup.
- `GET /api/v1/reproductive-visits/{reproductiveVisit}/images` — List ultrasound images.
- `POST /api/v1/reproductive-visits/{reproductiveVisit}/images` — Upload ultrasound image (`category = 'ultrasound'`, blocked `409` if signed).
- `DELETE /api/v1/reproductive-visits/{reproductiveVisit}/images/{image}` — Delete ultrasound image (`409` if signed).
- `POST /api/v1/reproductive-visits/{reproductiveVisit}/doses` — Administer eMAR medication dose (`409` if signed).
- `GET /api/v1/sync/pull` & `POST /api/v1/sync/push` — Includes `reproductive_cases` and `reproductive_visits` deltas and mutations.

---

## Web Portal Client Directory & Quick-Add Endpoints (`/portal/...`)

- `GET /portal/clients` — Renders Inertia `Clients/Index` with server-side `search`, `client_type` (`all`, `individual`, `farm_manager`, `livestock_enterprise`), and sorting.
- `GET /portal/clients/create` / `POST /portal/clients` — Dedicated client registration page & form submission.
- `POST /portal/clients/quick` — Inline modal JSON endpoint (`CreateClientRequest`) returning `201 Created` with `{ "client": { ... } }` for immediate selection in the Patient form.
- `GET /portal/clients/{client}` — Renders Inertia `Clients/Show` with full contact details and linked patients.
- `GET /portal/clients/{client}/edit` / `PUT /portal/clients/{client}` — Dedicated client edit page & update submission.

---

## Clinic Services & Clinical Care Plan Endpoints (`/api/v1/...` & `/portal/...`)

- `GET /api/v1/clinic-services` — List clinic services catalog (`?active_only=1`, `?category=...`, `?search=...`).
- `POST /api/v1/clinic-services` — Create a clinic service (`name`, `code`, `category`, `default_price`, `is_active`, `description`).
- `PUT /api/v1/clinic-services/{clinicService}` — Update a clinic service.
- `DELETE /api/v1/clinic-services/{clinicService}` — Soft-delete a clinic service.
- `GET /api/v1/cases/{case}/care-tasks` — List care tasks under a clinical case.
- `POST /api/v1/cases/{case}/care-tasks` — Schedule one or recurring (`once`, `daily`, `every_2_days`, `every_3_days`, `weekly`) care tasks under a case, snapshotting `unit_price` and `category`.
- `POST /api/v1/care-tasks/{careTask}/complete` — Mark a pending care task completed (with optional `unit_price` override, `completion_notes`, `linked_visit_id`, or `start_visit`).
- `POST /api/v1/care-tasks/{careTask}/reschedule` — Reschedule a pending care task (`due_date`, `due_time`).
- `POST /api/v1/care-tasks/{careTask}/skip` — Skip a pending care task with required `reason`.
- `POST /api/v1/care-tasks/{careTask}/cancel-series` — Cancel all remaining pending tasks sharing the same `recurrence_group_id`.
- `GET /api/v1/clinical-plan` — Daily & Saturday–Friday weekly clinical plan aggregation (`?date=YYYY-MM-DD&scope=mine|all`).
- `GET /api/v1/sync/pull` & `POST /api/v1/sync/push` — Includes `clinic_services` and `clinical_care_tasks` deltas and mutations (`create`, `complete`, `reschedule`, `skip`, `cancel_series`).
- Web Portal Inertia routes: `/portal/clinical-plan` and `/portal/services`.

---

## Locale Persistence Endpoints (Web & Mobile Cross-Device)

- `POST /locale` — Web endpoint (`LocaleController@update`) accepting `{ "locale": "en" | "ar" }`; persists in session, 1-year `vetmanager_locale` browser cookie, and `users.locale` when authenticated.
- `PATCH /api/v1/auth/locale` — Authenticated mobile/API endpoint (`UpdateLocaleController`) accepting `{ "locale": "en" | "ar" }`; persists `users.locale` in tenant DB and returns `{ "locale": "...", "user": { ... } }`.
- `GET /api/v1/auth/me` & `POST /api/v1/auth/login` — Return `user.locale` (`"en" | "ar" | null`) for cross-device hydration.

---

## Billing Foundations Endpoints (Suppliers, Taxes, Discounts)

All write operations (`POST`, `PUT`, `DELETE`, and `sync/push` mutations) require `billing.manage` permission; authenticated clinic staff can read (`GET`, `sync/pull`).

- **Suppliers:**
  - `GET /api/v1/suppliers` (`?search=`) — List suppliers ordered by name.
  - `POST /api/v1/suppliers` — Create supplier (`name`, `contact_person`, `phone`, `email`, `address`, `tax_number`, `notes`).
  - `GET /api/v1/suppliers/{supplier}` — Show single supplier.
  - `PUT /api/v1/suppliers/{supplier}` — Update supplier.
  - `DELETE /api/v1/suppliers/{supplier}` — Soft-delete (archive) supplier.
- **Taxes:**
  - `GET /api/v1/taxes` (`?active_only=`, `?scope=both|sales|purchases`; `scope=sales` returns `sales` and `both`; `scope=purchases` returns `purchases` and `both`).
  - `POST /api/v1/taxes` — Create tax (`name`, `type`: `percentage|fixed`, `rate` 0..100 for percentage or >=0 for fixed, `scope`, `is_active`).
  - `PUT /api/v1/taxes/{tax}` — Update tax.
  - `DELETE /api/v1/taxes/{tax}` — Soft-delete tax.
- **Discounts:**
  - `GET /api/v1/discounts` (`?active_only=`, `?scope=both|sales|purchases`).
  - `POST /api/v1/discounts` — Create discount (`name`, `type`: `percentage|fixed`, `value`, `scope`, `is_active`).
  - `PUT /api/v1/discounts/{discount}` — Update discount.
  - `DELETE /api/v1/discounts/{discount}` — Soft-delete discount.
- **Note:** Suppliers, Taxes, and Discounts are **online-only** (not included in `/api/v1/sync/pull` or `/api/v1/sync/push`).
- **Web Portal Inertia Routes:** `/portal/suppliers`, `/portal/taxes`, `/portal/discounts`.

---

## Purchase Invoices Endpoints (Online-Only)

All write operations (`POST`, `PUT`, `DELETE`, `post`, `payments`) require `billing.manage` permission; authenticated clinic staff can read (`GET`). Purchase Invoices are **online-only** (excluded from Drift SQLite and `/api/v1/sync/*`).

- `GET /api/v1/purchases` (`?search=`, `?supplier_id=`, `?status=draft|posted|cancelled`, `?payment_status=unpaid|partial|paid`) — List purchase invoices ordered by `invoice_date` desc.
- `POST /api/v1/purchases` — Create purchase invoice (`draft` by default, or immediately posted + stock received when `save_and_post: true`).
- `GET /api/v1/purchases/{purchaseInvoice}` — Show full invoice with `items` and `payments`.
- `PUT /api/v1/purchases/{purchaseInvoice}` — Update a `draft` invoice (rejected on `posted`/`cancelled`).
- `DELETE /api/v1/purchases/{purchaseInvoice}` — Soft-delete a `draft` invoice.
- `POST /api/v1/purchases/{purchaseInvoice}/post` — Post a `draft` invoice, validate required `batch_number` and future `expiration_date` on all items, receive stock into `inventory_batches` / `inventory_containers` / `inventory_movement_ledger` (`operation_id = purchase_invoice.id`), and update product `default_purchase_price`.
- `POST /api/v1/purchases/{purchaseInvoice}/payments` — Record a payment (`amount > 0`, `<= remaining`, `payment_date`, `payment_method`, `reference_number`, `notes`) into the unified polymorphic `payments` table (`payable_type: 'purchase_invoice'`, `direction: 'out'`) on a `posted` invoice and recalculate `paid_amount` & `payment_status`.
- **Web Portal Inertia Routes:** `/portal/purchases`, `/portal/purchases/create`, `/portal/purchases/{purchaseInvoice}`, `/portal/purchases/{purchaseInvoice}/edit`.

---

## Sales Invoices Endpoints (Online-Only)

All write operations (`POST`, `PUT`, `DELETE`, `post`, `payments`) require `billing.manage` permission; authenticated clinic staff can read (`GET`). Sales Invoices are **online-only** (excluded from Drift SQLite and `/api/v1/sync/*`). `clinic_services` also supports optional `tax_id` (FK → `taxes`).

- `GET /api/v1/sales` (`?search=`, `?sale_type=clinical|pharmacy`, `?client_id=`, `?case_id=`, `?status=draft|posted`, `?payment_status=unpaid|partial|paid`) — List sales invoices ordered by `invoice_date` desc. Searches `invoice_number`, `customer_name`, `customer_phone`, client name, patient name, and case number.
- `GET /api/v1/sales/unbilled-cases` — List clinical cases that currently have unbilled administered doses or completed care tasks (`unbilled_items_count > 0`, checking both `sales_invoice_items.billable_id` and `sales_invoice_item_billables.billable_id`).
- `GET /api/v1/sales/cases/{case}/unbilled-items` — Return grouped unbilled `DoseAdministration` (`administered_dose`, grouped by `product_id` with summed `quantity` and `description` formatted as `:name (:count doses)` when `count > 1`) and completed `ClinicalCareTask` (`service`, grouped by `clinic_service_id`, `title`, and `unit_price`) items for a clinical case, each carrying `billable_ids` and `grouped_count`. Sales invoice item payloads and responses also expose `billable_ids` (`uuid[]`) for per-record double-billing prevention via `sales_invoice_item_billables`.
- `GET /api/v1/sales/reproductive-cases/{reproductiveCase}/unbilled-items` — Return unbilled `DoseAdministration` items for a reproductive case.
- `POST /api/v1/sales` — Create sales invoice (`sale_type`: `clinical|pharmacy`, default `clinical`; `draft` by default, or immediately posted when `save_and_post: true` with `payment_mode`: `paid|partial|unpaid`, default `paid`). For `pharmacy` sales, `client_id` is nullable (walk-in mode accepts optional `customer_name` & `customer_phone`; `display_customer_name` falls back to `"Walk-in Customer"`), only `pharmacy_product` items in whole containers are allowed, and **walk-in credit guard** requires `payment_mode = 'paid'` when `client_id` is null. Prevents double-billing of any `(billable_type, billable_id)` already linked to a non-deleted invoice.
- `GET /api/v1/sales/{salesInvoice}` — Show full invoice with `sale_type`, `customer_name`, `customer_phone`, `display_customer_name`, `items`, and `payments`.
- `PUT /api/v1/sales/{salesInvoice}` — Update a `draft` invoice (rejected with `422` on `posted`).
- `DELETE /api/v1/sales/{salesInvoice}` — Soft-delete a `draft` invoice (automatically restores its `billable` items as unbilled; rejected with `422` on `posted`).
- `POST /api/v1/sales/{salesInvoice}/post` — Post a `draft` invoice, enforce walk-in credit guard (`client_id === null` must use `payment_mode = 'paid'`), deduct inventory via FEFO (`StockMovementType::Dispense`) **only** for `pharmacy_product` items (`deducts_inventory = true`), lock the invoice permanently, and record payment in `payments` (`payable_type: 'sales_invoice'`, `direction: 'in'`).
- `POST /api/v1/sales/{salesInvoice}/payments` — Record a subsequent payment into `payments` (`direction: 'in'`) on a `posted` invoice and recalculate `paid_amount` & `payment_status`.
- **Web Portal Inertia Routes:** `/portal/sales`, `/portal/sales/create`, `/portal/sales/pharmacy/create`, `/portal/sales/{salesInvoice}`, `/portal/sales/{salesInvoice}/edit`.

---

## Purchase Returns Endpoints (Online-Only)

All write operations (`POST`, `PUT`, `DELETE`, `post`, `payments`) require `billing.manage` permission; authenticated clinic staff can read (`GET`). Purchase Returns are **online-only** (excluded from Drift SQLite and `/api/v1/sync/*`).

- `GET /api/v1/purchase-returns` (`?search=`, `?supplier_id=`, `?return_mode=invoice_linked|standalone`, `?status=draft|posted`, `?payment_status=unpaid|partial|paid`, `?purchase_invoice_id=`) — List purchase returns ordered by `return_date` desc.
- `GET /api/v1/purchase-returns/invoices/{purchaseInvoice}/returnable-items` — Return line-level purchased/returned/sealed-stock/max-returnable quantities and locked pricing/discount metadata for a `posted` purchase invoice.
- `GET /api/v1/purchase-returns/batches` (`?product_id=`) — Return all inventory batches with `sealed_containers_count > 0` (including expired batches) for standalone purchase returns.
- `POST /api/v1/purchase-returns` — Create a purchase return (`invoice_linked` or `standalone`, `draft` by default or immediately posted via `save_and_post: true`).
- `GET /api/v1/purchase-returns/{invoiceReturn}` — Show full purchase return with items and refund payment history.
- `PUT /api/v1/purchase-returns/{invoiceReturn}` — Update a `draft` purchase return (`422` on `posted`).
- `DELETE /api/v1/purchase-returns/{invoiceReturn}` — Soft-delete a `draft` purchase return (`422` on `posted`).
- `POST /api/v1/purchase-returns/{invoiceReturn}/post` — Post a `draft` purchase return, deduct sealed containers from each specified batch (`StockMovementType::PurchaseReturn`), apply automatic credit offset to `purchase_invoices` (if `invoice_linked`), update `return_status` (`partial|full`), and record optional immediate refund (`payment_mode`: `unpaid|partial|paid`) in `payments` (`direction: 'in'`).
- `POST /api/v1/purchase-returns/{invoiceReturn}/payments` — Record a subsequent supplier refund payment (`direction: 'in'`) against `refundable_amount - paid_amount`.
- **Web Portal Inertia Routes:** `/portal/purchase-returns`, `/portal/purchase-returns/create`, `/portal/purchase-returns/{invoiceReturn}`, `/portal/purchase-returns/{invoiceReturn}/edit`.

---

## Stock Adjustments Endpoints (`qty_adjust`, Online-Only)

All write operations (`POST`) require `inventory.edit_batches` or `billing.manage` permission; authenticated clinic staff can read (`GET`).

- `GET /api/v1/qty-adjustments` (`?search=`, `?product_id=`, `?adjustment_type=opening_stock|increase|decrease`) — List stock adjustments ordered by `created_at` desc.
- `POST /api/v1/qty-adjustments` — Record an `opening_stock`, `increase`, or `decrease` stock adjustment with mandatory `reason`, tagging `inventory_batches.source_type = 'qty_adjust'` and `inventory_movement_ledger.source_type = 'qty_adjust'` (`StockMovementType::AuditAdjustment`).
- **Web Portal Inertia Routes:** `/portal/qty-adjustments`, `/portal/qty-adjustments/create`.
