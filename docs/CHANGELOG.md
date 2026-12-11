# Changelog — ERP Single Company

All material repository changes are recorded here. This log does not replace the detailed Development Registry.

## 2026-12-11

### CHG-BOOTSTRAP-001 — Initial workspace scaffold
- Added Laravel 13 backend scaffold under \`backend/\` and React + TypeScript + Vite under \`frontend/\`.
- Bootstrap run \`48734383070\` passed. Baseline CI run \`48734758489\` passed.
- API v1 and ERP shell passed CI run \`48735347966\`.

### CHG-CORE-ORG-001 — Core & Organization initial schema
- Added a new additive migration for currencies, singleton company profile, branches, warehouses, exchange rates, financial years and financial periods.
- Added Eloquent models and relationship definitions for those entities.
- Added schema feature tests covering company singleton behavior, optional base currency, branch/warehouse ownership, unique codes, exchange rates and financial-period relationships.
- Preserved DEC-002: base currency remains nullable until the business confirms the company's base currency.
- No authenticated CRUD endpoints are exposed yet. Identity/access design is a prerequisite for exposing organization data.
- Document numbering remains deferred pending atomic allocation and reset-scope design.
- Verification: GitHub Actions run `48735862465` completed successfully. Laravel test job, React lint and production build all passed.

### CHG-IDENTITY-001 — Sanctum SPA authentication and RBAC foundation
- Selected Laravel Sanctum 4.x cookie/session authentication for the first-party React SPA, following Laravel 13 documentation.
- Added stateful API middleware, Sanctum/CORS configuration, session cookie environment settings, and API login/logout/current-user endpoints.
- Login rejects inactive users and is rate-limited by normalized email plus IP. Public registration is intentionally absent.
- Added roles, permission catalog, role assignments, branch access and warehouse access schema; added Gate integration and user scope methods.
- Added authentication and authorization feature tests.
- Dependency lock and CI verification are pending. Browser/domain integration remains environment-dependent and is not yet verified.

### Next
- Validate migration and feature tests on the configured CI database.
- Then implement guarded Core & Organization application services and API endpoints after the Identity & Authorization access boundary is ready.
