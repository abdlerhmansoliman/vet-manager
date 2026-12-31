# Direct Pharmacy Sales (Walk-in / OTC Sales)

- **Backend Branch:** `feat/pharmacy-direct-sales`
- **Mobile Branch:** `feat/pharmacy-direct-sales`
- **Status:** Completed (Verified on `feat/pharmacy-direct-sales`)

## Overview
Adds fast **Direct Pharmacy Sales (Walk-in / OTC)** on top of the unified `sales_invoices`, `sales_invoice_items`, `payments`, and FEFO `InventoryDeductionService` engine (`SalesInvoiceType::Pharmacy`), supporting:
- **Walk-in Customer (no registration required)** with optional `customer_name` & `customer_phone`, OR **Registered Client**.
- **Walk-in Credit Guard:** Invoices without a registered `client_id` must be paid in full (`payment_mode = 'paid'`); `partial` and `unpaid` require a registered client.
- **Pharmacy-Only Line Items:** Direct pharmacy sales accept only `pharmacy_product` items in whole containers (`deducts_inventory = true` via FEFO `StockMovementType::Dispense` on post).
- **Fast POS Form** on Web (`/portal/sales/pharmacy/create`) and Mobile (`/sales/create?type=pharmacy`), plus a shortcut from `/portal/inventory` and `sale_type` filtering on `/portal/sales` & `/api/v1/sales`.

## Database Schema (Tenant Connection)
- `sales_invoices` modifications (`2026_12_30_100000_add_pharmacy_direct_sales_columns_to_sales_invoices.php`):
  - `sale_type` (`varchar(24)`, default `'clinical'`, indexed; `idx_sinv_sale_type_date` on `['sale_type', 'invoice_date']`).
  - `client_id` made nullable (`foreignUuid('client_id')->nullable()->constrained('clients')->restrictOnDelete()`).
  - `customer_name` (`varchar(191)`, nullable).
  - `customer_phone` (`varchar(64)`, nullable).

## API & Portal Contracts
- `GET /api/v1/sales` & `GET /portal/sales`: support `?sale_type=clinical|pharmacy` filter and search by `customer_name` / `customer_phone`.
- `POST /api/v1/sales` & `POST /portal/sales`: accept `sale_type` (`clinical|pharmacy`), nullable `client_id`, `customer_name`, `customer_phone`.
- `GET /portal/sales/pharmacy/create`: dedicated Pharmacy POS Inertia page (`Sales/PharmacyCreate`).
- `SalesInvoiceTransformer`: exposes `sale_type`, nullable `client_id`, `customer_name`, `customer_phone`, `display_customer_name`.

## Web & Mobile UI
- **Web Portal:**
  - `resources/js/Components/Sales/PharmacySaleForm.vue` & `resources/js/Pages/Sales/PharmacyCreate.vue`
  - `resources/js/Pages/Sales/Edit.vue` (routes `sale_type === 'pharmacy'` drafts to `PharmacySaleForm.vue`)
  - `resources/js/Pages/Sales/Index.vue` (`+ Pharmacy Sale`, `sale_type` filter, badge, `display_customer_name`)
  - `resources/js/Pages/Sales/Show.vue` (`sale_type` badge, `display_customer_name`, walk-in post payment guard)
  - `resources/js/Pages/Inventory/Index.vue` (`+ Pharmacy Sale` shortcut)
- **Mobile (`vet-manager-mobile`, Online-Only):**
  - `SalesInvoicesRepository`, `SalesScreen`, `SalesFormScreen`, `SalesDetailScreen`, `AppRouter`, EN/AR ARB.

## Test Scenarios
- `tests/Feature/PharmacyDirectSalesTest.php`: walk-in pharmacy sale & FEFO stock deduction, walk-in credit guard (`422` on store & draft post), registered client partial/unpaid pharmacy sale, rejection of non-pharmacy items & fractional quantities, clinical `client_id` requirement, insufficient stock `422`, `sale_type` filtering & `customer_name` search, Portal Inertia & RBAC (`billing.manage`).
- `vet-manager-mobile/test/sales_invoices_test.dart`: Pharmacy Direct Sale DTO, repository, and widget tests.
