# Task #3: Per-User Locale Persistence & Cross-Device Sync

- **Trello Card:** `#10` (`6b253a2d1eec2135941625d8`)
- **Backend Branch:** `fix/persist-user-locale`
- **Mobile Counterpart:** [part-20-user-locale-persistence.md](../../../vet-manager-mobile/docs/tasks/part-20-user-locale-persistence.md)

## Overview
Fixes the bug where the UI language reverted to English after session expiration, logout, browser restart, or app restart. Language preference is now persisted per user in the tenant database (`users.locale`), in a 1-year `vetmanager_locale` browser cookie + Laravel session on Web, and in `SecureStorageService` (`app_locale`) on Mobile.

## Root Causes Fixed
1. **Web:** Locale lived only in Laravel's session (wiped on `session()->invalidate()` at logout or session timeout), `ClinicLayout.vue` appended `?lang=` to the URL with `preserveState: true`, `sidebarItems` computed did not track `currentLocale`, and `Login.vue` had untranslated strings without a language toggle.
2. **Mobile:** `LocaleCubit` in `main.dart` / `app.dart` was constructed without `storageService` (never reading/writing `app_locale`), and `ApiClient` defaulted `Accept-Language` to `'en'` instead of reading `LocaleCubit`.

## Backend & Web Changes
- **Migration & Model:** `2026_12_25_100000_add_locale_to_users_table.php` adds nullable `users.locale`; `User::$fillable` & `UserTransformer` expose `locale`.
- **Middleware (`SetLocaleMiddleware`):** Resolves locale in order: `?lang=` -> session -> `vetmanager_locale` cookie -> `Accept-Language` -> `'en'`.
- **Endpoints:**
  - `POST /locale` (`LocaleController@update` with `UpdateLocaleRequest`): updates session, 1-year `vetmanager_locale` cookie, and `users.locale` when authenticated.
  - `PATCH /api/v1/auth/locale` (`Api\V1\Auth\UpdateLocaleController`): updates `users.locale` for authenticated API/mobile clients.
- **Auth Lifecycle:** `Portal\AuthController` & `Landlord\AuthController` preserve locale across `session()->invalidate()` on logout; `Portal\AuthController` syncs `users.locale` / `vetmanager_locale` / `ClinicSettings::$default_locale` on login and clinic switch; `Portal\SettingsController` updates session & cookie when `default_locale` changes.
- **Web UI:** `ClinicLayout.vue` reactive `navigationItems` + `router.post('/locale', ...)`, `app.js` 1500ms fallback mount timeout, and translated `Auth/Login.vue` with `العربية / EN` switcher.

## Verification
- `tests/Feature/LocalizationTest.php`, `ClinicWebPortalTest.php`, `ClinicSettingsTest.php`, `TranslationCompletenessTest.php` — **40/40 tests passed** (2,834 assertions).
