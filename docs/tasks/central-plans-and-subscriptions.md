# Central / Landlord Plans & Subscriptions

- **Backend Branch:** `feat/central-plans-and-subscriptions`

## Database & Models (`landlord` connection)
- **`plans` table** (`2026_12_04_170000_create_plans_table.php`, `App\Models\Plan`): dynamic subscription tiers (`name`, `slug`, `description`, `price_monthly`, `price_yearly`, `currency`, `storage_limit_bytes`, `max_staff`, `features` JSON, `is_active`, `sort_order`), seeded by `PlanSeeder` (`solo`, `clinic`, `hospital`).
- **`subscriptions` table** (`2026_12_04_170001_create_subscriptions_table.php`, `App\Models\Subscription`): links `tenant_id` -> `plan_id` with `SubscriptionStatus` (`trialing`, `active`, `past_due`, `canceled`, `expired`) and `BillingCycle` (`monthly`, `yearly`, `custom`), `price_paid`, `trial_ends_at`, `starts_at`, `ends_at`, `canceled_at`, `notes`.
- **Removed legacy `tenants.plan` column** (`2026_12_04_180000_drop_plan_column_from_tenants_table.php`): backfilled active subscriptions for existing tenants, dropped `tenants.plan` & `TenantPlan` enum, and updated `Tenant::activeSubscription()`, `Tenant::planSlug()`, `Tenant::planName()`, `TenantDiscoveryTransformer`, `Portal\AuthController`, `HandleInertiaRequests`, `GetLandlordMetricsAction`, `DashboardController`, `ProvisionTenantAction`, and `UpdateTenantAction`.

## Landlord UI (`/central`)
- Applied the **Stitch Warm Clinical Light** design across `layouts/landlord.blade.php`, `landlord/auth/login.blade.php`, `dashboard.blade.php`, `create.blade.php`, `edit.blade.php`, `show.blade.php`, plus `landlord/plans/*` (`PlanController`, `SubscriptionController`).
