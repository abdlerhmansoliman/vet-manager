<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.
- **Web Portal Tables**: All Web Portal directory/index tables MUST reuse `@/Components/DataTable.vue` with server-side sorting and `paginate(20)->withQueryString()`.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- Do **NOT** run `npm run build` automatically during or at the end of routine feature/fix tasks; rely on `npm run dev` locally. Only run `npm run build` when preparing to push/deploy or when explicitly requested by the user.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>

---

# VetManager Full-Stack Playbook — Permanent Directives & Architecture Rules

> [!IMPORTANT]
> **MANDATORY PERMANENT AGENT DIRECTIVE**:
> Any modification made to the Backend (`/var/www/vet-manager`) or Mobile (`/home/abdelrhaman/www/vet-manager-mobile`) codebase MUST strictly adhere to these permanent rules:

## 1. Full-Stack Architectural Parity Invariant
Every clinical and domain entity must exist in 100% architectural parity between Backend (Laravel 13 + MySQL + Eloquent) and Mobile (Flutter + Drift SQLite). Whenever an entity, field, or action is added or updated on either side:
- **Database Schema Parity**: Eloquent migrations and MySQL schema must correspond 1:1 with Drift SQLite tables and DAOs.
- **Bidirectional Sync Engine Parity**: Any new or updated entity must be registered in the sync engine:
  - Delta pull: `app/Http/Controllers/Api/V1/Sync/SyncController.php` must return modified entities within the `since` window.
  - Push ingestion: `app/Jobs/ProcessSyncMutationsJob.php` must ingest client mutations, resolve foreign keys, and auto-provision parent containers if missing.
  - Mobile sync: `SyncDao` and `SyncEngine` must enqueue, dispatch, and persist changes offline-first.
- **API Contracts & DTOs**: Laravel Requests, Actions, and Transformers must match Mobile DTOs and Repositories.
- **Sync Scope Boundary (Clinical-Only Offline Sync)**: Offline Drift SQLite tables and `/api/v1/sync/*` (`SyncController`, `ProcessSyncMutationsJob`) apply **ONLY** to clinical patient-side entities (Patients, Clients, Cases, Visits, Clinical Exams/Notes, Reproductive, Care Tasks, and **patient-level medications**: Medication Orders, Scheduled Doses, Dose Administrations + read-only drug catalog lookup for offline dosing). Back-office/billing/admin entities (Suppliers, Taxes, Discounts, Sales, Purchases, Returns, Procurement, Settings) are **online-only** via REST API and Web Portal and must NOT be added to Drift or the sync engine.

## 2. Strict 3-Tier Clinical Hierarchy & Multi-Visit Invariant
1. **Level 1 (Patient Profile)**: Animal demographic profile and clinical case list ONLY (`PatientDetailScreen` / `PatientController`). Zero visits, zero SOAP notes, zero media on the patient profile.
2. **Level 2 (Clinical Case)**: Umbrella for a specific medical condition/episode (`CaseDetailScreen` / `CaseController`). Holds ONLY Visits belonging to this case. Zero diagnostic media directly on the case.
3. **Level 3 (Clinical Visit)**: The exclusive clinical encounter container (`VisitDetailScreen` / `VisitController`). This is the EXCLUSIVE place for SOAP exams, administered doses, and diagnostic media uploads (MinIO S3).

## 3. Universal 3-Level Edit Capabilities
All three levels MUST support complete editing without violating medical record immutability:
- **Level 1 (Patient)**: Demographics, weight, microchip, allergies, owner contacts (`PUT /api/v1/patients/{patient}`).
- **Level 2 (Case)**: Chief complaint, provisional/final diagnoses, triage priority, status (`PUT /api/v1/cases/{case}`).
- **Level 3 (Visit)**: Visit title, visit type, reason for visit before signing & locking (`PUT /api/v1/visits/{visit}`).

## 4. Continuous Documentation & Roadmap Synchronization
Whenever ANY modification is made to the backend or mobile codebase:
- All related `.md` documentation files (`AGENTS.md`, `docs/tasks/`, `docs/CLINICAL_WORKFLOW_AND_MEDIA.md`, `docs/API_CONTRACT.md`, `CLINICAL_WORKFLOW_ARCHITECTURE.md`, `MOBILE_TASKS.md`, `walkthrough.md`) MUST be updated immediately in the same task.
- Zero undocumented APIs, schemas, or architectural shifts are allowed.

## 5. Mandatory Automated Testing (Zero Untested Code)
- Every backend change must pass all PHPUnit feature & unit tests (`php artisan test`).
- Every mobile change must pass static analysis (`flutter analyze` with 0 issues) and all unit/widget tests (`flutter test`).
- Zero unverified code is ever merged or reported as complete.

## 6. Mandatory Bilingual Localization (Zero Untranslated UI)
Every user-facing task, feature, screen, component, modal, validation error, badge, or notification across both Web and Mobile platforms MUST include complete, high-quality bilingual translations (Arabic & English) as an immutable definition of done:
- **Web Localization Standards (`laravel-vue-i18n`)**:
  - Central dictionary files: `lang/en.json` and `lang/ar.json`.
  - Vue templates must use `$t('...')` and scripts must use `trans('...')`.
  - Zero translation bloat over HTTP: Inertia middleware (`HandleInertiaRequests.php`) must NEVER pass translation dictionaries. All translations are compiled by Vite into client-side chunks loaded on demand.
  - Zero hardcoded UI text or ad-hoc ternary language checks (`isAr ? ... : ...`).
  - Full RTL/LTR layout parity: Use Tailwind logical properties and `rtl:` variants.
- **Mobile Localization Standards (Flutter `l10n` / ARB)**:
  - Central localization files: `lib/l10n/app_en.arb` and `lib/l10n/app_ar.arb`.
  - Flutter widgets must use `AppLocalizations.of(context)!.<key>`.
  - Run `flutter gen-l10n` after any ARB file modification.
  - Zero hardcoded strings in `Text`, `SnackBar`, dialog titles, or input validation messages.
  - Full RTL/LTR directional support (`Directionality`, `start`/`end` alignments).
- **Task Completion Gate**: Any task touching user interface where Arabic or English strings are missing, hardcoded, or untranslated will be rejected immediately as incomplete.

## 7. Backend Git Workflow (NEVER Push Directly to `main`)
Agents MUST **NEVER** push directly to `main` on the Backend repository (`/home/abdelrhaman/www/vet-manager`):
- Always switch to `main` and pull the latest changes first (`git checkout main && git pull origin main`).
- Create a dedicated feature/fix branch from `main` (e.g., `feat/...` or `fix/...`) before committing any backend/web work.
- Push only the feature/fix branch to `origin` (`git push origin <branch-name>`) and let the user review and merge via Pull Request.

## 8. Dedicated Per-Feature Task Specification (`.md`) Before Implementation
- Applies to **new features** (not bug fixes).
- Right after finishing requirements discussion with the user and agreeing on the design (and **before** starting implementation), create a dedicated, standalone `.md` file for that feature under `docs/tasks/<feature-slug>.md` and register it in `docs/tasks/README.md`.
- The file MUST capture the agreed scope, architectural decisions, DB schema, API & sync contracts, Web/Mobile UI changes, localization keys, and test scenarios.
- Update the same file upon completion with final verification results and branch/PR metadata—never cram multiple features into a single monolithic task file.

## 9. Mandatory End-of-Task Two-Axis Code Review (`code-review`)
- At the end of **every** coding task (after tests pass and before reporting completion to the user), activate and run the Matt Pocock `code-review` skill (`~/.gemini/config/skills/code-review/SKILL.md` / `/home/abdelrhaman/.config/antigravity/skills/code-review/SKILL.md`).
- Spawn two parallel `research` subagents with fresh context windows:
  1. **Standards**: reviews the diff (including untracked new files) across modified repos against `AGENTS.md`, `RULES.md`, and the skill's Fowler code-smell baseline.
  2. **Spec**: reviews the diff against the task's spec file (`docs/tasks/<feature-slug>.md`).
- Present findings separately under `## Standards` and `## Spec` with a one-line summary per axis, and fix any confirmed hard violations before concluding.

## 10. Frontend Build Policy (No Routine `npm run build`)
- Never run `npm run build` automatically after routine edits or at the end of a task.
- Run `npm run build` **ONLY** when preparing to push/deploy or when the user explicitly requests a build.


