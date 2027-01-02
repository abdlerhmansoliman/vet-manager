# Case Note / Handover Instructions (`cases.notes`)

- **Trello Card**: `#15` — `add task at the case (note)` (`6b2e802d485df3e9428d5cf3`)
- **Backend/Web Branch**: `feat/client-attachments`
- **Mobile Branch**: `feat/client-attachments`
- **Status**: Completed (Verified)

---

## 1. Scope & Architecture
Allow doctors/receptionists to attach an optional **Case Note / Handover Instructions** (`notes`) directly when opening or editing a Level 2 Clinical Case, and display it prominently to any clinician working on that case (on Case Detail, Case Card, and Level 3 Visit context).

- **Database Parity**:
  - Backend (MySQL tenant): `cases.notes` (`TEXT`, nullable, after `final_diagnosis`).
  - Mobile (Drift SQLite v11): `ClinicalCasesTable.notes` (`TEXT`, nullable).
- **Bidirectional Sync**:
  - Pull: `SyncController::pull` returns `cases.notes`; Mobile `ConflictResolver` persists it.
  - Push: `ProcessSyncMutationsJob` ingests `notes` on both `create` (`upsert`) and `update`; Mobile `ClinicalCaseDao` enqueues `notes` on `openCase` and `updateCaseDiagnoses`.

---

## 2. Backend Contracts
- `OpenCaseRequest` & `UpdateCaseRequest`: `'notes' => ['nullable', 'string', 'max:5000']`.
- `OpenCaseDTO`, `UpdateCaseDTO`, `OpenCaseAction`, `UpdateCaseAction`, `ClinicalCaseTransformer`, `CaseSummaryService`: pass through `notes`.
- Web Portal: `Cases/Create.vue`, `Cases/Edit.vue`, `Cases/Show.vue`, `Visits/Show.vue`.

---

## 3. Mobile Parity & Verification
- `CaseSummaryEntity.notes`, `ICaseRepository`, `CaseRepositoryImpl`, `CaseDetailBloc` (`CaseDiagnosesUpdated.notes`), `patient_detail_screen.dart`, `cases_board_screen.dart`, `case_detail_screen.dart`, `case_card.dart`.
- Localization: `lang/en.json` & `lang/ar.json`; `lib/l10n/app_en.arb` & `lib/l10n/app_ar.arb`.
- Tests: `tests/Feature/CaseNotesTest.php` and `test/features/clinical_cases/case_notes_test.dart`.
