# Purchase Returns (Phase 4 — مرتجعات المشتريات)

- **Backend Branch:** `feat/purchase-returns`
- **Mobile Branch:** `feat/purchase-returns`
- **Status:** Completed (Verified on Backend, Web Portal & Mobile)

## Overview
Implements **Purchase Returns** (`invoice_linked` against a posted `PurchaseInvoice`, and `standalone` against a supplier + product + `InventoryBatch` for opening stock / direct-receive inventory) on top of a **unified returns schema** (`invoice_returns` and `invoice_return_items`) differentiated by `return_type` (`purchase | sales`) so upcoming Sales Returns share the same tables, payment morphs, and lifecycle.

## Key Architectural Decisions
- **Online-Only (Zero Sync / Zero Drift):** Per `AGENTS.md` Section 1, Purchase Returns & Refunds are back-office billing entities and are NOT registered in Drift SQLite or `/api/v1/sync/*`.
- **Unified Tables with Explicit Nullable FKs:** `invoice_returns` + `invoice_return_items` use `return_type` (`purchase | sales`) and `return_mode` (`invoice_linked | standalone`) with explicit nullable foreign keys (`purchase_invoice_id`, `sales_invoice_id`, `supplier_id`, `client_id`) for full MySQL referential integrity and clean queryability.
- **Original Invoice Status Preservation (`status` vs `return_status`):** Keep `purchase_invoices.status` strictly `draft | posted` (preserving payment acceptance and reporting invariants); add `return_status` (`none | partial | full`) and `returned_amount` (`decimal(12,4)`, default `0.0000`) on `purchase_invoices`. Update `PurchaseInvoice::remainingAmount()` to `max(0, total_amount - returned_amount - paid_amount)` and update `Purchases/Index` stats to reflect net amounts after posted returns.
- **Immutable Lifecycle (`draft | posted`):**
  - `draft` returns can be edited or deleted with zero stock or financial impact.
  - `posted` returns are permanently locked (no edits, no deletes, no re-posting).
- **Financial Settlement — Auto Credit Offset + Cash Refund for Excess (BCMath scale 4):**
  - For `invoice_linked` on post (inside tenant DB transaction with `lockForUpdate` on invoice and batches):
    - `invoice_remaining_before = max(0, invoice.total_amount - invoice.returned_amount - invoice.paid_amount)`
    - `credit_applied_amount = min(return.total_amount, invoice_remaining_before)`
    - `refundable_amount = return.total_amount - credit_applied_amount`
    - Increment `invoice.returned_amount += return.total_amount`, recompute `invoice.return_status` (`partial` vs `full`), and if new invoice remaining `== 0`, set `invoice.payment_status = paid`.
  - For `standalone`: `credit_applied_amount = 0.0000`, `refundable_amount = return.total_amount`.
  - Uses `HasPayments` with `payable_type = 'invoice_return'` registered in `AppServiceProvider::boot()` `Relation::morphMap`, `paymentDirection()` returning `PaymentDirection::In` for `purchase` returns (and `PaymentDirection::Out` for future `sales` returns).
  - `InvoiceReturn::remainingAmount()` computes `max(0, refundable_amount - paid_amount)`. If `refundable_amount == 0`, mark `payment_status = paid` automatically without inserting a 0-amount payment row.
  - On post, supports optional immediate refund (`payment_mode`: `unpaid` default deferred | `partial` | `paid`, with `method` and `reference`) against `refundable_amount`.
- **Pricing, Tax & Exact Proportional Discount Parity (BCMath scale 4):**
  - `invoice_linked`: `unit_price`, `tax_id`, `tax_name`, `tax_type`, `tax_rate` are locked to the original `purchase_invoice_item`. Original invoice-level discount is carried proportionally per unit so returning 100% of an invoice (in one full return or multiple partial returns) equals the original invoice `total_amount` to exact precision (reconciling final-unit rounding remainder on the last remaining unit of a line/invoice).
  - `standalone`: `unit_price` defaults to `batch.cost_per_base_unit * packaging_factor` (fallback `product.default_purchase_price`) and is editable (`>= 0`); `tax_id` defaults to `product.tax_id` and is editable; optional return-level discount (`discount_id` or `discount_type` + `discount_value`).
- **Batch-Targeted Sealed-Container Inventory Deduction (Including Expired Batches):**
  - Purchase returns strictly accept whole **`ContainerStatus::Sealed`** containers (`containers_count >= 1`, integer) from the exact `inventory_batch_id`. Open (`Open`) and depleted (`Depleted`) containers are never eligible.
  - **Expired batches (`expiration_date < today`) ARE allowed** for supplier returns (unlike FEFO `InventoryDeductionService`).
  - Max returnable qty for an `invoice_linked` line = `min(purchased_containers - previously_posted_returned_containers, batch_sealed_containers_count)`.
  - Max returnable qty for a `standalone` line = `batch_sealed_containers_count`.
  - Dedicated `DeductBatchContainersAction` (or `InventoryReturnService`) locks the product and batch, selects `containers_count` `Sealed` containers from that exact batch, marks them `Depleted` (`current_base_balance = 0`, `depleted_at = now()`), decrements `inventory_batches.current_base_balance`, writes an immutable negative ledger entry with `StockMovementType::PurchaseReturn` (`purchase_return`) and `operation_id = $return->id`, and calls `InventoryStockAlertService::evaluateAfterDeduction()`.
- **Positive Numeric Input Guard & RBAC:** Project-wide non-negative numeric sanitization (`numericInput.js`, FormRequests, MySQL `CHECK` constraints). Read allowed for authenticated clinic staff; create, update, delete, post, and record refund require `billing.manage`.

## Database Schema (Tenant Connection)
- `purchase_invoices` additions:
  - `return_status` (`varchar(16)`, default `'none'`, indexed)
  - `returned_amount` (`decimal(12,4)`, default `'0.0000'`)
  - MySQL `CHECK (returned_amount >= 0)`
- `invoice_returns`:
  - `id` (UUID PK), `return_number` (unique `PRET-YYYY-NNNN` / `SRET-YYYY-NNNN`), `return_type` (`varchar(16)`: `purchase|sales`, indexed), `return_mode` (`varchar(24)`: `invoice_linked|standalone`, indexed)
  - `purchase_invoice_id` (nullable UUID FK -> `purchase_invoices` `restrictOnDelete`), `sales_invoice_id` (nullable UUID FK -> `sales_invoices` `restrictOnDelete`)
  - `supplier_id` (nullable UUID FK -> `suppliers` `restrictOnDelete`), `client_id` (nullable UUID FK -> `clients` `restrictOnDelete`), `customer_name` (`varchar(191)`, nullable), `customer_phone` (`varchar(64)`, nullable)
  - `return_date` (`date`), `status` (`varchar(16)`: `draft|posted`, default `'draft'`, indexed)
  - `subtotal` (`decimal(12,4)`), `discount_id` (nullable UUID FK -> `discounts` `nullOnDelete`), `discount_type` (`varchar(16)`, nullable), `discount_value` (`decimal(12,4)`, default `0`), `discount_amount` (`decimal(12,4)`, default `0`), `tax_amount` (`decimal(12,4)`, default `0`), `total_amount` (`decimal(12,4)`, default `0`)
  - `credit_applied_amount` (`decimal(12,4)`, default `0`), `refundable_amount` (`decimal(12,4)`, default `0`), `paid_amount` (`decimal(12,4)`, default `0`), `payment_status` (`varchar(16)`: `unpaid|partial|paid`, default `'unpaid'`)
  - `reason` (`text`, nullable), `notes` (`text`, nullable), `created_by_user_id` (UUID FK -> `users` `restrictOnDelete`), `posted_by_user_id` (nullable UUID FK -> `users` `nullOnDelete`), `posted_at` (`timestamp`, nullable), `timestamps`, `softDeletes`
  - Indexes: `idx_inv_ret_type_date` (`return_type`, `return_date`), `idx_inv_ret_status` (`return_type`, `status`), `idx_inv_ret_purchase_inv` (`purchase_invoice_id`, `status`), `idx_inv_ret_sales_inv` (`sales_invoice_id`, `status`), `idx_inv_ret_supplier` (`supplier_id`, `return_date`)
  - MySQL `CHECK` constraints: `subtotal >= 0`, `discount_value >= 0`, `discount_amount >= 0`, `tax_amount >= 0`, `total_amount >= 0`, `credit_applied_amount >= 0`, `refundable_amount >= 0`, `paid_amount >= 0`
- `invoice_return_items`:
  - `id` (UUID PK), `invoice_return_id` (UUID FK -> `invoice_returns` `cascadeOnDelete`)
  - `purchase_invoice_item_id` (nullable UUID FK -> `purchase_invoice_items` `restrictOnDelete`), `sales_invoice_item_id` (nullable UUID FK -> `sales_invoice_items` `restrictOnDelete`)
  - `product_id` (nullable UUID FK -> `inventory_products` `restrictOnDelete`), `inventory_batch_id` (nullable UUID FK -> `inventory_batches` `restrictOnDelete`)
  - `batch_number` (`varchar(100)`, nullable), `expiration_date` (`date`, nullable), `description` (`varchar(255)`)
  - `containers_count` (`unsigned int`, nullable — required for purchase returns), `quantity` (`decimal(12,4)` — equals `containers_count` for purchase returns, supports fractional for future sales returns), `base_quantity_per_container` (`decimal(12,4)`, nullable)
  - `unit_price` (`decimal(12,4)`), `discount_amount` (`decimal(12,4)`, default `0`), `tax_id` (nullable UUID FK -> `taxes` `nullOnDelete`), `tax_name` (`varchar(191)`, nullable), `tax_type` (`varchar(16)`, default `'percentage'`), `tax_rate` (`decimal(8,4)`, default `0`), `tax_amount` (`decimal(12,4)`, default `0`), `line_subtotal` (`decimal(12,4)`), `line_total` (`decimal(12,4)`), `affects_inventory` (`boolean`, default `true`), `timestamps`
  - Indexes: `idx_inv_ret_items_ret` (`invoice_return_id`), `idx_inv_ret_items_pinv_item` (`purchase_invoice_item_id`), `idx_inv_ret_items_batch` (`inventory_batch_id`)
  - MySQL `CHECK` constraints: `quantity > 0`, `unit_price >= 0`, `discount_amount >= 0`, `tax_rate >= 0`, `tax_amount >= 0`, `line_subtotal >= 0`, `line_total >= 0`, `(containers_count IS NULL OR containers_count > 0)`
- **Enums:**
  - `ReturnType` (`Purchase = 'purchase'`, `Sales = 'sales'`)
  - `ReturnMode` (`InvoiceLinked = 'invoice_linked'`, `Standalone = 'standalone'`)
  - `ReturnStatus` (`Draft = 'draft'`, `Posted = 'posted'`)
  - `InvoiceReturnStatus` (`None = 'none'`, `Partial = 'partial'`, `Full = 'full'`)
  - `StockMovementType` additions: `PurchaseReturn = 'purchase_return'` (deduction), `SalesReturn = 'sales_return'` (restock)

## API & Portal Contracts
- **API (`/api/v1/purchase-returns`):**
  - `GET /api/v1/purchase-returns` (`index` — filters: `search`, `supplier_id`, `return_mode`, `status`, `payment_status`, `purchase_invoice_id`)
  - `GET /api/v1/purchase-returns/invoices/{purchaseInvoice}/returnable-items` (`returnableInvoiceItems`)
  - `GET /api/v1/purchase-returns/batches` (`returnableBatches` — `?product_id=` returns batches with `sealed_containers_count > 0`, including expired)
  - `POST /api/v1/purchase-returns` (`store`)
  - `GET /api/v1/purchase-returns/{invoiceReturn}` (`show`)
  - `PUT /api/v1/purchase-returns/{invoiceReturn}` (`update`)
  - `DELETE /api/v1/purchase-returns/{invoiceReturn}` (`destroy`)
  - `POST /api/v1/purchase-returns/{invoiceReturn}/post` (`post`)
  - `POST /api/v1/purchase-returns/{invoiceReturn}/payments` (`storePayment`)
- **Portal (`/portal/purchase-returns`):**
  - `index` (`DataTable.vue` with server-side sorting and `paginate(20)->withQueryString()`), `create` (supports `?purchase_invoice_id=` for invoice-linked or standalone mode), `returnableInvoiceItems`, `store`, `show`, `edit`, `update`, `destroy`, `post`, `storePayment`.
- **Integration Updates:** `Purchases/Index.vue` (net stats & `return_status` badge/filter) and `Purchases/Show.vue` (`+ Create Return` CTA on posted invoices with remaining returnable items, plus linked returns list).

## Web & Mobile UI + Bilingual Localization
- **Web Portal:**
  - `resources/js/Pages/PurchaseReturns/Index.vue`, `Create.vue`, `Edit.vue`, `Show.vue`, plus reusable form component `resources/js/Components/PurchaseReturns/PurchaseReturnForm.vue`.
  - Sidebar navigation entry in `ClinicLayout.vue` and `Purchases/Show.vue` / `Purchases/Index.vue` integration.
  - Complete bilingual translations in `lang/en.json` and `lang/ar.json` with full RTL/LTR logical classes.
- **Mobile (`vet-manager-mobile`):**
  - Online-only via `/api/v1/purchase-returns` (no Drift tables, no offline sync); can follow right after Backend + Web verification.

## Test Scenarios (27 Scenarios & Edge Cases)

### A. Invoice-Linked Purchase Returns
1. **Single partial return:** Invoice has Product A (10) and Product B (20) → return 4 of A → original invoice `return_status = partial`, remaining returnable = 6 of A and 20 of B.
2. **Multiple partial returns up to full return:** First return (4 of A), second return (6 of A + 20 of B) → `return_status` transitions automatically to `full`; any 3rd return attempt on the same invoice is rejected (`422`).
3. **Overlapping drafts / concurrency:** Two drafts each requesting 7 of 10 on the same line → posting the first succeeds (3 remaining); posting the second fails with `422` under `lockForUpdate`.
4. **Quantity exceeding remaining invoice qty:** Rejected (`422`) on both store/update and post.
5. **Item not belonging to target invoice:** Passing a `purchase_invoice_item_id` from another invoice or non-existent → rejected (`422`).
6. **Duplicate `purchase_invoice_item_id` in the same return:** Rejected (`422`) to prevent splitting a line to bypass max quantity checks.
7. **Return against `draft` or soft-deleted purchase invoice:** Rejected (`422`) — only `posted` invoices are returnable.

### B. Inventory, Batches & Containers
8. **Batch partially consumed/sold prior to return:** Purchased 10 in `Batch B1`, consumed/sold 6 and opened 1 (3 `Sealed` + 1 `Open` left) → max returnable = `3`; requesting 4 is rejected (`422`).
9. **Open container protection:** `Open` containers are never counted as returnable and never deducted by a purchase return.
10. **Expired batch return allowed:** Batch with `expiration_date < today` and `Sealed` containers IS allowed for supplier return (unlike FEFO sales/clinical deduction).
11. **Split batch on same invoice:** Invoice has same product across two lines (`B1`, `B2`) → returning line `B2` deducts exclusively from `B2`, leaving `B1` untouched.
12. **Ledger & stock alert side effects:** Posting marks deducted `Sealed` containers `Depleted`, decrements `inventory_batches.current_base_balance`, writes negative `StockMovementType::PurchaseReturn` (`purchase_return`) ledger row with `operation_id = return.id`, and triggers `InventoryStockAlertService::evaluateAfterDeduction()`.
13. **Positive numeric input guard:** Rejects `quantity <= 0`, fractional quantities (`1.5`), negative numbers, non-numeric strings, and `unit_price < 0` (FormRequest + MySQL `CHECK`).

### C. Standalone Purchase Returns
14. **Standalone return of opening/direct-receive stock:** Select supplier + product + batch (`Sealed > 0`) + qty <= sealed containers → deducts from specified batch, `credit_applied_amount = 0`, `refundable_amount = total_amount`.
15. **Batch product mismatch:** Passing `inventory_batch_id` belonging to a different product → rejected (`422`).
16. **Duplicate `inventory_batch_id` in same standalone return:** Rejected (`422`).
17. **Editable price, tax & optional discount:** Standalone lines accept edited `unit_price`, `tax_id`, and return-level discount (`percentage` / `fixed`).

### D. Accounting Accuracy, Credit Offset & Refunds
18. **Full return proportional discount & mixed tax rounding parity:** Invoice with invoice-level discount (`percentage` or `fixed`) and mixed line taxes (`percentage` and `fixed`) → returning 100% of the invoice (in one full return or multiple partial returns) produces a sum of `total_amount` exactly equal to the original invoice `total_amount` with zero rounding drift.
19. **Financial settlement (3 cases):**
    - **Case (a) `invoice_remaining >= return_total`:** Invoice 5,000, paid 2,000 (remaining 3,000), return 1,000 → `credit_applied = 1,000`, `refundable = 0`, return auto-marks `paid` with zero `payments` rows, invoice remaining becomes `2,000`.
    - **Case (b) `0 < invoice_remaining < return_total`:** Invoice 5,000, paid 4,500 (remaining 500), return 1,000 → `credit_applied = 500`, `refundable = 500`, original invoice auto-marks `paid` (remaining 0), return tracks `500` refundable (`payments` with `direction = 'in'`).
    - **Case (c) Fully paid invoice or standalone return:** `credit_applied = 0`, `refundable = 1,000` → supports `unpaid` (deferred), `partial`, or `paid` immediate refund in `payments` (`direction = 'in'`).
20. **Prevent overpayment on original invoice after return:** Invoice 5,000 with posted return 1,000 → `RecordPaymentAction` on the original invoice rejects any payment > `4,000`.
21. **Prevent over-refund, refund on draft, or refund when `refundable_amount == 0`:** Rejected (`422`).
22. **Zero-total return (free samples at price 0):** Posts and deducts inventory cleanly, auto-marks `payment_status = paid` without inserting a 0-amount payment row.
23. **Purchase dashboard net stats:** `Purchases/Index` `total_unpaid` and net totals reflect posted returns accurately.

### E. Lifecycle, RBAC & Tenant Isolation
24. **Posted immutability:** `PUT`, `DELETE`, and duplicate `POST .../post` on a `posted` return are rejected (`422`).
25. **Draft CRUD:** Updating and deleting `draft` returns succeeds with zero inventory or original invoice side effects.
26. **RBAC (`billing.manage`):** Staff without `billing.manage` can read (`GET`) but receive `403` on create/update/delete/post/record-refund.
27. **Tenant isolation:** Tenant B cannot view or create returns against Tenant A's invoices or batches.

### Test Files Mapping
- `tests/Unit/InvoiceReturnCalculatorTest.php` (Scenario 18 & proportional discount/tax rounding edge cases)
- `tests/Feature/PurchaseReturnsApiTest.php` (Scenarios 1–27 API, DB, inventory, payments, RBAC, tenancy)
- `tests/Feature/PurchaseReturnsPortalTest.php` (Inertia pages `PurchaseReturns/Index`, `Create`, `Show`, `Edit`, `Purchases/Show` & `Index` integration, portal CRUD/post/refund, `403` RBAC)

## Phased Implementation Plan
1. **Phase 1:** Task specification (`docs/tasks/purchase-returns.md`, `docs/tasks/README.md`) & feature branch (`feat/purchase-returns`).
2. **Phase 2:** Database migrations (`purchase_invoices` additions, `invoice_returns`, `invoice_return_items`), Enums, Models, and `Relation::morphMap`.
3. **Phase 3:** TDD PHPUnit tests (`InvoiceReturnCalculatorTest`, `PurchaseReturnsApiTest`, `PurchaseReturnsPortalTest`) covering all 27 scenarios.
4. **Phase 4:** Services, Actions, FormRequests, Transformers, API & Portal Controllers, and Routes.
5. **Phase 5:** Web Portal Vue pages & components, bilingual localization (`lang/en.json`, `lang/ar.json`), `npm run build`, Laravel Pint, full PHPUnit verification, and documentation synchronization.
