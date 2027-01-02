# Mobile Menu Tab (☰) & Clinic Services Management

> **Status:** Completed (Verified)  
> **Repos:** `vet-manager-mobile` (UI + Repository + Router), `vet-manager` (docs only — `/api/v1/clinic-services` already implemented)  

---

## 1. Problem & Agreed Scope

1. **Billing & Inventory Navigation Accessibility**:
   - Previously, billing, inventory, and medication record links were buried inside `DoctorProfileScreen` under the "Billing Foundations" card.
   - **Solution**: Add a dedicated **6th bottom navigation tab (`☰ Menu` / `☰ القائمة`)** in `ClinicHomeScreen` (keeping all 5 existing clinical tabs intact: Triage Cases, Patients, Reproductive, Clients, Plan).
   - Remove the "Billing Foundations" card from `DoctorProfileScreen` so the practitioner profile remains focused on credentials, availability, clinic tenancy, preferences, and legal/privacy.

2. **Clinic Services & Pricing (`الخدمات والأسعار`) on Mobile**:
   - Previously, `/api/v1/clinic-services` existed on the backend and Web Portal (`/portal/services`), but Mobile had no management screen for clinic services.
   - **Solution**: Create `ClinicServicesScreen` (accessible from `☰ Menu` → Services & Inventory) supporting full CRUD (list, search, category filter, create, edit with default tax picker, archive with confirmation) and triggering `syncNow()` after mutations so offline Drift `clinic_services` stays in sync.

---

## 2. Backend API Contract (Already Implemented)

No backend PHP changes required. Existing endpoints in `routes/api.php` (`App\Http\Controllers\Api\V1\CarePlan\ClinicServiceController`):
- `GET /api/v1/clinic-services?active_only=0|1` → returns `{ "data": [ ...ClinicServiceTransformer::item() ] }`
- `POST /api/v1/clinic-services` → validates via `ManageClinicServiceRequest` (`canManageStaff`), creates service
- `PUT /api/v1/clinic-services/{clinicService}` → updates service
- `DELETE /api/v1/clinic-services/{clinicService}` → soft-deletes & marks `is_active = false`
- `GET /api/v1/taxes?active_only=1` → used for the Default Tax dropdown (filtered client-side to `scope == 'sales' || scope == 'both'`).

Fields returned by `ClinicServiceTransformer`:
- `id`, `name`, `code`, `category`, `default_price`, `tax_id`, `tax_name`, `tax_type`, `tax_rate`, `is_active`, `description`, `created_at`, `updated_at`.

---

## 3. Mobile Architecture & Changes

- **Repository & DI**:
  - `lib/features/billing_foundations/data/clinic_services_repository.dart`: `ClinicServiceItem`, `IClinicServicesRepository`, `ClinicServicesRepository`.
  - Registered in `lib/main.dart` and `lib/app/app.dart` via `RepositoryProvider<IClinicServicesRepository>`.
- **Screens**:
  - `lib/features/clinical_cases/presentation/screens/clinic_menu_screen.dart`: Grouped cards for **Billing & Invoices**, **Services & Inventory**, and **Clinical & Account**.
  - `lib/features/billing_foundations/presentation/screens/clinic_services_screen.dart`: Searchable, category-filterable list + Create/Edit modal bottom sheet + Archive confirmation dialog.
- **Navigation & Routes**:
  - `ClinicHomeScreen`: 6th `NavigationDestination` (`Icons.menu_rounded`, `context.l10n.menuTab`) at index 5.
  - `AppRoutes.menu` (`/menu`) → `ClinicHomeScreen(initialIndex: 5)`.
  - `AppRoutes.clinicServices` (`/clinic-services`) → `ClinicServicesScreen(syncManager: _syncManager)`.
- **Profile Cleanup**:
  - `DoctorProfileScreen`: Removed `_buildBillingFoundationsCard()`.

---

## 4. Bilingual Localization Keys (`app_en.arb` / `app_ar.arb`)

- `menuTab` (`Menu` / `القائمة`)
- `menuSectionBilling` (`Billing & Invoices` / `الفواتير والمبيعات`)
- `menuSectionServicesAndInventory` (`Services & Inventory` / `الخدمات والمخزن`)
- `menuSectionClinicalAndAccount` (`Clinical & Account` / `الأدوات السريرية والحساب`)
- `clinicServicesTitle` (`Services & Pricing` / `الخدمات والأسعار`)
- `addClinicService`, `editClinicService`, `saveClinicService`, `clinicServiceSaved`, `clinicServiceArchived`
- `archiveClinicServiceConfirmTitle`, `archiveClinicServiceConfirmMessage`, `archiveAction`
- `searchServicesHint`, `noClinicServicesFound`
- `serviceNameLabel`, `serviceCodeLabel`, `defaultPriceLabel`, `serviceCategoryLabel`, `defaultTaxLabel`, `noTaxOption`, `freeIncludedLabel`, `serviceDescriptionLabel`, `allCategoriesFilter`

---

## 5. Verification & Test Scenarios

- `test/clinic_services_test.dart`: Repository HTTP contract + `ClinicServicesScreen` widget tests (list, search, category filter, create with tax, edit, archive, permission gating, Arabic localization).
- `test/features/clinical_cases/clinic_home_screen_test.dart`: 6th `Menu` tab switches to `ClinicMenuScreen`.
- `test/core/localization/localization_screens_test.dart`: Arabic bottom nav renders `القائمة`.
- `test/features/staff_profile/doctor_profile_screen_test.dart`: `Billing Foundations` / `Suppliers` removed from `DoctorProfileScreen`.
- Static analysis & test suite: `flutter analyze` (0 issues) and `flutter test` (`414` tests passed, 0 failures).
