# Task #1: Medication Courses & Scheduled Doses (MAR) + Reminders

- **Trello Card:** `#12` (`6b2ad4e3250e52e52c283b73`)
- **Backend Branch / PR:** `feat/medication-schedule` (merged in PR #18)
- **Mobile Counterpart:** [part-18-medication-schedule-mar.md](../../../vet-manager-mobile/docs/tasks/part-18-medication-schedule-mar.md)

## Overview
Implements clinic-administered medication courses (`MedicationOrder`) at the **Case (Level 2)** level with auto-generated `pending` dose schedules (`ScheduledDose`). Inventory stock is **never** deducted when prescribing—only when a clinician confirms administration (`AdministerScheduledDoseAction`) via the FIFO/FEFO ledger.

## Key Architectural Decisions
- **First Dose Immediate vs. Pending Schedule:** Supports prescribing a multi-day course (e.g., every 6h/8h/12h/24h/48h or once) where pending doses remain scheduled until explicitly administered or skipped.
- **No Stock Deduction at Prescription Time:** Stock deduction happens strictly on `POST /api/v1/scheduled-doses/{dose}/administer` (creating a `DoseAdministration` linked to a `Visit` if provided).
- **Configurable Shift & Dose Reminders:** `ClinicSettings` stores `notify_on_medication_due`, `medication_reminder_lead_minutes`, and `medication_reminder_times` (multi-time daily shift digest).

## Schema & Models
- `medication_orders` (`App\Models\MedicationOrder`): `case_id`, `patient_id`, `product_id`, `prescribed_by_user_id`, `dose_amount_base_units`, `route`, `frequency` (`MedicationFrequency`: `once`, `q6h`, `q8h`, `q12h`, `q24h`, `q48h`), `interval_hours`, `duration_days`, `total_doses`, `started_at`, `status` (`active`, `completed`, `discontinued`), `instructions`.
- `scheduled_doses` (`App\Models\ScheduledDose`): `medication_order_id`, `case_id`, `patient_id`, `product_id`, `sequence_number`, `scheduled_at`, `status` (`pending`, `administered`, `skipped`, `cancelled`), `dose_administration_id`, `administered_at`, `skipped_at`, `skip_reason`, `reminder_sent_at`.

## Endpoints & Sync
- `GET /api/v1/cases/{case}/medication-orders`, `POST /api/v1/cases/{case}/medication-orders`
- `POST /api/v1/medication-orders/{order}/discontinue`
- `POST /api/v1/scheduled-doses/{dose}/administer`, `POST /api/v1/scheduled-doses/{dose}/skip`
- Sync: `medication_orders` and `scheduled_doses` registered in `SyncController` (delta pull) and `ProcessSyncMutationsJob` (push ingestion).
- Scheduler: `SendMedicationRemindersCommand` (`routes/console.php`).

## UI & Localization
- Web Portal: `Cases/Show.vue` (`Medication Schedule` tab), `Visits/Show.vue` (`Administer Medication Dose` modal), `Settings/Index.vue` (reminder settings), default visit title format matching mobile.
- Bilingual `lang/en.json` & `lang/ar.json`, including localized `DomainException` / `ValidationException` messages.

## Verification
- `tests/Feature/MedicationScheduleTest.php`, `tests/Feature/MedicationReminderNotificationTest.php`, `tests/Feature/MedicationScheduleSyncTest.php`, `tests/Feature/MedicationSchedulePortalTest.php`.
