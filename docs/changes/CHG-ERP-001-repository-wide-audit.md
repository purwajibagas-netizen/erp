# CHG-ERP-001 — Repository-wide ERP audit baseline

## Purpose
This change establishes one cross-system audit baseline for the ERP Single Company repository. It is intentionally not a feature-by-feature UI patch. Remediation must follow the dependency order and the Definition of Done in `docs/MASTER_EXECUTION_PLAN.md`, with vertical slices spanning schema, backend, API, permissions, frontend, integration, tests and documentation.

## Governing source documents
- Dokumen Induk ERP Single Company v1.2: single-company / multi-branch / multi-warehouse scope; modular monolith REST API; business processes, integration contracts, cross-module invariants, schema baseline, permission matrix, workflow, test strategy, unresolved decisions and go-live gates.
- Pedoman Design UI/UX Frontend ERP Single Company v1.0: global layout, page and component patterns, complete UI states, accessibility, responsive requirements, performance, and per-page acceptance checklist.
- Repository execution evidence: `docs/MASTER_EXECUTION_PLAN.md`, `docs/DEVELOPMENT_REGISTRY.md`, migrations, API routes, feature workspaces, automated tests and CI.

## Inventory snapshot from main
- Menu leaf entries: 196.
- Explicit path checks in `frontend/src/App.tsx`: 44. Remaining menu leaves are resolved through `MenuPage` and its dedicated-page lookup or the documented placeholder fallback; they must not be treated as implemented merely because a route renders.
- Files under `frontend/src/modules/**/pages/*Page.tsx`: 195.
- Backend API route file: 199 lines; it exposes the currently implemented API surface, not the entire menu catalog.
- Backend application inventory: 25 files under `backend/app/Http`, 53 model files, 4 console commands, and 3 service files in the audited tree.
- Sampled `Sales-OrderPage.tsx` and `Journal-EntryPage.tsx` are placeholder components. This sample is not a claim that every one of the 195 page files has been individually reviewed.
- Current CI workflow checks Laravel tests, Laravel tests on MariaDB 10.11, and React lint/build. These checks do not replace browser E2E, business UAT, production deployment, backup/restore or performance acceptance.

## Verified cross-system findings

### A. Delivery coverage and misleading completion risk
- The menu catalog is materially broader than the active API/workspace coverage.
- `MenuPage` correctly labels a page as waiting for implementation unless the caller passes `implemented`; however, the route catalog and placeholder components need a single auditable coverage matrix so that route existence is never mistaken for business capability.
- The Dashboard previously showed the first nine flattened menu leaves as quick links without filtering by backend permission or implementation status. CHG-ERP-001 now replaces that behavior with an explicit allowlist of currently dispatched workspaces and filters each shortcut by the authenticated user's corresponding seeded view permission (super-admin bypass remains consistent with current frontend conventions).
- The full 196-leaf route inventory is recorded in `docs/ERP_ROUTE_CAPABILITY_INVENTORY.md`. It differentiates App workspace dispatch from generic `MenuPage` fallback; it explicitly warns that a shared workspace dispatch does not prove every tab or business process is complete.
- The current identity permission seeder contains 47 codes. Domains such as Finance, Accounting, Tax, Manufacturing, Fixed Assets, HR/Payroll and Reports do not yet have corresponding seeded permission families in that seeder. No speculative permission codes were added.

### B. Source and repository version mismatch
- Master ERP Document v1.2 states Laravel 12 and a React TypeScript/Vite frontend.
- Current `backend/composer.json` requires PHP `^8.2` and Laravel `^12.0`; current CI also uses PHP 8.2.
- `docs/WORKSPACE.md` and the conditional bootstrap workflow refer to Laravel 13. The bootstrap workflow is only used to create a backend when one does not exist, but the workspace note is stale relative to the actual backend and governing source. Correct the workspace note; do not upgrade the existing backend as part of a documentation correction.

### C. Frontend composition and architecture
- `App.tsx` currently owns route matching, menu rendering, session bootstrap, login/logout, and composition of feature workspaces. Feature workspaces have already been extracted, but global routing/layout/auth boundaries are not yet fully aligned with `docs/FRONTEND_ARCHITECTURE.md`.
- `MenuPage` dynamically resolves legacy page components using module path and page label. This convention needs route-resolution tests because a label/path rename can silently fall through to a placeholder.
- Shared global styling is still concentrated in `App.css`; feature-specific CSS extraction must be impact-audited and must not be done as a blind mass move.

### D. Backend and database acceptance
- The existing API and migrations cover foundation, master data, sales/purchasing order foundations, workflow, notifications, inventory and warehouse transaction foundations.
- The Master ERP Document explicitly requires verified foreign-key mapping, branch/warehouse scope consistency, numbering scope, stock ledger/balance reconciliation, transaction-level invariants, idempotency/outbox, and MariaDB validation before go-live.
- Existing migrations must not be rewritten after they may have run. Schema corrections require additive migrations and both fresh-install and upgrade-path testing.
- Cross-domain financial posting, tax, manufacturing, HR/payroll and fixed-asset behaviors must not be invented while their policy decisions remain open.

### E. Authorization and route semantics requiring follow-up
- The `InventoryWorkspace` is dispatched for every `/inventory/*` route and currently renders a combined screen (balances, reconciliation, batch/serial/location forms, adjustment, stock transfer and ledger) without receiving the current route. This means route presence does not provide page-specific navigation semantics; a route-to-tab redesign is required before treating these routes as individually accepted.
- `InventoryTrackingController::serialNumbers()` authorizes `inventory.stock.view` but the query currently does not constrain `currentDimension` to warehouses visible to the actor. The related test covers creation/listing in one warehouse only, not cross-warehouse isolation. The correct policy for unassigned serials available for goods receipt must be established before applying a scope filter; record as a security/privacy follow-up, not silently change behavior.
- `InventoryTrackingController::batches()` is product-level and currently has no warehouse filter. Confirm from the source process whether batch metadata is company-wide or warehouse-scoped before changing it.
- `UserController::scopes()` returns all branches/warehouses to identity managers. Existing `IdentityAdministrationApiTest::test_identity_admin_can_create_user_with_roles_and_scopes` explicitly allows a manager without assigned branch scope to assign branch/warehouse scopes, so this is current tested behavior and must not be narrowed without an approved policy change.
- Sales and Purchasing use separate workspaces; the current App route groups Sales Order/Delivery Order and Purchase Order/Goods Receipt. Verify that each workspace selects the correct internal panel and that no route opens an unrelated panel.

### F. Open business decisions
Preserve the active blockers from `docs/MASTER_EXECUTION_PLAN.md`: DEC-001 costing method; DEC-002 base currency; DEC-003 tax policy; DEC-004 three-way match tolerance; DEC-005 depreciation; DEC-006 payroll/PPh 21/BPJS; DEC-007 attendance source; DEC-008 notification provider; DEC-009 approval thresholds/approvers; DEC-010 retention/backup. Affected implementations must remain blocked until approved decisions exist.

## Remediation workstreams (cross-module)
1. **Wave 0 — Integrity and release controls:** resolve source/version drift, route/page coverage inventory, CI reliability, open-decision tracking, migration baseline and environment parity.
2. **Wave 1 — Core foundations:** verify Core/Organization, Identity/Authorization, Master Data and Commercial Master Data end-to-end, including branch/warehouse scope and browser acceptance.
3. **Wave 2 — Operational transactions:** integrate and verify Sales, Purchasing, Inventory and Warehouse as complete source-to-stock and order-to-fulfillment flows; include reservations, goods receipt, delivery posting, stock transfers, idempotency, outbox and concurrency.
4. **Wave 3 — Finance & Accounting:** schema, journals, balanced posting, AR/AP, payments, allocation, financial periods, reversals and source traceability after relevant decisions are approved.
5. **Wave 4 — Tax, Manufacturing, Fixed Assets, HR & Payroll:** implement only after domain-specific policies and regulatory validation are approved.
6. **Wave 5 — Reporting and release:** permission-aware reconciled reports, cross-module regression, browser E2E, UAT, security, performance, backup/restore and deployment runbooks.

## Acceptance rules
- Every remediation item must identify the source requirement, affected consumers, business invariants, permissions/data scope, migration/API/UI impact and regression tests.
- A route or placeholder is not an implemented feature.
- Do not introduce mock data as production data.
- Do not change schema, business flow, validation, status semantics, permission codes or policy without an approved change.
- A feature is not COMPLETED until all applicable automated tests, MariaDB checks, API/UI integration, browser acceptance and documentation evidence are attached.
- Update `docs/DEVELOPMENT_REGISTRY.md` and `docs/CHANGELOG.md` for each approved change.

## Current status
AUDIT BASELINE RECORDED; route inventory added; dashboard quick links now permission-aware and limited to explicit active workspace routes. CI run `49149462829` completed successfully for Laravel SQLite tests, Laravel MariaDB 10.11 tests, and React TypeScript/lint/build checks. Browser UAT and the authorization/route-semantic follow-ups listed above remain open. This file does not claim the whole ERP has been repaired or accepted. The first remediation batch must resolve Wave 0 findings and then deliver integrated Wave 1/2 acceptance work without treating each UI page as an isolated feature.
