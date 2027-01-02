# Clinic-Wide Medication Record (MAR) Sheet

- **Backend Branch:** `feat/clinic-medication-record`
- **Mobile Branch:** `feat/clinic-medication-record`
- **Status:** Completed (Verified)

## Overview
Adds a dedicated **Medication Record (MAR)** (`سجل الأدوية (MAR)`) screen across both **Web Portal** (`/portal/medication-record`) and **Mobile** (`/medication-record`, offline-first via Drift SQLite). It aggregates all clinic medication courses (`MedicationOrder` + `ScheduledDose`) into a single searchable, filterable, sortable spreadsheet-style view showing each case/patient, medication & dose, frequency, start-to-end date range & duration, progress/overdue status, prescribing doctor, and course status. Clicking any row navigates directly into that case's **Medication Schedule** tab (`/portal/cases/{caseId}?tab=medications` on Web, `/cases/{caseId}?tab=medications` on Mobile).

## Key Architectural Decisions
- **Zero Schema/Migration Changes:** Reuses existing `medication_orders` and `scheduled_doses` tables on both MySQL (Backend) and Drift SQLite (Mobile). No new sync tables required; existing clinical MAR sync already keeps `medication_orders` and `scheduled_doses` in parity.
- **Read-Only Aggregation + Direct Case Deep-Link:** The clinic-wide MAR sheet is a read-only overview/filter/sort board. All clinical actions (administer dose, skip dose, discontinue course, prescribe new course) remain inside the Level 2 Case `Medication Schedule` tab, reached directly in one click/tap from any row.
- **Spreadsheet Table Layout (Web) & Structured MAR Cards (Mobile):**
  - Web uses `@/Components/DataTable.vue` with server-side sorting and `paginate(20)->withQueryString()`.
  - Mobile uses a Drift stream (`watchAllClinicOrders`) with in-memory search/filter/KPI aggregation for instant offline responsiveness.
- **Scope Control:** Supports `My Cases` (`mine`) vs `All Clinic` (`all`) toggle, defaulting to `all` when the user has `cases.update_any` on Web (or `all` on Mobile with quick switch to `mine`).

## Backend API & Portal Contract

### Web Portal Routes (`routes/portal.php`)
- `GET /portal/medication-record` (`portal.medication-record.index`) → `MedicationScheduleController@index` → Inertia `Medications/Index`
  - Query params: `search`, `status` (`active` default, `completed`, `discontinued`, `all`), `scope` (`mine`, `all`), `due_filter` (`all` default, `overdue`, `due_today`), `prescriber_id` (`all` or user UUID), `sort_by`, `sort_dir`, `page`
  - Props: `orders`, `pagination`, `stats` (`active_courses`, `overdue_doses`, `due_today_doses`, `completed_courses`), `filters`, `prescribers`
- `GET /portal/cases/{case}?tab=medications` → `ClinicalCaseController@show` passes `initialTab` (`visits` | `medications` | `care_plan`, default `visits`).

### API v1 Route (`routes/api.php`)
- `GET /api/v1/medication-orders` → `MedicationOrderController@clinicIndex`
  - Same query params as Web Portal; returns `{ data, meta: { current_page, last_page, per_page, total }, stats, filters }`.

### Transformer Additions (`App\Transformers\MedicationOrderTransformer`)
Additive fields (preserving all existing keys):
- `patient_name`, `patient_species`, `case_status`, `ends_at`, `next_due_at`, `skipped_count`.

## Web Portal UI & Localization
- Sidebar (`resources/js/config/sidebar.json`): `"Medication Record (MAR)"` right after `"Clinical Plan"`.
- New page `resources/js/Pages/Medications/Index.vue`:
  - KPI cards (Active Courses, Overdue Doses, Due Today, Completed Courses) with click-to-filter
  - Filter bar (Search, Status, Due Filter, Prescriber, Reset)
  - `DataTable.vue` with columns: Case / Patient, Medication & Dose, Frequency, From → To, Progress, Prescribed By, Status
  - Row click navigates to `/portal/cases/${row.case_id}?tab=medications`.
- `resources/js/Pages/Cases/Show.vue`: accepts `initialTab` prop and syncs `activeTab`.
- Bilingual strings in `lang/en.json` and `lang/ar.json`.

## Mobile UI & Localization
- `lib/database/daos/medication_schedule_dao.dart`:
  - `MedicationOrderWithDoses` gains `patientSpecies`, `casePrimaryVetId`, `caseAssignedVetIds`, `endsAt`, `nextDueAt`, `skippedCount`.
  - `watchAllClinicOrders({required String tenantId})` joins active orders with non-deleted cases and patients.
- `lib/features/medications/data/medication_schedule_repository.dart`: adds `watchAllClinicOrders()`.
- `lib/features/medications/presentation/screens/medication_record_screen.dart`: offline-first MAR board with KPI summary, `My Cases`/`All Clinic` toggle, search, status & due filters, and row tap navigation to `AppRoutes.caseMedicationsPath(caseId)`.
- `lib/features/clinical_cases/presentation/screens/case_detail_screen.dart` & `lib/app/router/app_router.dart`: supports `?tab=medications` (`initialSection: 1`).
- Entry points: AppBar icon button on `CasesBoardScreen` and `ClinicalPlanScreen`, plus tile on `DoctorProfileScreen`.
- Bilingual strings in `lib/l10n/app_en.arb` and `lib/l10n/app_ar.arb`.

## Test Scenarios
- Backend (`tests/Feature/MedicationRecordIndexTest.php`):
  - Portal renders `Medications/Index` with `orders`, `pagination`, `stats`, `prescribers`, `filters`
  - Status (`active`, `completed`, `discontinued`, `all`), `scope` (`mine` vs `all`), `prescriber_id`, `due_filter` (`overdue`, `due_today`), and `search` filters
  - Server-side sorting (`started_at`, `patient_name`, `product_name`, `prescribed_by_name`, `duration_days`, `ends_at`, `status`)
  - Soft-deleted cases excluded
  - Case `show` `?tab=medications` sets `initialTab` to `medications` (invalid tab falls back to `visits`)
  - API `GET /api/v1/medication-orders` returns paginated data, meta, stats, and enforces tenant isolation.
- Mobile (`test/features/medications/medication_record_screen_test.dart`):
  - Renders clinic medication orders (patient, case number, medication/dose, date range, prescriber, progress, status)
  - Search, status filter, and overdue filter
  - Tapping a row triggers navigation to case medication tab.

## Verification
- **Backend MAR Suite (`php artisan test --compact tests/Feature/MedicationRecordIndexTest.php tests/Feature/MedicationSchedulePortalTest.php tests/Feature/MedicationScheduleTest.php tests/Feature/MedicationScheduleSyncTest.php`):** 22 passed, 416 assertions.
- **Full Backend Suite (`php artisan test --compact`):** 373 passed, 3 pre-existing/shared-DB unrelated failures (`CarePlanPortalTest`, `PlansAndSubscriptionsTest`, `SyncTest::test_pull_maps_clinical_case_id_to_case_id_for_progress_notes`).
- **Pint (`vendor/bin/pint --dirty --format agent`):** Passed.
- **Web Build:** Intentionally skipped after routine edits per Rule #10 (`public/build` remains clean until push/deploy).
- **Mobile Static Analysis (`flutter analyze`):** 0 issues found.
- **Mobile Tests:** `flutter test test/database/medication_schedule_dao_test.dart test/features/medications/medication_record_screen_test.dart` passed (2/2), and full `flutter test` passed (405/405 prior to DAO/screen test additions).

