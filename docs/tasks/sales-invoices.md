# Sales Invoices (Phase 3 — المبيعات وفواتير الحالات والمرضى)

- **Backend Branch:** `feat/sales-invoices`
- **Mobile Branch:** `feat/sales-invoices`
- **Status:** Completed (Verified on `feat/sales-invoices`)

## Overview
Implements **Sales Invoices** (`sales_invoices`, `sales_invoice_items`, and unified polymorphic `payments` via `HasPayments` with `PaymentDirection::In`) focused on clinical case & patient billing:
- Automatically pulls unbilled **Administered Doses** (`DoseAdministration`, priced per base unit `selling_price / packaging_factor`, `deducts_inventory = false` since stock was already deducted at administration) and completed **Clinical Care Tasks** (`ClinicalCareTask`, `deducts_inventory = false`).
- Allows adding additional **Clinical Services** (`ClinicService`, with optional default `tax_id`) and **Take-Home Pharmacy Products** (`InventoryProduct`, dispensed in full containers `containers_count`, `deducts_inventory = true` via `InventoryDeductionService` FEFO on post).
- Uses polymorphic `billable_type` / `billable_id` on `sales_invoice_items` as the single source of truth for unbilled detection, preventing double-billing while remaining 100% compatible with Mobile offline sync.

## Key Architectural Decisions
- **Online-Only (Zero Sync / Zero Drift):** Per `AGENTS.md` Section 1, Sales Invoices & Payments are back-office billing entities and are NOT registered in Drift SQLite or `/api/v1/sync/*`. On Mobile, opening a case for billing while online automatically triggers a quick `SyncEngine` push if pending mutations exist so newly administered doses appear immediately.
- **Polymorphic `billable` Single Source of Truth:** `sales_invoice_items` stores nullable `billable_type` (`dose_administration` | `care_task`) and `billable_id` (UUID) with an index. A dose or completed care task is considered billed iff an item references it on a non-deleted `sales_invoice`. Unbilled cases queue shows ONLY cases with `unbilled_count > 0`; once billed, the case disappears automatically and reappears only if new doses/completed tasks are added.
- **Immutable Accounting Lifecycle (`draft` | `posted`):**
  - `draft` invoices can be edited or deleted (deleting a draft frees its `billable` items automatically). Draft detail views also alert if new unbilled items were added to the case after draft creation.
  - `posted` invoices are permanently locked (no edits, no deletes, no cancellation — future returns/adjustments will use Sales Returns / Credit Notes).
- **Snapshot Pricing & Taxes:** `sales_invoice_items` snapshots `description`, `unit_label`, `unit_price`, `tax_id`, `tax_name`, `tax_type` (`percentage|fixed`), `tax_rate`, `tax_amount`, `line_subtotal`, `line_total`. `clinic_services` gains nullable `tax_id` (FK -> `taxes`).
- **Unified Polymorphic Payments (`HasPayments`):** Reuses `payments` (`payable_type = 'sales_invoice'`, `direction = 'in'`). Default payment mode on creation/posting is **`paid`** (full payment, default `cash`), switchable to **`partial`** (reveals `due_date`, `initial_payment_amount`, `method`, `reference`) or **`unpaid`** (deferred, reveals `due_date`). Zero-total posted invoices mark `payment_status = 'paid'` without inserting a 0-amount payment row.
- **Inventory Deduction Scope:** Only `pharmacy_product` items (`deducts_inventory = true`) deduct stock upon posting (`quantity * packaging_factor` via `InventoryDeductionService::deduct()` with `StockMovementType::Dispense` and `idempotencyKey`).
- **RBAC:** Read allowed for authenticated clinic staff; Create / Update / Delete / Post / Record Payment require `billing.manage`.

## Database Schema (Tenant Connection)
- `clinic_services` addition: `tax_id` (nullable UUID FK -> `taxes` `nullOnDelete`).
- `sales_invoices`: `id` (UUID PK), `invoice_number` (unique `SINV-YYYY-NNNN`), `client_id` (FK `clients` `restrictOnDelete`), `patient_id` (nullable FK `patients` `nullOnDelete`), `case_id` (nullable FK `cases` `nullOnDelete`), `reproductive_case_id` (nullable FK `reproductive_cases` `nullOnDelete`), `invoice_date` (date), `due_date` (nullable date), `status` (`draft|posted`), `subtotal`, `discount_id` (nullable FK `discounts` `nullOnDelete`), `discount_type` (`percentage|fixed`, nullable), `discount_value`, `discount_amount`, `tax_amount`, `total_amount`, `paid_amount`, `payment_status` (`unpaid|partial|paid`), `notes`, `created_by_user_id` (FK `users` `restrictOnDelete`), `posted_by_user_id` (nullable FK `users` `nullOnDelete`), `posted_at`, `timestamps`, `softDeletes`.
- `sales_invoice_items`: `id` (UUID PK), `sales_invoice_id` (FK `sales_invoices` `cascadeOnDelete`), `item_type` (`administered_dose|pharmacy_product|service`), `billable_type` (nullable `varchar(64)`), `billable_id` (nullable UUID), `product_id` (nullable FK `inventory_products` `restrictOnDelete`), `clinic_service_id` (nullable FK `clinic_services` `restrictOnDelete`), `description`, `quantity` (`decimal(12,4)`), `unit_label` (nullable `varchar(32)`), `unit_price` (`decimal(12,4)`), `tax_id` (nullable FK `taxes` `nullOnDelete`), `tax_name`, `tax_type` (`percentage|fixed`), `tax_rate` (`decimal(8,4)`), `tax_amount` (`decimal(12,4)`), `line_subtotal` (`decimal(12,4)`), `line_total` (`decimal(12,4)`), `deducts_inventory` (boolean), `timestamps`.

## API & Portal Contracts
- API (`/api/v1/sales`): `index`, `unbilledCases` (`GET /sales/unbilled-cases`), `unbilledCaseItems` (`GET /sales/cases/{case}/unbilled-items`), `unbilledReproductiveCaseItems` (`GET /sales/reproductive-cases/{reproductiveCase}/unbilled-items`), `store`, `show`, `update`, `destroy`, `post` (`POST /sales/{salesInvoice}/post`), `storePayment` (`POST /sales/{salesInvoice}/payments`).
- Portal (`/portal/sales`): `index` (`DataTable.vue` + Unbilled Cases queue), `create`, `unbilledItems`, `store`, `show`, `edit`, `update`, `destroy`, `post`, `storePayment`.
- Case/Patient Integration: `Cases/Show.vue` and `Patients/Show.vue` display unbilled badge, `"Create Invoice"` CTA, and case sales invoices list.

## Test Scenarios
- `tests/Feature/SalesInvoicesApiTest.php`: `clinic_services.tax_id`, unbilled cases & items discovery, reappearance on new dose/task, draft deletion restoring unbilled items, double-billing prevention (`422`), draft CRUD & posted immutability, post stock deduction only for `pharmacy_product`, insufficient stock `422`, `paid`/`partial`/`unpaid`/zero-total payment modes, partial/overpayment/draft payment guards, negative input rejection, RBAC (`billing.manage`), tenant isolation.
- `tests/Feature/SalesInvoicesPortalTest.php`: Inertia pages (`Sales/Index`, `Create`, `Show`, `Edit`), `Cases/Show` unbilled count, `Services/Index` `tax_id`, portal CRUD/post/payment, `403` for unauthorized staff.
- `vet-manager-mobile/test/sales_invoices_test.dart`: DTO parsing, repository requests, offline guard, and widget tests.

## Visit-to-Case Medication Schedule Fixes (Included in Branch)
- **`VisitController::administerDose`**: Fixed missing `visit_id => $visit->id` when administering a single dose from inside a Level 3 Visit.
- **Direct & Course Visit Linkage (`MedicationSchedulePanel.vue`, `ClinicalCaseController.php`, `ScheduledDoseTransformer.php`)**:
  - Case Medications tab now displays both Medication Courses (`medicationOrders`) and direct single doses (`singleDoses`) administered inside visits, with clickable visit badges (`/portal/visits/{visit_id}`) on both course doses and single doses.
- **Mandatory Open Visit for New Prescriptions (`MedicationSchedulePanel.vue`, `MedicationCourseModal.vue`)**:
  - When `openVisits.length === 0`, the Case Medications tab replaces `+ Add Medication Course` with `+ Open Visit to Prescribe` (`/portal/visits/create?case_id=...`) so courses cannot be started orphaned outside a visit from the UI.
  - When `openVisits.length > 0`, `visit_id` is required in `MedicationCourseModal.vue` and auto-defaults to the first open visit.

## Final Verification
- **Backend PHPUnit (`SalesInvoicesApiTest`, `SalesInvoicesPortalTest`, `MedicationSchedulePortalTest`, `MedicationScheduleTest`, `ClinicWebPortalTest`):** All passing.
- **Laravel Pint:** Passed.
- **Mobile (`vet-manager-mobile`):** `flutter analyze` (0 issues) & `flutter test` (386/386 passed), merged into `main`.
