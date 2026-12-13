# Master Execution Plan — ERP Single Company

> Baseline: 2026-12-13. This plan is a delivery index, not a replacement for the Master ERP Document, UI/UX Guide, module contracts, or `docs/DEVELOPMENT_REGISTRY.md`.
> Status is copied from the current Development Registry and must only be promoted when implementation evidence and acceptance tests exist.

## 1. Governing sources and conflict rule

1. `Dokumen Induk ERP Single Company Lengkap dengan Diagram Integrasi v1.2`: business requirements, schema baseline, module scope, transaction and integration rules.
2. `Pedoman Design UI/UX Frontend ERP Single Company v1.0`: frontend interaction, page patterns, responsive and accessibility acceptance.
3. Repository source, migrations, tests, CI and current `docs/DEVELOPMENT_REGISTRY.md`: evidence of what is actually implemented.
4. `docs/CHANGELOG.md` and module change records: traceability of changes.

If these sources conflict, stop the affected implementation, record the exact discrepancy, and request a decision. Do not silently change requirements or infer missing business policy.

## 2. Delivery principles

- Work in dependency order; do not reopen completed features without a Change ID and impact analysis.
- Deliver vertical slices: schema -> backend -> frontend -> integration -> tests -> documentation.
- Preserve existing architecture and feature boundaries. Backend is the authority for business rules, permissions, data scope and transaction state.
- Never edit a migration that may already have run; create an additive migration and verify both fresh install and upgrade paths.
- Treat ledger/posting and numbering as transactional and concurrency-sensitive. Use idempotency and outbox where required by the source contract.
- A feature is not complete because code or a screen exists. Require test evidence, integration evidence and relevant acceptance criteria.
- Do not create schema merely to match the conceptual table count. Review actual consumers and approved requirements first.

## 3. Current delivery baseline

Repository-wide audit baseline is recorded in `docs/changes/CHG-ERP-001-repository-wide-audit.md`. The menu catalog contains 196 leaf routes and 195 module page files; route/file presence is not an acceptance signal. The sampled legacy Sales Order and Journal Entry page components are placeholders. The route-to-capability map is recorded in `docs/ERP_ROUTE_CAPABILITY_INVENTORY.md`; 45 menu leaves dispatch to current/shared workspaces and 151 fall through to generic `MenuPage`. Workspace dispatch does not prove all tabs or business processes complete. Cross-module consumer and per-controller authorization audits remain remediation work, not completed evidence.

| Domain / workstream | Registry status | Evidence / interpretation | Next delivery gate |
|---|---|---|---|
| Project foundation and API conventions | COMPLETED | Bootstrap and foundation CI runs are recorded in Development Registry. | Reopen only for a demonstrated regression or approved Change ID. |
| Core & Organization | FOUNDATION COMPLETED | Company profile, currencies, exchange rates, branches, warehouses, financial years/periods and related screens/APIs are recorded as implemented. | Browser integration and targeted MariaDB checks; period close/reopen only after audit and posting controls are defined. |
| Identity & Authorization | COMPLETED / administration foundation | Sanctum SPA authentication, RBAC, user/role administration and organization scope are recorded with test evidence. | Deployment-domain/session verification and browser integration. |
| Master Data catalog | FOUNDATION IN PROGRESS | Catalog schema/APIs/UI and test evidence exist; product costing remains blocked by DEC-001. | Close remaining catalog and commercial-master-data acceptance, MariaDB and browser E2E. |
| Commercial Master Data | FOUNDATION IN PROGRESS | Customer/supplier, groups, supplier products and price-list workflows are recorded. | Define unresolved price-list duplicate/overlap policy; complete browser and MariaDB acceptance. |
| Shared Services / Workflow | FOUNDATION IN PROGRESS | Idempotency, outbox and approval foundations and CI evidence are recorded. | Notification listeners, approval operational controls, department/SLA/delegation decisions and outbox worker verification. |
| Inventory & Warehouse | FOUNDATION PARTIAL — ACCEPTANCE GATES PENDING | Stock ledger, dimensions, reservations, Goods Receipt, Delivery Order and Stock Transfer foundations are recorded. | Stock Opname, valuation/costing after DEC-001, picking/packing/tasks, complete reconciliation, browser E2E and UAT. |
| Sales & Purchasing | FOUNDATION IMPLEMENTED — ACCEPTANCE GATES PENDING | Multi-item SO/PO create/list/detail/draft edit, approval integration and CI evidence are recorded. | Pagination/search where outstanding, browser E2E/UAT, document numbering integration after contract approval. |
| Document numbering | IMPLEMENTED — VERIFICATION BLOCKED | PR #5 has been merged to `main` as commit `3de8454`; fiscal-year-scoped allocator, branch/global selection, and additive uniqueness migrations are present. Automated tests are authored but have not been demonstrated to execute. | Restore/verify GitHub Actions execution; run SQLite and MariaDB suites; verify migrations, rollback and concurrency; resolve legacy sequence policy and FY-label formatting; then configuration API/UI and consumers. |
| Finance & Accounting | NOT YET ACCEPTED / detailed scope audit required | Current registry notes Finance & Accounting is not yet delivered as an accepted module. | Audit requirements, dependencies, open decisions and actual repository coverage before implementation. |
| Tax | NOT YET ACCEPTED / detailed scope audit required | No completed module evidence recorded in the current project summary. | Regulatory/decision review and dependency mapping before implementation. |
| Manufacturing | NOT YET ACCEPTED / detailed scope audit required | No completed module evidence recorded in the current project summary. | BOM/routing/capacity/costing dependencies and DEC-001 review. |
| Fixed Assets | NOT YET ACCEPTED / detailed scope audit required | No completed module evidence recorded in the current project summary. | Depreciation policy DEC-005 and accounting integration decisions. |
| HR, Attendance & Payroll | NOT YET ACCEPTED / detailed scope audit required | No completed module evidence recorded in the current project summary. | Employee/attendance/payroll policy and DEC-006/007 review; validate Indonesian regulations at implementation date. |
| Reporting & Dashboard | NOT YET ACCEPTED / detailed scope audit required | No module-level acceptance evidence recorded. | Define KPI sources, permissions, scope, reconciliation and report acceptance per domain. |
| Settings & Administration | PARTIAL / NOT FULLY MAPPED | Organization and Identity administration exist; full system settings catalog is not mapped. | Inventory settings by domain, permission, audit and effective-date requirement. |
| Cross-module integration and production readiness | NOT ACCEPTED | Historical CI success is not proof of current PR, full E2E, UAT, deployment or production readiness. | Integration matrix, security review, browser E2E, UAT, backup/restore and deployment runbook. |

Historical CI run IDs in the Development Registry apply only to their recorded commits. They must not be reused as evidence for later code changes.

## 4. Execution waves and dependency order

### Wave 0 — Baseline and release controls
- Keep this plan and Development Registry aligned.
- Confirm current default branch, open PRs, CI workflow and required environments.
- Maintain an open-decision register; do not implement through unresolved policy.
- Produce module-level acceptance checklists and dependency links.

**Exit:** every work item has a source requirement, owner/workstream, dependencies, acceptance evidence and status.

### Wave 1 — Close current foundations
1. Verify the merged document-numbering foundation; PR #5 is merged, but automated verification, migration compatibility, concurrency and rollout policy remain open.
2. Close remaining Core & Organization browser/operational acceptance.
3. Close Identity and authorization browser/deployment acceptance.
4. Close Master Data and Commercial Master Data acceptance without bypassing DEC-001.

**Exit:** no critical foundation is marked complete solely from code presence; required CI and acceptance evidence are attached.

### Wave 2 — Inventory and commercial transaction acceptance
1. Complete Inventory reconciliation, Stock Opname and warehouse operational gaps.
2. Complete Sales/Purchasing browser E2E and UAT.
3. Verify approval, idempotency, outbox, reservation and posting interactions.
4. Integrate centralized numbering into approved document consumers only after document-number contract is stable.

**Exit:** end-to-end source-to-stock and order-to-fulfillment flows pass, with auditable state transitions and concurrency tests for critical writes.

### Wave 3 — Finance & Accounting
- Audit ledger/journal, chart of accounts, posting rules, periods, AR/AP, payment and reconciliation requirements.
- Resolve DEC-002, DEC-003 and all relevant posting/period decisions before final schema.
- Implement journal posting, reversal/correction, idempotency, outbox and reconciliation controls.
- Integrate document numbering according to the approved central contract.

**Exit:** balanced posting invariants, period controls, source-document traceability, concurrency/idempotency tests and Finance UAT.

### Wave 4 — Tax, Fixed Assets, Manufacturing, HR & Payroll
- Tax: validate effective-date Indonesian tax rules and DEC-003.
- Fixed Assets: resolve DEC-005; implement acquisition, depreciation, disposal and accounting integration.
- Manufacturing: resolve costing dependency DEC-001; implement approved BOM/routing/planning/execution scope.
- HR/Attendance/Payroll: resolve DEC-006/007 and validate applicable regulations at implementation time.

**Exit:** each domain has independently reviewed schema, backend, UI, integration and acceptance evidence.

### Wave 5 — Reporting, cross-module integration and release
- Build reports from verified source data and permission-aware scopes.
- Reconcile operational subledgers to Finance/GL where applicable.
- Run cross-module regression, security, browser E2E, UAT, performance and migration upgrade tests.
- Verify deployment configuration, backup/restore and operational runbooks.

**Exit:** release candidate passes the agreed acceptance matrix and business UAT. Production readiness is a separate explicit approval.

## 5. Work-item definition and Definition of Done

Every implementation issue/PR must state:
- Change ID and source requirement/reference.
- In-scope behavior and explicit non-goals.
- Dependencies and affected consumers.
- Schema/FK/unique/index impact, or explicit N/A.
- Backend/API/permission/data-scope impact.
- Frontend pages/components and UI/UX acceptance.
- Migration upgrade/rollback considerations.
- Test cases and evidence required.
- Registry/Changelog updates.

A work item may be marked COMPLETED only when applicable checks pass:
- Business behavior matches the approved source.
- Schema and FK targets, delete behavior, unique scope and indexes are reviewed.
- Existing migrations are preserved; new migration tested on empty and upgrade databases.
- Backend validation, authorization, data scope, audit and transaction rules are verified.
- Frontend uses real API contracts and follows UI/UX page/state/accessibility/responsive requirements.
- Unit/feature/integration tests pass; MariaDB 10.11 is verified for DB-sensitive behavior.
- Concurrency/idempotency tests pass for critical operations.
- Impacted consumers and regression tests are checked.
- Development Registry, Changelog and relevant technical docs are updated.
- Review and UAT evidence is attached where required.

Use these statuses consistently:
- NOT_STARTED: no implementation started.
- IN_PROGRESS: implementation underway.
- BLOCKED: waiting on dependency, evidence or business decision.
- IMPLEMENTED: code exists; verification/acceptance incomplete.
- TESTED: required automated tests passed; broader acceptance may remain.
- COMPLETED: all applicable acceptance criteria and evidence are satisfied.

## 6. Active blockers and decisions

| ID | Decision / blocker | Affected work | Rule |
|---|---|---|---|
| DEC-001 | Inventory/product costing valuation method | Master Data costing, Inventory valuation, Manufacturing costing, Accounting | Do not implement valuation-dependent behavior until resolved. |
| DEC-002 | Base currency | Core, Finance, Accounting, AR/AP, reporting | Do not assume a company base currency. |
| DEC-003 | Tax policy and period | Sales, Purchasing, Tax, invoices and journal posting | Validate policy and effective dates before implementation. |
| DEC-004 | Three-way match tolerance | Purchasing invoice matching | Do not invent tolerance thresholds. |
| DEC-005 | Depreciation method | Fixed Assets and Accounting | Require explicit policy. |
| DEC-006 | Payroll / PPh 21 / BPJS | HR & Payroll and Tax | Validate regulation effective at implementation date. |
| DEC-007 | Attendance source | Attendance and Payroll | Require approved source and integration policy. |
| DEC-008 | Email/push provider | Notifications and integration operations | Do not bind to an unapproved provider. |
| DEC-009 | Approval thresholds and approvers | Workflow and approval-enabled transactions | Require explicit authority matrix. |
| DEC-010 | Retention and backup | Audit, files, integration logs and operations | Require approved retention and recovery objectives. |
| SEQ-001 | Number format when FY name contains separator characters; legacy sequence configuration; closed-FY backdating; nullable unique-scope behavior; MariaDB locking proof | Document numbering | PR #5 has been merged; follow-up verification and policy resolution must be delivered through a new change before configuration/consumer rollout. |

## 7. Immediate next actions

0. Execute CHG-ERP-001 repository-wide coverage mapping: reconcile every menu leaf to an API, permission, page/workspace, test and registry status; distinguish implemented, partial, blocked and placeholder without inventing missing business rules. Resolve Wave 0 inconsistencies before integrated Wave 1/2 remediation.

1. Verify the merged PR #5 migration and service against actual schema and approved numbering contract; the PR is merged, but merge status is not acceptance evidence.
2. Add focused regression tests for ambiguous/overlapping financial years, FY label formatting, branch/global uniqueness and closed-period policy once the policy is confirmed.
3. Run the existing GitHub CI workflow on the PR: Laravel/SQLite, MariaDB 10.11 and React lint/build.
4. Verify concurrency behavior on MariaDB; do not infer it from SQLite tests.
5. Only after the numbering contract is stable, design configuration API/UI and consumer integration for Journal, Sales Order and Purchase Order.
6. Update the Registry and Changelog with the actual result, not an expected result.

## 8. Change control

This plan is updated as delivery evidence changes. It does not authorize changing business requirements. A conflict between the Master ERP Document, UI/UX Guide, database and code must be reported and resolved before the affected implementation continues.
