# Changelog — ERP Single Company

All material repository changes are recorded here. This log does not replace the detailed Development Registry.

## 2026-12-11

### CHG-BOOTSTRAP-001 — Initial workspace scaffold
- Added Laravel 13 backend scaffold under `backend/`.
- Added React + TypeScript + Vite frontend scaffold under `frontend/`.
- Added `docs/WORKSPACE.md`.
- Bootstrap GitHub Actions run: `48734383070` — completed successfully.
- Verified from workflow log: Laravel application scaffold `v13.11.0`; framework dependency locked at `v13.46.0`; PHP 8.3.37; Node.js 24.22.3; frontend dependencies installed with 0 reported vulnerabilities.
- Scope limitation: bootstrap did not run the Laravel test suite or frontend lint/build. No ERP business module, API authentication strategy, or MariaDB runtime has been verified.

### CHG-FOUNDATION-002 — Development registry
- Added `docs/DEVELOPMENT_REGISTRY.md` as the repository progress source.
- Recorded foundation as TESTING and all business modules as NOT_STARTED.
- Preserved DEC-001 through DEC-010 as unresolved decisions from the master specification.

### Next
- Add CI verification for Laravel tests and frontend lint/build.
- Complete Foundation Initial Audit before beginning Core & Organization.

### CHG-FOUNDATION-003 — Continuous integration baseline
- Added `.github/workflows/ci.yml` for Laravel tests and React lint/build on relevant pushes, pull requests and manual dispatch.
- CI run: `48734758489` — completed successfully.
- Backend: `php artisan test` — 2 tests passed, 2 assertions.
- Frontend: `npm run lint` and `npm run build` — both passed.
- The earlier overlapping run `48734734892` was cancelled by the configured concurrency policy; the final run `48734758489` completed successfully.
- Foundation project skeleton acceptance is recorded as COMPLETED. API conventions, logging/error handling and ERP modules remain open.
