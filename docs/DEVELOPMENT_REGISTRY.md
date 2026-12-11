# Development Registry — ERP Single Company

> Status repository adalah sumber progres. Status hanya dinaikkan setelah bukti implementasi dan pengujian tersedia.

## Project baseline

| Item | Current state | Evidence |
|---|---|---|
| Repository | \`purwajibagas-netizen/erp\`, branch \`main\` | GitHub |
| Backend scaffold | Laravel 13.46.0, PHP constraint \`^8.3\` | \`backend/composer.lock\`, bootstrap run |
| Frontend scaffold | React 19 + TypeScript + Vite 8 | \`frontend/package.json\`, bootstrap run |
| Database target | MariaDB | Master architecture |
| Architecture | Modular monolith, REST API | Master architecture |
| Bootstrap CI | Passed | Actions run \`48734383070\` |
| Baseline CI | Passed | Actions run \`48734758489\` |
| API + frontend foundation | Passed | Actions run \`48735347966\` |
| Business modules | In progress | Core & Organization schema on feature branch |

## Phase and feature registry

| Phase | Module / Feature | Requirement scope | Status | Database | Backend | Frontend | Tests / Evidence | Next action |
|---|---|---|---|---|---|---|---|---|
| 01 | Foundation — project skeleton | Laravel 13, React TS/Vite, workspace baseline | COMPLETED | Scaffold only | Scaffold only | Scaffold only | Bootstrap Actions \`48734383070\`; CI \`48734758489\` passed | — |
| 01 | Foundation — API conventions and request tracing | API v1 status envelope and request correlation ID | COMPLETED | N/A | Implemented | N/A | CI run \`48735347966\` passed | Error envelope/auth remain separate decisions |
| 01 | Foundation — ERP frontend shell | Indonesian shell, responsive navigation, empty states | COMPLETED | N/A | N/A | Implemented | CI run \`48735347966\` passed | Replace module placeholders as features become available |
| 02 | Core & Organization — initial schema and organization APIs | Company profile, currencies, exchange rates, branches, warehouses, financial years and periods | FOUNDATION COMPLETED | Initial migration and Eloquent models | Protected profile/branch/warehouse/currency/exchange-rate/year/period APIs | Organization/profile, branch, warehouse, currency, exchange-rate, financial-year and period screens; profile update, branch/warehouse/currency edit, reference dropdowns, server pagination | API milestone CI `48738185804`; UI lint/build and Laravel test CI `48790096934` passed; latest master-data UI changes pending CI | Verify latest master-data UI CI; add exchange-rate and financial-year edit only if backend API supports safe update; browser integration; MariaDB verification; add period close/reopen only with audit/posting controls |
| 02 | Core & Organization — document numbering | Sequence scope, reset behavior, atomic allocation | NOT_STARTED | NOT_STARTED | NOT_STARTED | NOT_STARTED | None | Define document types, reset scope and locking/concurrency tests |
| 03 | Identity & Authorization — Sanctum SPA authentication | Cookie/session login, CSRF, logout, current identity, login throttling | COMPLETED | Sanctum token table migration | Login/logout/me API, stateful middleware, request throttling | Login screen and session-aware shell | CI run `48737055739`: Laravel 16 tests / 52 assertions; React lint/build passed | Configure real domain and MariaDB in deployment |
| 03 | Identity & Authorization — RBAC and organization scope | Roles, permissions, user-role assignments, branch/warehouse access | FOUNDATION COMPLETED | RBAC and scope pivots; permission catalog seeder | Gate integration, permission checks, branch/warehouse scope checks, initial-admin CLI | Login identity displayed; management UI not started | CI run `48737055739`: authorization, seeder and provisioning tests passed | Build protected user/role/scope management APIs and screens |

## Identity & Authorization design notes

- Sanctum dependency is locked in `backend/composer.lock` at the version resolved by Composer CI.
- `php artisan erp:admin:create` creates the first super administrator only while the users table is empty; credentials are entered interactively and are not committed to source control.
- The default database seeder creates a permission catalog only; it no longer creates a demo user.
- Permission catalog includes identity administration and organization read/manage capabilities. No role assignment or user management endpoint is exposed yet.

- First-party SPA authentication uses Laravel Sanctum stateful cookie sessions; API bearer tokens are not used by the ERP browser frontend.
- SPA and API must share the same top-level domain. For separate subdomains, configure stateful domains, CORS credential origins, and cookie domain at deployment.
- Login is rate-limited by normalized email and source IP; inactive users cannot log in.
- No public registration endpoint exists. Initial administrator provisioning must be performed through a controlled operator process, not a default password or seeded credential.
- RBAC uses roles and permission codes; `Gate::before` grants super-admin bypass. Branch and warehouse access are explicit user assignments; branch access includes warehouses belonging to that branch.
- Sensitive administration APIs and frontend screens are not exposed until the initial administrator provisioning process and management policies are implemented.

## Core & Organization design notes

- Single-company design: no generic \`company_id\` or \`tenant_id\` columns are introduced.
- \`company_profile\` uses a unique singleton key. \`base_currency_id\` is nullable while DEC-002 remains unresolved.
- Currency values use ISO-like three-character codes, decimal precision metadata, and DECIMAL exchange rates.
- Branch code is unique company-wide; warehouse code is unique within its branch.
- Warehouse ownership is enforced by a non-null branch foreign key with restricted deletion.
- Financial years and periods use explicit date ranges. Period status defaults to \`open\`; period closure actor is stored as a nullable identifier until the actor identity model is finalized.
- Branch and warehouse endpoints require Sanctum authentication and the corresponding organization permission. Listing and detail access are filtered by branch/warehouse assignment.
- Currency and exchange-rate endpoints require explicit permissions. Exchange rates must be positive and cannot convert a currency to itself.
- Financial-year ranges cannot overlap. Period ranges must be inside their financial year and cannot overlap another period in that year.
- Frontend organization workspace supports profile update; branch, warehouse and currency edit; create/list for exchange rates and financial years/periods; branch and currency reference selectors; server pagination for paginated endpoints; and permission-based tab visibility. Exchange-rate and financial-year update APIs do not currently exist. Browser integration and MariaDB verification remain pending.\n- Financial period closure/reopening is intentionally not exposed yet; it requires posting controls, audit history and authorization rules.
- Document numbering is deferred to a separate design because concurrent allocation must be atomic and its period/reset scope must be precise.

## Open decisions

- DEC-001: default product valuation method (FIFO or Moving Weighted Average).
- DEC-002: company base currency.
- DEC-003: tax policy and reporting period.
- DEC-004: three-way matching tolerance.
- DEC-005: fixed-asset depreciation method.
- DEC-006: payroll, PPh 21 and BPJS rules.
- DEC-007: attendance data source.
- DEC-008: email/push notification provider.
- DEC-009: approval thresholds and authorized approvers.
- DEC-010: data retention and backup policy.

## Working rules

1. Read this registry and relevant requirements before each task.
2. Perform one Initial Audit per module; later audits are Change Impact Audits only.
3. Do not edit applied migrations; add a new migration for schema changes.
4. Do not remove existing functionality or edit unrelated files.
5. Do not mark a feature COMPLETED without acceptance evidence.
6. Record actual files, tests, results, blockers and next action in this registry and \`CHANGELOG.md\`.
