# Central Console Localization (AR/EN), Admin Profile & Multi-Admin Management

- **Branch:** `feat/central-localization-and-admins`
- **Status:** Completed (Verified)
- **Scope:** Central / Landlord Console only (`routes/central.php`, `resources/views/layouts/landlord.blade.php`, `resources/views/landlord/**`, `app/Http/Controllers/Landlord/**`). No tenant schema or mobile changes required.

---

## 1. Agreed Requirements
1. **Bilingual Central Console (EN / AR + RTL / LTR):**
   - Dynamic `dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}"` on `layouts/landlord.blade.php` and `landlord/auth/login.blade.php`.
   - Language switcher (`العربية` / `English`) in the Central top header and login page, posting to `route('locale.update')` (handled by `SetLocaleMiddleware` + `LocaleController`).
   - Full `__('...')` translation across all Central Blade views, controller flash messages, validation messages, and Landlord enums (`LandlordRole`, `BillingCycle`, `SubscriptionStatus`) with 100% key parity in `lang/en.json` and `lang/ar.json`.
   - Remove hardcoded `admin@vetmanager.io` default value from `login.blade.php` (keep as placeholder only).
2. **Self-Service Admin Profile (`/central/profile`):**
   - Any authenticated `landlord` user can update their `name` and `email` (changing `email` requires verifying `current_password` and enforces uniqueness on `landlord.landlord_users`).
   - Separate password change form requiring `current_password` + `password` + `password_confirmation` (min 8 chars).
3. **Multi-Admin Management (`/central/admins` — SuperAdmin Only):**
   - Protected by `EnsureLandlordSuperAdmin` middleware (`403` for `BillingOps` and `SupportEngineer`).
   - Full CRUD (`index`, `create`, `store`, `edit`, `update`, `toggle`, `destroy`) with search (`name`/`email`) and `role` filter.
   - Lockout prevention:
     - SuperAdmin cannot deactivate, demote, or delete their own account.
     - System cannot deactivate, demote, or delete the last active `SuperAdmin`.

---

## 2. Architecture & Routes
- **Profile Routes (`auth:landlord`):**
  - `GET /central/profile` (`landlord.profile.edit`)
  - `PUT /central/profile` (`landlord.profile.update`)
  - `PUT /central/profile/password` (`landlord.profile.password.update`)
- **Admin Management Routes (`auth:landlord`, `EnsureLandlordSuperAdmin`):**
  - `GET /central/admins` (`landlord.admins.index`)
  - `GET /central/admins/create` (`landlord.admins.create`)
  - `POST /central/admins` (`landlord.admins.store`)
  - `GET /central/admins/{admin}/edit` (`landlord.admins.edit`)
  - `PUT /central/admins/{admin}` (`landlord.admins.update`)
  - `PATCH /central/admins/{admin}/toggle` (`landlord.admins.toggle`)
  - `DELETE /central/admins/{admin}` (`landlord.admins.destroy`)

---

## 3. Verification Plan
- `TranslationCompletenessTest`: extend to verify all `__('...')` keys in `layouts/landlord.blade.php` and `landlord/**/*.blade.php` exist in both `lang/en.json` and `lang/ar.json`.
- `LandlordLocalizationAndAdminsTest`: cover EN/AR + RTL/LTR switching, profile name/email/password updates, SuperAdmin CRUD, `403` RBAC for non-SuperAdmin roles, and self/last-SuperAdmin lockout guards.
- `LandlordDashboardTest`: ensure all existing Landlord assertions remain green.
- `vendor/bin/pint --dirty --format agent` & `npm run build` (Node v22).
