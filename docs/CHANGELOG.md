# Changelog — ERP Single Company

All material repository changes are recorded here. This log does not replace the detailed Development Registry.

## 2026-12-11

### CHG-BOOTSTRAP-001 — Initial workspace scaffold
- Added Laravel 13 backend scaffold under `backend/`.
- Added React + TypeScript + Vite frontend scaffold under `frontend/`.
- Added `docs/WORKSPACE.md`.
- Bootstrap GitHub Actions run: `48734383070` — completed successfully.
- Verified from workflow log: Laravel application scaffold `v13.11.0`; framework dependency locked at `v13.46.0`; PHP 8.3.37; Node.js 24.22.3; frontend dependencies installed.
- Scope limitation: no ERP business module, API authentication strategy, or MariaDB runtime was verified.

### CHG-FOUNDATION-002 — Development registry
- Added `docs/DEVELOPMENT_REGISTRY.md` as the repository progress source.
- Preserved DEC-001 through DEC-010 as unresolved decisions from the master specification.

### CHG-FOUNDATION-003 — Continuous integration baseline
- Added `.github/workflows/ci.yml` for Laravel tests and React lint/build.
- CI run: `48734758489` — completed successfully.
- Backend: `php artisan test` — 2 tests passed, 2 assertions.
- Frontend: `npm run lint` and `npm run build` — both passed.

### CHG-FOUNDATION-004 — API v1 baseline
- Added `backend/routes/api.php` and registered it in `backend/bootstrap/app.php` with prefix `/api/v1`.
- Added `GET /api/v1/status` with a small success envelope and timestamp. It returns no business or infrastructure secrets.
- Added `AssignRequestId` middleware. Each request receives a generated UUID in `X-Request-ID` and Laravel log context.
- Added feature tests for the status response and request ID.
- Default Laravel JSON exception behavior remains in place; a uniform error envelope and authentication/authorization strategy are not yet defined.
- CI run `48735347966` completed successfully. Laravel test job passed, including the API status and request ID feature tests.

### CHG-FOUNDATION-005 — ERP frontend shell
- Replaced Vite starter content with an Indonesian ERP application shell.
- Added responsive sidebar navigation, workspace header, module placeholders, and honest empty states without fabricated KPI/transaction data.
- Applied the UI guideline palette: navy `#17365D`, primary blue `#245B83`, and background `#F5F7FA`.
- No business module, authentication, organization context, or API-backed dashboard data is claimed as complete.
- CI run `48735347966` completed successfully. React lint and production build passed.

### Next
- Verify the latest CI run, inspect failures if any, and complete the Foundation API contract review.
- Then perform Initial Audit and data-model design for Core & Organization. Preserve unresolved business/accounting decisions; do not invent values for them.
