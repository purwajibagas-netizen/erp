# ERP Single — Mandatory Engineering Working Rules

**Status:** Mandatory project policy  
**Applies to:** All contributors, AI agents, code changes, documentation, reviews, and releases  
**Governing baseline:** `docs/ERP_REBUILD_BASELINE.md`

These rules are persistent repository instructions. They apply to every task, not only the current rebuild phase. A task is not complete because one screen or one feature appears to work.

## 1. Start from evidence; inspect the whole affected flow

Before changing code:
1. Read the relevant requirement in the Master ERP document and UI/UX guide.
2. Inspect the current branch, working tree/commit history, related frontend pages/components, API client/types, backend routes/controllers/requests/services/models, migrations/seeders, permissions, and tests.
3. Trace the full user journey and all callers/consumers of the affected contract.
4. Check existing behavior and identify regression risks.
5. Record facts, assumptions, unresolved questions, and scope before implementation.

Do not infer implementation from menu presence, route presence, filenames, placeholder pages, mockups, or old status labels. Do not inspect only the file where a symptom appears when the root cause may cross layers.

## 2. Source-of-truth and decision discipline

- The Master ERP specification governs business processes, scope, fields, data relationships, statuses, permissions, API contracts, workflows, integrations, acceptance criteria, and implementation dependencies. Its received filename includes v1_2 but its title page states Version 1.0 (11 December 2026) and Draft status; see `docs/SOURCE_DOCUMENT_REGISTER.md` and do not silently treat v1.2 as approved.
- The UI/UX Guide title page states Version 1.0 (11 December 2026) and governs interaction patterns, layout, responsive behavior, accessibility, and frontend acceptance. It does not override Master ERP business rules.
- Current repository code, schema, automated tests, and CI are evidence of what exists; they do not override business requirements.
- Preserve source terminology and approved business rules.
- When sources conflict or are incomplete, record the exact conflict and evidence. Ask for a decision only where it blocks a safe implementation. Do not silently reconcile or invent a rule.
- Keep all unresolved business decisions visible in the decision register. Do not convert assumptions into defaults or production behavior without approval.

## 3. Source document and change control

- Keep `docs/SOURCE_DOCUMENT_REGISTER.md` current when governing source files, versions, approval status or repository availability change.
- Do not assume conversation-uploaded Word files are present in a fresh repository checkout. Record source-file availability explicitly.
- Every pull request must add a new, unique Change ID to `docs/CHANGELOG.md`; never reuse an existing ID for a different change record. Check the target branch's changelog before allocating an ID.
- Each changelog record must state the change scope and implementation, plus verification evidence and any pending acceptance/test gates. Do not record planned work as completed work.
- The `Changelog Policy` GitHub Actions check is mandatory for every pull request. A PR must update `docs/CHANGELOG.md`, add at least one new unique `CHG-*` entry with a non-empty bullet description, and contain no Git conflict markers. Resolve failures before requesting merge.
- Distinguish source code written, tests authored, tests executed, tests passed, CI passed on a specific commit, and business acceptance. These are separate evidence states.

## 4. End-to-end implementation is mandatory

Implement each capability as a complete vertical slice across all applicable layers:

1. Requirement, actor, process, lifecycle, and acceptance mapping.
2. Database schema, constraints, indexes, migration, and safe upgrade path.
3. Domain/model logic, service layer, transaction boundaries, and concurrency handling.
4. REST API, request validation, response contract, error handling, authorization, and data scope.
5. Frontend API integration, types, state management, pages, forms, lists, details, and user feedback.
6. Cross-module integration and reconciliation.
7. Unit, feature/API, integration, security, regression, and end-to-end tests.
8. Operational/documentation updates and acceptance evidence.

A feature is not complete if any required layer is missing. Do not replace real backend behavior with mock data or frontend-only calculations. Do not expose a menu item as implemented when it leads to a placeholder or unrelated combined page. If a capability is not yet implemented, label it honestly as unavailable or blocked.

## 5. Preserve architecture and data integrity

- Follow the approved modular-monolith architecture and existing repository conventions.
- Keep backend as the authority for business rules, workflow, permissions, and branch/warehouse data scope.
- Keep frontend concerns separated into the established layout/page/feature/shared/hooks/API/types/utils structure.
- Use server-side pagination and filtering for large datasets.
- Preserve API contracts and business behavior unless an approved requirement requires a change; update all consumers and tests together.
- Never invent routes, API fields, database columns, permission codes, enum values, statuses, or third-party APIs.
- Do not run destructive database commands against existing data.
- Do not rewrite or delete migrations that may already have been applied. Prefer additive, reversible migrations and test both fresh installation and upgrade from the supported existing schema.
- Use MariaDB-compatible schema and verify behavior against MariaDB. SQLite-only success is insufficient for MariaDB-specific behavior.
- Protect transaction integrity, idempotency, numbering, stock quantities, financial postings, and audit history.

## 6. Backend security and business correctness

For every API operation, verify:
- Authentication and least-privilege authorization.
- Branch and warehouse access/data isolation where applicable.
- Object-level authorization and IDOR resistance.
- Request validation on the server; frontend validation is only UX assistance.
- Correct transaction boundaries, rollback behavior, concurrency and duplicate-submit handling.
- Auditability for material business changes.
- Consistent error/status/response contracts.
- No sensitive data leakage or trust in client-supplied permission, price, cost, stock, tax, approval, or ownership values.

## 7. Frontend quality requirements

Every applicable page must implement:
- Correct route-specific content and navigation; no modal in place of a required dedicated page.
- Loading, initial, empty, no-results, success, validation, server/network error, permission-denied, and read-only states.
- Visible labels, required indicators based on backend rules, field-level errors, submit loading, and double-submit prevention.
- Consistent save/cancel/back behavior and confirmation for destructive or consequential actions.
- Responsive layouts, keyboard navigation, visible focus, accessible names, semantic controls, and adequate contrast.
- Real API-backed data and server-side filtering/pagination where appropriate.
- No dead buttons, decorative controls presented as actions, silent failures, or misleading success messages.

Use the UI/UX guide's patterns. Simple master forms may use a modal/drawer; complex or multi-section forms and transaction workflows use dedicated pages where the guide and process require them. A product with multiple variants must follow the approved product/variant model and save flow; do not collapse variants into unrelated product records or fabricate fields.

## 8. Whole-system impact review

Do not work only on the visible feature in isolation. For every change:
1. Search for all references, callers, routes, permission checks, API consumers, and dependent modules.
2. Assess upstream and downstream impacts, including accounting, inventory, purchasing, sales, tax, manufacturing, HR/payroll, assets, and reporting as relevant.
3. Update related types, documentation, tests, seeders, and UI states together.
4. Run targeted tests and broader regression checks for affected dependency paths.
5. Confirm unrelated modules and existing data flows are not broken.

Do not broaden scope blindly: use dependency mapping and evidence to cover all affected components without changing unrelated business behavior.

## 8. Verification and truthful reporting

- Run the repository's actual lint, typecheck, build, backend tests, migration tests, integration tests, and CI checks that apply.
- Verify the exact commit SHA and the CI run associated with that SHA.
- Report each check as passed, failed, pending, skipped, or not run. Never claim success based on a queued/running workflow.
- Do not claim browser UAT, production readiness, or MariaDB verification unless actually performed and evidenced.
- When a check cannot be run, state the limitation and the remaining risk.
- Inspect failure logs, fix root causes, and rerun relevant checks. Do not hide failed intermediate checks.
- Do not claim code was tested, deployed, or production-ready without evidence.

## 9. Git and change management

- Make work on the designated rebuild/feature branch, not directly on the protected baseline branch.
- Keep commits focused, descriptive, and reviewable; avoid unrelated mass rewrites.
- Before editing, fetch the latest file/version and use the current blob SHA to avoid overwriting concurrent work.
- Update execution plan, development registry, decision log, and change records when status or scope changes.
- Keep earlier audit work and rebuild work distinct unless an explicit integration decision is made.
- Open/update a pull request with scope, evidence, risks, migration notes, test results, and unresolved items.
- Confirm the `Changelog Policy` check passes. Never bypass it by omitting the change record or reusing an ID.
- Never state a PR is merged or deployed unless verified.

## 10. Module completion checklist

A module/capability can be marked **DONE** only when all applicable items are evidenced:

- [ ] Requirements and acceptance criteria traced to source.
- [ ] Workflow and lifecycle implemented.
- [ ] Schema/migrations safe for fresh install and upgrade.
- [ ] Backend domain logic and API implemented.
- [ ] Validation, authorization, and branch/warehouse data scope tested.
- [ ] Frontend list/detail/form and all relevant states implemented.
- [ ] Cross-module dependencies and reconciliations tested.
- [ ] Unit, API/feature, integration, security, regression, and E2E tests pass as applicable.
- [ ] MariaDB behavior verified.
- [ ] Responsive/accessibility checks completed.
- [ ] Documentation and execution registry updated.
- [ ] UAT evidence and business acceptance recorded where required.

If any item is missing, use **IN PROGRESS**, **BLOCKED**, or **NOT VERIFIED** with a clear reason; never mark DONE by appearance alone.

## 11. Required work report

For every substantial work session, report:
1. Scope inspected and source references.
2. Verified findings (not assumptions).
3. Files/layers changed and why.
4. Database/API/permission/integration impact.
5. Tests run and exact results.
6. Commit SHA, branch, PR, and CI status.
7. Remaining risks, blocked decisions, and next dependency.

## 12. Non-negotiable principle

**Complete, consistent, evidence-backed ERP behavior takes priority over speed, superficial UI completion, or the number of commits.** If information is missing, say so. If a design or implementation is wrong, correct it and explain the evidence. Never fabricate progress or completion.


## 13. Mandatory roadmap execution policy

The canonical module order and feature-level delivery sequence are maintained in `docs/MASTER_EXECUTION_PLAN.md`. Every contributor and AI agent MUST follow that plan unless an approved dependency/impact analysis documents why a different order is safe. The roadmap is mandatory work sequencing, not permission to invent requirements or business policy.

### 13.1 Module order

Execute in this dependency order:
1. Foundation and release controls.
2. Core & Organization.
3. Identity & Authorization.
4. Master Data (catalog, then commercial master data).
5. Shared Services / Workflow.
6. Inventory & Warehouse Foundation.
7. Purchasing.
8. Sales.
9. Finance & Accounting.
10. Tax.
11. Manufacturing.
12. HR & Attendance.
13. Payroll.
14. Fixed Assets.
15. Reports & Dashboard.
16. System Validation & Go-live.

Do not interpret this as a requirement to rebuild existing modules. First audit current code, schema, API, UI, tests and CI. Preserve verified implementation and work only on evidenced gaps, regressions, or approved changes. Existing menu items, routes, screens or historical CI runs do not prove feature completion.

### 13.2 Feature-level sequencing

Within each module, follow the ordered feature list and dependency notes in `docs/MASTER_EXECUTION_PLAN.md`. At minimum, preserve these dependency chains:
- Core: company -> branch/warehouse -> currency/exchange rates -> financial year/period -> period controls -> document numbering and consumers.
- Identity: users -> roles/permissions -> assignments -> branch/warehouse scopes -> session/security audit.
- Master Data: categories/brands/UOM/conversions -> product -> variants/barcodes/product UOM -> tracking/batch rules -> customers/suppliers/groups -> supplier-product -> price lists.
- Shared Services: workflow definition/version -> routing/request/actions -> delegation/escalation -> notifications/attachments -> outbox/retry/operations.
- Inventory: dimensions/ledger/balance -> availability/reservation -> receipts/deliveries/transfers/adjustments -> stock opname -> warehouse locations/tasks -> valuation/reconciliation (valuation-dependent work waits for DEC-001).
- Purchasing: request -> RFQ/quotation/comparison -> PO/approval -> receipt -> invoice/matching -> return/credit -> payment/allocation -> AP reconciliation.
- Sales: quotation -> SO/approval -> availability/reservation -> delivery -> invoice -> return/credit -> receipt/allocation -> commission -> AR reconciliation.
- Finance: COA/periods/configuration -> cash/bank -> journal/approval/posting/reversal -> GL -> AR/AP/allocation -> reconciliation/closing/statements.
- Tax: profiles/types/codes/rates/effective rules -> tax determination -> transaction calculation -> adjustments/periods/reports/reconciliation.
- Manufacturing: BOM/version -> work centers/routing -> planning/order -> material issue/WIP -> production receipt/scrap -> actual costing/variance/reconciliation.
- HR: organization/employee/contract/assignment -> shifts/schedules -> attendance source/raw logs/processing/correction -> leave/overtime/reporting.
- Payroll: components/structures/periods -> calculation -> statutory tax/BPJS rules -> payroll run/adjustment/approval -> payslip/payment -> journal/reconciliation.
- Fixed Assets: categories/register -> acquisition/capitalization -> depreciation policy/run/posting -> transfer/disposal -> gain/loss and reconciliation.
- Reporting: define KPI/source/filters/permissions/freshness -> operational and domain reports -> exports/snapshots -> reconciliation.
- Go-live: regression/integration/E2E -> security/concurrency/performance -> migration upgrade -> backup/restore/monitoring/deployment -> UAT/cutover -> explicit release approval.

The detailed feature inventory is a planning breakdown. The Master ERP source, approved module contracts and decision register remain authoritative for exact fields, statuses, calculations and scope.

### 13.3 Mandatory work method for every feature

For each feature, complete one vertical slice in this order:
1. Trace source requirement, actor, lifecycle and acceptance criteria.
2. Map upstream/downstream dependencies and existing consumers.
3. Review schema, FK, indexes, uniqueness, data scope and migration upgrade path.
4. Implement backend domain/model/service, transaction and concurrency controls.
5. Implement API validation, authorization, response/error contract and audit.
6. Add backend tests before treating the API as ready for UI integration.
7. Implement frontend API/types/state and the correct list/detail/form/page pattern.
8. Cover loading, empty, no-result, validation, server/network error, permission-denied, read-only, success and submit-in-progress states as applicable.
9. Integrate affected modules and test reconciliation/source-document traceability.
10. Run unit, feature/API, integration, regression, security and E2E checks as applicable; verify MariaDB for DB-sensitive behavior.
11. Update Development Registry, Changelog, decision/change records and acceptance evidence.

Do not start dependent feature implementation while a blocking decision or prerequisite is unresolved. Non-dependent work may continue only when isolation from the blocker is demonstrated and documented.

### 13.4 Production-readiness gate

No module or ERP release may be called production-ready based only on code presence, menu coverage, successful frontend build, SQLite tests or historical CI. Require applicable evidence for:
- requirements and business UAT sign-off;
- fresh-install and supported upgrade migrations on target MariaDB;
- authentication, least privilege, IDOR and branch/warehouse isolation;
- transaction integrity, concurrency and idempotency for critical writes;
- stock ledger/balance/valuation reconciliation;
- AR/AP subledger to GL, journal balance and Trial Balance reconciliation;
- tax, payroll and fixed-asset calculations/postings under approved current policy;
- cross-module browser E2E and regression;
- security, performance, monitoring and operational alerting;
- tested backup/restore, deployment, rollback and cutover runbooks;
- explicit production release approval.

Record each gate as PASSED, FAILED, PENDING, BLOCKED, SKIPPED or NOT RUN with commit-specific evidence. Never promote a status without evidence.
