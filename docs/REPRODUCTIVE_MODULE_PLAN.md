# VetManager: Reproductive Module — Architecture & Full-Stack Implementation Plan

> **Document Version**: 1.1  
> **Date**: 2026-12-20  
> **Status**: Phase 2, Phase 3 & Phase 4 Complete (Full-Stack: Backend + Sync + PDF + Web Portal + Flutter Mobile + EN/AR Verified)  
> **Reference**: Trello Card [Add reproductive](https://trello.com/c/02sE7cNh/11-add-reproductive) (`Vet Manager` → `To Do`)  
> **Scope**: Backend (Laravel 13 + MySQL), Bidirectional Sync Engine, Web Portal (Vue 3 / Inertia), Official PDF Report, Mobile (Flutter + Drift SQLite), Bilingual Localization (EN / AR)  

---

## 1. Executive Summary & Architectural Rationale

This document defines the architecture, database schema, sync contracts, UI/UX blueprint, localization dictionary, test scenarios matrix, and phased rollout plan for VetManager's standalone **Reproductive Module**.

### Why a Standalone Parallel Track (Not Columns on `cases` / `clinical_progress_notes`)
In real-world veterinary practice, a breeding/reproductive cycle is **not** an illness episode:
- **Clean Clinical Separation**: Mixing routine follicle checks, pregnancy monitoring, and embryo transfers into general `cases` clutters morbidity/triage workflows and confuses staff looking for medical emergencies.
- **Species-Agnostic Scalability**: Although the reference clinic screenshots come from an equine clinic (*Alzain Equine Clinic*), VetManager uses a dynamic `species` taxonomy (`equine`, `camel`, `bovine`, `ovine`, `caprine`, `canine`, `feline`, `avian`, `other`). A dedicated, species-agnostic reproductive track supports **all** species without hardcoding horse-only columns, labels, or tables.
- **Parallel 3-Tier Hierarchy Parity**: It mirrors VetManager's strict 3-Tier architecture under the same `Client` → `Patient` root, while keeping **100% Full-Stack Architectural Parity** across Backend (Laravel/MySQL), Sync Engine, Web (Vue/Inertia), and Mobile (Flutter/Drift SQLite).

```mermaid
graph TD
    Client["Client (Owner / Stable / Farm)"]
    Patient["Level 1: Patient (Dynamic Species & Gender)"]

    Client --> Patient

    subgraph ClinicalTrack["Clinical Track (Illness / Injury / PPE)"]
        CC["Level 2: ClinicalCase (cases)"]
        CV["Level 3: Visit (visits)"]
        SOAP["ClinicalProgressNote (SOAP + Vitals)"]
        CC --> CV
        CV --> SOAP
    end

    subgraph ReproductiveTrack["Reproductive Track (Breeding / Pregnancy / ET)"]
        RC["Level 2: ReproductiveCase (reproductive_cases)"]
        RV["Level 3: ReproductiveVisit (reproductive_visits)"]
        RC --> RV
    end

    subgraph SharedInfrastructure["Shared Core Infrastructure"]
        Images["Image (MinIO S3, polymorphic morphMany)"]
        Doses["DoseAdministration (eMAR & Inventory Ledger)"]
        Users["User (Attending / Signing Veterinarian)"]
    end

    Patient --> CC
    Patient --> RC

    CV --> Images
    RV --> Images
    CV --> Doses
    RV --> Doses
    CV -.-> Users
    RV -.-> Users
```

---

## 2. Field-by-Field Mapping & Locked Enum Vocabularies

### 2.1 Reference Form Mapping (From Clinic Screenshots)

| Reference Form Field | Source Type | VetManager Target Entity & Field | Notes |
| :--- | :--- | :--- | :--- |
| `Owner Name // Horse Stable Name` | Text | `Client.name` | Auto-resolved via `Patient` (zero duplication). |
| `Phone Number` | Text | `Client.phone_primary` | Auto-resolved via `Patient`. |
| `Mare Name` | Text | `Patient.name_or_tag` | Species-agnostic (`Patient`), displayed on header & PDF. |
| `Mare photo` | Image | `Patient` profile image (`images` morph) | Reuses existing Level 1 patient avatar. |
| `MAIN` / `SECOND VISIT` / `3RD VISIT` / `4TH VISIT` / `5TH...` Tabs | Multi-tab form | `ReproductiveCase` → `ReproductiveVisit` (`visit_number`: 1, 2, 3...) | Unlimited sequential visits rendered as horizontal tabs. |
| `Date` | Date | `ReproductiveVisit.visit_date` | Supports date & time of examination. |
| `Pregnancy Check` | Dropdown (checkbox dialog) | `ReproductiveVisit.pregnancy_check` | Rolls up to `reproductive_cases.latest_pregnancy_status`. |
| `R. Ovary` | Text | `ReproductiveVisit.right_ovary` | Free text + optional quick-entry chips (`30mm`, `CL`, `Ovulated`). |
| `L. Ovary` | Text | `ReproductiveVisit.left_ovary` | Free text + optional quick-entry chips. |
| `Uterine Edema` | Dropdown (checkbox dialog) | `ReproductiveVisit.uterine_edema` | Standard edema scale from clinic reference. |
| `Cervix` | Dropdown (checkbox dialog) | `ReproductiveVisit.cervix` (JSON array) | Multi-select to capture combined states (e.g. `open` + `relaxed`). |
| `Uterine Tone` | Dropdown (checkbox dialog) | `ReproductiveVisit.uterine_tone` | Locked to `fair`, `good`, `poor`. |
| `Uterus` | Text | `ReproductiveVisit.uterus` | Free-text uterine ultrasound/palpation findings. |
| `Notes` | Text | `ReproductiveVisit.notes` | Visit-level clinical remarks. |
| `Insemination Time Advice` | Dropdown (checkbox dialog) | `ReproductiveVisit.insemination_time_advice` (JSON array) | Multi-select timing guidance (supports double breeding schedules). |
| `Medications` | Embedded object (`+`) | `DoseAdministration` (`reproductive_visit_id`) + `medications_notes` | Links to clinic eMAR inventory deduction + optional free-text note. |
| `Ultrasound Images` (×3 fixed slots) | Image ×3 | `Image` (`morphMany` on `ReproductiveVisit`, `category = 'ultrasound'`) | Unlimited images with optional captions/labels. |
| `Next Visit` | Date | `ReproductiveVisit.next_visit_date` | Rolls up to `reproductive_cases.next_visit_date` for Due Today board. |
| `VET NAME` | User | `ReproductiveVisit.vet_id` → `User` | Attending veterinarian; `signed_by` when locked. |

### 2.2 Locked Dropdown & Enum Vocabularies

- **`pregnancy_check`**: `pregnant` (*Pregnant*), `non_pregnant` (*Non-Pregnant*)
- **`uterine_edema`**: `0`, `1`, `2`, `3`, `hyper_edema` (*Hyper-edema*)
- **`cervix`** *(Multi-Select JSON Array)*: `closed` (*Closed*), `semi_closed` (*Semi-Closed*), `open` (*Open*), `semi_open` (*Semi-open*), `rigid` (*Rigid*), `relaxed` (*Relaxed*)
- **`uterine_tone`**: `fair` (*Fair*), `good` (*Good*), `poor` (*Poor*)
- **`insemination_time_advice`** *(Multi-Select JSON Array)*: `as_soon_as_possible` (*As soon as possible*), `tonight` (*Tonight*), `tomorrow_morning` (*Tomorrow morning*), `tomorrow_evening` (*Tomorrow evening*), `day_after_tomorrow_morning` (*The day after tomorrow (morning)*), `day_after_tomorrow_evening` (*The day after tomorrow (evening)*), `3_days_later` (*3 days later*), `4_days_later` (*4 days later*)

---

## 3. Database Schema Design (MySQL ↔ Drift SQLite 1:1 Parity)

### 3.1 `reproductive_cases` (Level 2 — Cycle / Episode Container)
- `id` (`char(36)`, PK), `case_number` (`varchar(64)`, unique `uk_repro_cases_number`, e.g. `REP-2026-0001`), `patient_id` (`char(36)` FK `patients`), `attending_vet_id` (`char(36)` nullable FK `users`), `title` (`varchar(160)` nullable), `cycle_type` (`breeding_tracking`, `pregnancy_check`, `postpartum_infertility`, `embryo_transfer`), `status` (`monitoring`, `inseminated`, `pregnant`, `empty`, `delivered`, `closed`, `cancelled`), `breeding_method` (nullable: `natural`, `fresh_ai`, `cooled_ai`, `frozen_ai`, `embryo_transfer`), `sire_patient_id` (nullable FK `patients`), `sire_name` (`varchar(160)` nullable), `insemination_date` (`date` nullable), `expected_delivery_date` (`date` nullable), `latest_pregnancy_status` (`varchar(32)` nullable), `next_visit_date` (`date` nullable), `notes` (`text` nullable), `is_placeholder` (`boolean` default false), `timestamps`, `softDeletes`.

### 3.2 `reproductive_visits` (Level 3 — Individual Encounter / Tab)
- `id` (`char(36)`, PK), `reproductive_case_id` (`char(36)` FK `reproductive_cases`), `visit_number` (`smallint unsigned`), `visit_date` (`datetime`), `vet_id` (nullable FK `users`), `pregnancy_check` (`varchar(32)` nullable), `right_ovary` (`text` nullable), `left_ovary` (`text` nullable), `uterine_edema` (`varchar(32)` nullable), `cervix` (`json` nullable), `uterine_tone` (`varchar(32)` nullable), `uterus` (`text` nullable), `insemination_time_advice` (`json` nullable), `medications_notes` (`text` nullable), `notes` (`text` nullable), `next_visit_date` (`date` nullable), `is_signed` (`boolean` default false), `signed_at` (`timestamp` nullable), `signed_by` (nullable FK `users`), `is_placeholder` (`boolean` default false), `timestamps`, `softDeletes`.

### 3.3 Shared Table Integrations
- **`images`**: `morphMany(Image::class, 'imageable')` on `ReproductiveVisit` with `imageable_type = 'reproductive_visits'` and `category = 'ultrasound'`.
- **`dose_administrations`**: `case_id` made nullable; added nullable `reproductive_case_id` and `reproductive_visit_id` FKs.

### 3.4 Species Gestation Days
- `equine` (340d), `camel` (385d), `bovine` (283d), `ovine` (150d), `caprine` (150d), `canine` (63d), `feline` (63d).

---

## 4. API Contracts, Portal Routes & Bidirectional Sync Parity

- **API v1** (`/api/v1/...`): `patients/{patient}/reproductive-cases`, `reproductive-cases` CRUD + `pdf`, `reproductive-cases/{reproductiveCase}/visits`, `reproductive-visits` (`show`, `update`, `sign`, `destroy`, `images`, `doses`).
- **Portal** (`/portal/reproductive...`, `/portal/reproductive-visits...`) + `PatientController::show` exposing `reproductiveCases` & `canShowReproductive`.
- **Sync**: `SyncController::pull` returns `reproductive_cases` & `reproductive_visits` with decoded JSON arrays; `ProcessSyncMutationsJob` ingests `reproductive_case.*` & `reproductive_visit.*` with placeholder provisioning, PATCH semantics, server sign lock rejection, and automatic rollup.

---

## 5. Phased Delivery Roadmap & Finalized Decisions

### Finalized Decisions (Section 8 — Signed Off 2026-12-20)
1. **Medications**: Inventory eMAR (`dose_administrations`) **plus** optional free-text `medications_notes`.
2. **Patient Profile Visibility**: Female patients (`intact_female`, `spayed_female`) across all species in UI; DB & API remain open for future Male BSE.
3. **`Insemination Time Advice`**: Multi-select JSON array (`json` column, same pattern as `cervix`).
4. **Execution Strategy**: Schema-First + TDD (DB/Models/Factories → Feature Tests for Shared Actions/API/Portal/Sync/PDF → Implementation until green, followed by Phase 3 Web UI and Phase 4 Mobile).

---

## 6. Test Scenarios Matrix (Scenarios 1–15)

| # | Group | Scenario | Expected Verification |
| :-: | :--- | :--- | :--- |
| 1 | ReproductiveCase | Create via API & Portal across species | Sequential `REP-YYYY-NNNN` generated via shared Action |
| 2 | ReproductiveCase | Auto-calculate `expected_delivery_date` by species | `+340` equine, `+385` camel, `+283` bovine, `+63` feline; manual override preserved |
| 3 | Patient Profile | Expose `reproductiveCases` on Patient Profile | Females get `canShowReproductive = true` + cases; males get `canShowReproductive = false` |
| 4 | ReproductiveCase | Update & delete protection | Unsigned case deletes cleanly; case with signed visit returns `409 Conflict` |
| 5 | ReproductiveVisit | Sequential visits & strict enum/array validation | Multi-select `cervix` & `insemination_time_advice` stored as arrays; invalid enum returns `422` |
| 6 | ReproductiveVisit | Automatic parent rollup & edge cases | Updates `latest_pregnancy_status`, `next_visit_date`, auto-status `pregnant`; older visit edit does not clobber newer; deleting latest falls back to previous |
| 7 | Sign & Lock | Immutable signed visit protection | `POST .../sign` locks PUT/DELETE/doses/image-delete with `409`; new visits still allowed |
| 8 | eMAR / Inventory | Medication dose deduction + notes | Deducts batch stock & writes ledger with `reproductive_visit_id`; `422` on low stock; clinical eMAR unaffected |
| 9 | Ultrasound Media | Unlimited image upload & delete guard | 4+ images uploaded with `category = 'ultrasound'`; non-images `422`; delete blocked (`409`) if signed |
| 10 | Index & Filters | Due Today / Overdue / Status / Search | `due=today` & `due=overdue` exclude closed/delivered/cancelled; works on API & Portal |
| 11 | Sync Pull | Delta pull decoding & soft deletes | Returns `reproductive_cases` & `reproductive_visits` with JSON arrays decoded |
| 12 | Sync Push | Out-of-order, PATCH, & sign lock | Placeholder parent provisioned; PATCH preserves fields; signed visit mutation `rejected` |
| 13 | Security | Auth & Multi-Tenant Isolation | `401` unauthenticated API; Tenant B gets `404` on Tenant A records/PDF |
| 14 | PDF Report | Official Reproductive Case PDF | Returns `200 OK` with `application/pdf` containing case, visits, advice, meds & images |
| 15 | Localization | EN / AR dictionary parity | All reproductive keys present in `lang/en.json` & `lang/ar.json` (`TranslationCompletenessTest`) |
