# Stock Adjustments & Source Traceability (`qty_adjust` — تعديل المخزن)

- **Backend Branch:** `feat/qty-adjustments`
- **Mobile Branch:** `feat/qty-adjustments`
- **Status:** Completed (Verified on Backend, Web Portal & Mobile)

## Overview
Replaces the ambiguous "Opening Stock / Direct Receive" action on Products with a dedicated **Stock Adjustments (`qty_adjustments`)** module (`opening_stock | increase | decrease` with mandatory `reason`) and adds explicit **`source_type`** tracking (`purchase_invoice | qty_adjust | purchase_return | sales_invoice | dose_administration | manual_waste`) to `inventory_batches` and `inventory_movement_ledger`.

## Key Architectural Decisions
- **Online-Only (Zero Sync / Zero Drift):** `qty_adjustments` is a back-office inventory audit entity and is NOT registered in Drift SQLite or `/api/v1/sync/*`.
- **Clean Separation from Purchases:**
  - Purchasing from a supplier happens strictly via **Purchase Invoices** (`source_type = purchase_invoice`).
  - Opening stock and manual quantity corrections (`opening_stock`, `increase`, `decrease`) happen in **Stock Adjustments** (`source_type = qty_adjust`) with a mandatory audit `reason`.
- **Batch & Ledger Traceability:**
  - `inventory_batches.source_type` tracks whether a batch originated from `purchase_invoice` or `qty_adjust` (backfilled on migration using `purchase_invoice_items.inventory_batch_id`).
  - `inventory_movement_ledger.source_type` records the exact source of every movement (`StockSourceType`), enabling filtering in Movement History and source badges on standalone purchase returns.
- **RBAC:** Read allowed for authenticated clinic staff; creating adjustments requires `inventory.edit_batches` or `billing.manage`.

## Database Schema (Tenant Connection)
- `inventory_batches` addition: `source_type` (`varchar(32)`, default `'qty_adjust'`, indexed).
- `inventory_movement_ledger` addition: `source_type` (`varchar(32)`, nullable, indexed).
- `qty_adjustments`: `id` (UUID PK), `product_id` (FK `inventory_products` `restrictOnDelete`), `inventory_batch_id` (nullable FK `inventory_batches` `nullOnDelete`), `adjustment_type` (`opening_stock|increase|decrease`), `batch_number` (`varchar(100)`), `expiration_date` (nullable `date`), `containers_count` (`unsigned int`, `CHECK > 0`), `base_quantity_per_container` (`decimal(12,4)`, `CHECK > 0`), `total_base_quantity` (`decimal(12,4)`, `CHECK > 0`), `unit_cost` (nullable `decimal(12,4)`, `CHECK >= 0`), `reason` (`text`), `recorded_by_user_id` (FK `users` `restrictOnDelete`), `timestamps`.

## API & Portal Contracts
- **API:** `GET /api/v1/qty-adjustments`, `POST /api/v1/qty-adjustments`.
- **Portal:** `GET /portal/qty-adjustments` (`DataTable.vue`), `GET /portal/qty-adjustments/create`, `POST /portal/qty-adjustments`.
- **UI Cleanup:** Removed `Opening Stock / Direct Receive` button from `Inventory/Index.vue` and `Inventory/Movements.vue`; updated `Dashboard.vue` restock CTAs to `/portal/purchases/create`; added `source_type` filter & badge in `Inventory/Movements.vue` and `PurchaseReturnForm.vue`.
