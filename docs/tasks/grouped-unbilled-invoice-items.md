# Grouped Unbilled Doses & Care Tasks in Sales Invoices

- **Backend Branch:** `feat/grouped-unbilled-invoice-items`
- **Mobile Branch:** `feat/grouped-unbilled-invoice-items`
- **Status:** Completed (Verified)

## Overview
Aggregates repeated unbilled **Administered Doses** (`DoseAdministration` with the same `product_id`) and identical completed **Clinical Care Tasks** (`ClinicalCareTask` with the same `clinic_service_id`, `title`, and `unit_price`) into a single summarized sales invoice line item, while preserving per-record **double-billing prevention** via `sales_invoice_item_billables`.

## Database Schema (Tenant Connection)
- `sales_invoice_item_billables`:
  - `id` (UUID PK)
  - `sales_invoice_item_id` (UUID FK -> `sales_invoice_items.id` `cascadeOnDelete`)
  - `billable_type` (`varchar(64)`)
  - `billable_id` (UUID)
  - `timestamps`
  - Index `idx_sinv_item_billables_ref` on `['billable_type', 'billable_id']`
  - Backfills existing `sales_invoice_items` rows that have `billable_type` and `billable_id`.

## API & Behavior
- `GetUnbilledCaseItemsAction::forClinicalCase()` & `forReproductiveCase()`:
  - Groups unbilled doses by `product_id`, sums `dose_amount_base_units`, returns `billable_id` (first), `billable_ids` (all IDs), `grouped_count` (`N`), and `description` (`":name (:count doses)"` when `N > 1`).
  - Groups unbilled completed care tasks by `(clinic_service_id, title, unit_price)`, sums `quantity` (`N`), returns `billable_id`, `billable_ids`, `grouped_count` (`N`).
- `SaveSalesInvoiceRequest`, `CreateSalesInvoiceAction`, `UpdateSalesInvoiceAction`:
  - Accept `items.*.billable_ids` (`uuid[]`), validate against duplicate IDs within the invoice and across all active `sales_invoice_item_billables` / `sales_invoice_items`, and persist `sales_invoice_item_billables` rows.
- `SalesInvoiceTransformer::transformLine()`: exposes `billable_ids`.

## Test Scenarios
- `tests/Feature/GroupedUnbilledInvoiceItemsTest.php`
- `vet-manager-mobile/test/sales_invoices_test.dart`
