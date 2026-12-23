# Task #2: Daily & Weekly Clinical Plan + Clinic Service Catalog

- **Trello Card:** `#13` (`6b2ad4e4848e60846e381a8f`)
- **Backend Branch / PR:** `feat/clinical-care-plan` (merged in PR #19)
- **Mobile Counterpart:** [part-19-clinical-care-plan.md](../../../vet-manager-mobile/docs/tasks/part-19-clinical-care-plan.md)

## Overview
Adds a dedicated **Daily & Weekly Clinical Care Plan** view (Saturday–Friday weekly strip with case count badges + case-grouped daily list) backed by a **Clinic Service Catalog (`clinic_services`)** and **Clinical Care Tasks (`clinical_care_tasks`)** so doctors can track wound dressing changes, suture removals, rechecks, scheduled visits, and reproductive follow-ups in one place.

## Key Architectural Decisions
- **Zero-Dollar Invoice Transparency (No `is_billable` flag):** Every `completed` care task carries its snapshotted `unit_price` into future invoices—even `0.00` (displayed as `Free / Included`). `pending`, `skipped`, and `cancelled` tasks never enter invoices.
- **Auto-Cancel on Case Close/Discharge:** `UpdateCaseAction` automatically cancels all `pending` care tasks for a case when its status transitions to `closed` or `discharged`, while preserving `completed` history.
- **Separate from Medications:** Medications remain on their own schedule; the Clinical Plan surfaces a lightweight `pending_medication_doses_count` badge per case.

## Schema & Models
- `clinic_services` (`App\Models\ClinicService`): `name`, `code`, `category` (`ClinicServiceCategory`), `default_price`, `is_active`, `description`.
- `clinical_care_tasks` (`App\Models\ClinicalCareTask`): `case_id`, `patient_id`, `clinic_service_id`, `assigned_to_user_id`, `created_by_user_id`, `recurrence_group_id`, `recurrence` (`CareTaskRecurrence`: `once`, `daily`, `every_2_days`, `every_3_days`, `weekly`), `sequence_number`, `total_occurrences`, `title`, `category`, `due_date`, `due_time`, `unit_price`, `status` (`CareTaskStatus`: `pending`, `completed`, `skipped`, `cancelled`), `completed_at`, `completion_notes`, `linked_visit_id`, `skipped_at`, `skip_reason`, `notes`.
- `care_plan_reminder_logs` + `ClinicSettings::$notify_on_care_plan_due`.

## Endpoints & Sync
- Services: `GET|POST /api/v1/clinic-services`, `PUT|DELETE /api/v1/clinic-services/{clinicService}`
- Tasks & Plan: `GET|POST /api/v1/cases/{case}/care-tasks`, `POST /api/v1/care-tasks/{careTask}/{complete,reschedule,skip,cancel-series}`, `GET /api/v1/clinical-plan`
- Sync: `clinic_services` & `clinical_care_tasks` registered in `SyncController` and `ProcessSyncMutationsJob`.
- Scheduler: `SendCarePlanRemindersCommand` (`CarePlanDailyDigestNotification`).

## UI & Localization
- Web Portal: `ClinicalPlan/Index.vue` (`/portal/clinical-plan`), `Services/Index.vue` (`/portal/services`), `CareTaskModal.vue`, sidebar entries in `sidebar.json`, notification routing in `useNotifications.js`.
- Bilingual `lang/en.json` & `lang/ar.json`.

## Verification
- `tests/Feature/ClinicServicesAndCareTasksTest.php`, `tests/Feature/CarePlanReminderNotificationTest.php`, `tests/Feature/CarePlanSyncTest.php`, `tests/Feature/CarePlanPortalTest.php`.
