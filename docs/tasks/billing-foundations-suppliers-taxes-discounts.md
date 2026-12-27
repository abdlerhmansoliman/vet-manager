# Billing Foundations: Suppliers, Taxes & Discounts (Phase 1)

- **Backend Branch:** `feat/billing-foundations`
- **Mobile Branch:** `feat/billing-foundations`
- **Status:** Verified (Ready for PR)

## Overview
Establishes the shared master-data foundations required for upcoming **Purchase Invoices** and **Sales Invoices** across Backend (Laravel 13 + MySQL), Web Portal (Vue 3 + Inertia), and Mobile (Flutter online-only REST API via `ApiClient`):
1. **Suppliers (`suppliers`)** — vendors & distributors supplying pharmaceuticals and clinic inventory.
2. **Taxes (`taxes`)** — configurable percentage tax rules scoped to `both`, `sales`, or `purchases`.
3. **Discounts (`discounts`)** — configurable `percentage` or `fixed` discount rules scoped to `both`, `sales`, or `purchases`.

## Key Architectural Decisions
- **Lean, Zero-Bloat Schemas:** Matches `Client` simplicity — no speculative fields (`payment_terms_days`, `opening_balance`, or supplier `code` omitted).
- **RBAC (`billing.manage`):**
  - Any authenticated tenant staff member can read (`GET` / sync `pull`) suppliers, taxes, and discounts.
  - Create, update, archive/soft-delete, and sync `push` mutations require `$user->hasPermission('billing.manage')` (granted by default to `Owner`, `Counter`, and `Receptionist`).
- **Scope Filtering Semantics:** Filtering by `scope=sales` returns rows where `scope IN ('sales', 'both')`; filtering by `scope=purchases` returns rows where `scope IN ('purchases', 'both')`.
- **Separate Web Portal Navigation:** Keeps 3 separate sidebar links and pages (`/portal/suppliers`, `/portal/taxes`, `/portal/discounts`) until full invoicing modules are consolidated.

## Database Schema (Tenant Connection)
- `suppliers`: `id` (UUID PK), `name` (191, indexed), `contact_person` (191, nullable), `phone` (32, nullable, indexed), `email` (191, nullable), `address` (text, nullable), `tax_number` (64, nullable), `notes` (text, nullable), `timestamps`, `softDeletes`, `updated_at` indexed.
- `taxes`: `id` (UUID PK), `name` (191, indexed), `rate` (`decimal(8,4)`, 0..100), `scope` (16, `both|sales|purchases`, default `both`, indexed), `is_active` (bool, default `true`, indexed), `timestamps`, `softDeletes`, `updated_at` indexed.
- `discounts`: `id` (UUID PK), `name` (191, indexed), `type` (16, `percentage|fixed`, default `percentage`), `value` (`decimal(12,4)`), `scope` (16, `both|sales|purchases`, default `both`, indexed), `is_active` (bool, default `true`, indexed), `timestamps`, `softDeletes`, `updated_at` indexed.

## API, Portal & Sync Contracts
- **API v1 (`/api/v1`):**
  - `GET/POST /api/v1/suppliers`, `GET/PUT/DELETE /api/v1/suppliers/{supplier}` (`?search=`)
  - `GET/POST /api/v1/taxes`, `PUT/DELETE /api/v1/taxes/{tax}` (`?active_only=`, `?scope=`)
  - `GET/POST /api/v1/discounts`, `PUT/DELETE /api/v1/discounts/{discount}` (`?active_only=`, `?scope=`)
- **Portal (`/portal`):**
  - `GET/POST /portal/suppliers`, `PUT/DELETE /portal/suppliers/{supplier}`
  - `GET/POST /portal/taxes`, `PUT/DELETE /portal/taxes/{tax}`
  - `GET/POST /portal/discounts`, `PUT/DELETE /portal/discounts/{discount}`
- **Sync Engine:** Intentionally **excluded** from `/api/v1/sync/pull` and `/api/v1/sync/push` (online-only back-office master data; offline sync is reserved strictly for clinical/field entities).

## Web & Mobile UI + Bilingual Localization
- **Web Portal:** `Suppliers/Index.vue`, `Taxes/Index.vue`, `Discounts/Index.vue`, 3 entries in `sidebar.json`, full EN/AR keys in `lang/en.json` and `lang/ar.json`.
- **Mobile:** Online-only `BillingFoundationsRepository` (`ApiClient`), `SuppliersScreen`, `TaxesScreen`, `DiscountsScreen`, routes + profile menu links, full EN/AR ARB keys (no Drift tables, no offline sync).

## Test Scenarios & Verification
- `tests/Feature/BillingFoundationsApiTest.php`
- `tests/Feature/BillingFoundationsPortalTest.php`
- `vet-manager-mobile/test/billing_foundations_test.dart`
- **Verification Results:**
  - `php artisan test --compact tests/Feature/BillingFoundationsApiTest.php tests/Feature/BillingFoundationsPortalTest.php`: 5 tests passed.
  - `vendor/bin/pint --dirty --format agent`: passed.
  - `npm run build` (Node v22): passed.
  - `flutter analyze` (`vet-manager-mobile`): 0 issues.
  - `flutter test test/billing_foundations_test.dart`: 5/5 tests passed.
