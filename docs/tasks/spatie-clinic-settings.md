# Multi-Tenant Clinic Settings (Spatie)

- **Backend Branch:** `feat/spatie-clinic-settings`

## Landlord Contact Fields + Tenant Spatie Settings
- **Landlord (`tenants`):** Added `phone`, `email`, `address` via `2026_12_04_190000_add_contact_fields_to_tenants_table.php`.
- **Tenant (`spatie/laravel-settings`):**
  - Configured `config/settings.php` to use the `tenant` database connection with shared cache disabled to prevent cross-tenant leakage.
  - Added `database/migrations/tenant/2026_12_04_200000_create_settings_table.php` so every clinic gets its own isolated `settings` table with seeded defaults.
  - Created `App\Settings\ClinicSettings` (`group = 'clinic'`) for `website`, `license_number`, `tax_id`, `logo_path`, `pdf_footer_note`, `timezone`, `currency`, `weight_unit`, `temperature_unit`, `default_locale`, `require_pin_to_sign`, `auto_deduct_inventory`, `allow_negative_stock`, `default_low_stock_threshold`, `notify_on_emergency_triage`, `notify_on_low_stock`, `notify_on_visit_signed` (later extended with medication & care plan reminder settings).

## API & Portal
- `ClinicSettingsController` (`/api/v1/clinic/settings`, `/api/v1/clinic/logo`)
- `SyncController@pull` (`clinic_settings`)
- `Portal\SettingsController` (`/portal/settings`), `Settings/Index.vue`, and bilingual `lang/en.json` + `lang/ar.json`.
