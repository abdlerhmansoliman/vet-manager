# Purchase Invoices (Phase 2 — المشتريات وفواتير الشراء)

- **Backend Branch:** `feat/purchase-invoices`
- **Mobile Branch:** `feat/purchase-invoices`
- **Status:** Completed (Verified on `feat/purchase-invoices`)

## Overview
Implements full **Purchase Invoices** (`purchase_invoices`, `purchase_invoice_items`, and unified polymorphic `payments` via `HasPayments` trait) integrated with the existing pharmaceutical inventory engine (`ReceiveStockAction` -> `InventoryBatch` -> `InventoryContainer` -> `InventoryMovementLedger`), plus product-level default tax (`percentage|fixed`) & pricing (`tax_id`, `default_purchase_price`, `selling_price` on `inventory_products`), Product Details (+ Last 10 Movements) & Edit pages on Web & Mobile, conditional Payment Status (default Deferred), consolidated receive ledger entry, and a project-wide non-negative numeric input sanitization standard.

## Key Architectural Decisions
- **Online-Only (Zero Sync / Zero Drift):** Per `AGENTS.md` Section 1, Purchase Invoices & Payments are back-office billing entities and are NOT registered in Drift SQLite or `/api/v1/sync/*`.
- **Product Tax & Pricing Defaults:** `inventory_products` stores optional `tax_id`, `default_purchase_price`, and `selling_price`. Selecting a product in a purchase invoice auto-fills its default tax, purchase price, and `packaging_factor`, while each line item allows overriding the tax via a per-row `<select>`.
- **Invoice-Level Discount + Per-Item Tax (`InvoiceCalculator`, BCMath):**
  - `line_subtotal = containers_count * unit_price`; `subtotal = sum(line_subtotal)`.
  - Invoice-level discount (`discount_id` or manual `percentage` / `fixed`, capped at `subtotal`) is distributed proportionally across lines so each line's `tax_amount` is calculated on its net discounted amount (`line_net = line_subtotal - line_discount_share`, `line_tax = line_net * tax_rate / 100`, `line_total = line_net + line_tax`).
- **Batch & Expiry Lifecycle:**
  - `batch_number` and `expiration_date` are optional on `draft` invoices, and **strictly required** (`expiration_date > today`) when posting (`post` or `save_and_post: true`).
  - Clicking a product in the search bar above the table adds it with `containers_count = 1` or increments `containers_count` (`1 -> 2 -> 3`) if already present; a `+ Split Batch` action lets the user add a separate line for the same product with a different batch/expiry.
- **Inventory & Ledger Integration:** Posting calls `ReceiveStockAction` per item inside one tenant transaction with `operationId = $purchaseInvoice->id` (recorded on `inventory_movement_ledger.operation_id`), links `inventory_batch_id` on each item, updates `inventory_products.default_purchase_price`, and locks the invoice from further edits.
- **Portal Receive UX:** `+ New Purchase Invoice` (`/portal/purchases/create`) is the primary CTA on `Inventory/Index.vue`; `/portal/inventory/receive` remains as a secondary `Opening Stock / Direct Receive` option.
- **Project-Wide Positive Numeric Input Guard:** Prevents `-`, `+`, `e`, `E`, letters, symbols, and duplicate decimal dots (`12..3`) on Web (`resources/js/utils/numericInput.js`), Mobile (`PositiveDecimalInputFormatter` / `PositiveIntInputFormatter`), Backend FormRequests, and MySQL `CHECK` constraints.
- **RBAC:** Read allowed for authenticated clinic staff; Create / Update / Post / Delete / Record Payment require `billing.manage`.

## Database Schema (Tenant Connection)
- `inventory_products` additions: `tax_id` (nullable FK -> `taxes` `nullOnDelete`), `default_purchase_price` (`decimal(12,4)`, nullable), `selling_price` (`decimal(12,4)`, nullable).
- `purchase_invoices`: `id` (UUID PK), `invoice_number` (unique `PINV-YYYY-NNNN`), `supplier_invoice_number` (nullable), `supplier_id` (FK `suppliers` `restrictOnDelete`), `invoice_date`, `due_date` (nullable), `status` (`draft|posted|cancelled`), `subtotal`, `discount_id` (nullable FK `discounts` `nullOnDelete`), `discount_type` (`percentage|fixed`, nullable), `discount_value`, `discount_amount`, `tax_amount`, `total_amount`, `paid_amount`, `payment_status` (`unpaid|partial|paid`), `notes`, `created_by_user_id` (FK `users` `restrictOnDelete`), `posted_by_user_id` (nullable FK `users` `nullOnDelete`), `posted_at`, `timestamps`, `softDeletes`.
- `purchase_invoice_items`: `id` (UUID PK), `purchase_invoice_id` (FK `purchase_invoices` `cascadeOnDelete`), `product_id` (FK `inventory_products` `restrictOnDelete`), `batch_number` (nullable), `expiration_date` (nullable), `containers_count` (unsigned int), `base_quantity_per_container` (`decimal(12,4)`), `unit_price` (`decimal(12,4)`), `tax_id` (nullable FK `taxes` `nullOnDelete`), `tax_name` (nullable), `tax_rate` (`decimal(8,4)`), `tax_amount` (`decimal(12,4)`), `line_subtotal` (`decimal(12,4)`), `line_total` (`decimal(12,4)`), `inventory_batch_id` (nullable FK `inventory_batches` `nullOnDelete`), `timestamps`.
- `payments` (Polymorphic via `HasPayments` trait): `id` (UUID PK), `payable_type` (`VARCHAR(64)`, e.g. `'purchase_invoice'`), `payable_id` (UUID), `direction` (`in|out`), `amount` (`decimal(12,4)`), `payment_date`, `payment_method` (`cash|bank_transfer|card|check`), `reference_number` (nullable), `notes` (nullable), `recorded_by_user_id` (FK `users` `restrictOnDelete`), `timestamps`.

## API & Portal Contracts
- API (`/api/v1/purchases`): `index`, `store`, `show`, `update`, `destroy`, `post` (`POST /purchases/{purchaseInvoice}/post`), `storePayment` (`POST /purchases/{purchaseInvoice}/payments`).
- Portal (`/portal/purchases`): `index` (`DataTable.vue`), `create`, `store`, `show`, `edit`, `update`, `destroy`, `post`, `storePayment`.

## Test Scenarios
- `tests/Unit/InvoiceCalculatorTest.php`: mixed tax rates, proportional discount distribution, fixed discount cap, zero-rate precision.
- `tests/Feature/PurchaseInvoicesApiTest.php`: product pricing/tax fields, draft CRUD, post validation (`batch_number`/`expiration_date`), inventory & ledger linkage (`operation_id`, `inventory_batch_id`), split batch, immutability after post, partial/full/overpayment payments, negative input rejection, RBAC (`billing.manage`), tenant isolation.
- `tests/Feature/PurchaseInvoicesPortalTest.php`: Inertia pages (`Purchases/Index`, `Create`, `Show`, `Edit`), CRUD, post, payment, and 403 for unauthorized Doctor.
- `vet-manager-mobile/test/purchase_invoices_test.dart`: numeric formatters, repository parsing/requests, and screen widget tests.
