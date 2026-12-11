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

### Next
- Validate migration and feature tests on the configured CI database.
- Then implement guarded Core & Organization application services and API endpoints after the Identity & Authorization access boundary is ready.
