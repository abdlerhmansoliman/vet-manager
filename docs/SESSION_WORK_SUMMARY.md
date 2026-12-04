# VetManager — Session Architecture & Work Summary

This document summarizes all features, database migrations, architectural decisions, and branches implemented in this session.

---

## 1. Central / Landlord Plans & Subscriptions (`feat/central-plans-and-subscriptions`)

### Database & Models (`landlord` connection)
- **`plans` table** (`2026_12_04_170000_create_plans_table.php`, `App\Models\Plan`):
  - Dynamic subscription tiers (`name`, `slug`, `description`, `price_monthly`, `price_yearly`, `currency`, `storage_limit_bytes`, `max_staff`, `features` JSON, `is_active`, `sort_order`).
  - Seeded by `PlanSeeder` (`solo`, `clinic`, `hospital` kept active in local DB).
- **`subscriptions` table** (`2026_12_04_170001_create_subscriptions_table.php`, `App\Models\Subscription`):
  - Links `tenant_id` → `plan_id` with `SubscriptionStatus` (`trialing`, `active`, `past_due`, `canceled`, `expired`) and `BillingCycle` (`monthly`, `yearly`, `custom`), `price_paid`, `trial_ends_at`, `starts_at`, `ends_at`, `canceled_at`, `notes`.
- **Cleaned up `tenants.plan` column** (`2026_12_04_180000_drop_plan_column_from_tenants_table.php`):
  - Backfilled active subscriptions for existing tenants, dropped the hardcoded `plan` column & `TenantPlan` enum, and updated `Tenant::activeSubscription()`, `Tenant::planSlug()`, `Tenant::planName()`, `TenantDiscoveryTransformer`, `Portal\AuthController`, `HandleInertiaRequests`, `GetLandlordMetricsAction`, `DashboardController`, `ProvisionTenantAction`, and `UpdateTenantAction`.

### Landlord UI (`/central`)
- Applied the **Stitch Warm Clinical Light** design (`projects/1322814023714564399`) across `layouts/landlord.blade.php`, `landlord/auth/login.blade.php`, `dashboard.blade.php`, `create.blade.php`, `edit.blade.php`, `show.blade.php`, plus `landlord/plans/*` (`PlanController`, `SubscriptionController`).

---

## 2. Multi-Tenant Clinic Settings (`feat/spatie-clinic-settings`)

### Landlord Contact Fields + Tenant Spatie Settings
- **Landlord (`tenants`):** Added `phone`, `email`, `address` via `2026_12_04_190000_add_contact_fields_to_tenants_table.php`.
- **Tenant (`spatie/laravel-settings`):**
  - Installed `spatie/laravel-settings` (`^3.10`), configured `config/settings.php` to use the `tenant` database connection with shared cache disabled to prevent cross-tenant leakage.
  - Added `database/migrations/tenant/2026_12_04_200000_create_settings_table.php` so every clinic gets its own isolated `settings` table + seeded defaults.
  - Created `App\Settings\ClinicSettings` (`group = 'clinic'`) for `website`, `license_number`, `tax_id`, `logo_path`, `pdf_footer_note`, `timezone`, `currency`, `weight_unit`, `temperature_unit`, `default_locale`, `require_pin_to_sign`, `auto_deduct_inventory`, `allow_negative_stock`, `default_low_stock_threshold`, `notify_on_emergency_triage`, `notify_on_low_stock`, `notify_on_visit_signed`.
  - **API & Portal:** `ClinicSettingsController` (`/api/v1/clinic/settings`, `/api/v1/clinic/logo`), `SyncController@pull` (`clinic_settings`), `Portal\SettingsController` (`/portal/settings`), `Settings/Index.vue`, and bilingual `lang/en.json` + `lang/ar.json`.

---

## 3. Inventory Movement History & Frontend Conventions (`feat/inventory-movement-history`)

### Immutable Ledger History
- `App\Actions\Inventory\ListInventoryMovementsAction`: shared query/filter/formatting for `inventory_movement_ledger` (`product_id`, `movement_type`, `search`, `date_from`, `date_to`).
- **Portal:** `GET /portal/inventory/movements` (`InventoryController@movements` -> `Inventory/Movements.vue`) + `recentMovements` on `Inventory/Index.vue`.
- **API v1:** `GET /api/v1/inventory/movements` (`InventoryMovementsController`).

### Frontend Conventions Applied
- Extracted Portal sidebar into `resources/js/config/sidebar.json` (used by `ClinicLayout.vue` with `excludePrefixes` active-route matching).
- Reordered all 31 `.vue` files in `resources/js/` so `<template>` is at the top and `<script>` is below.
