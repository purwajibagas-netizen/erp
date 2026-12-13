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

- Master ERP v1.2 governs business processes, scope, fields, data relationships, statuses, permissions, API contracts, workflows, integrations, acceptance criteria, and implementation dependencies.
- UI/UX guide v1.0 governs interaction patterns, layout, responsive behavior, accessibility, and frontend acceptance.
- Current repository code, schema, automated tests, and CI are evidence of what exists; they do not override business requirements.
- Preserve source terminology and approved business rules.
- When sources conflict or are incomplete, record the exact conflict and evidence. Ask for a decision only where it blocks a safe implementation. Do not silently reconcile or invent a rule.
- Keep all unresolved business decisions visible in the decision register. Do not convert assumptions into defaults or production behavior without approval.

## 3. End-to-end implementation is mandatory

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

## 4. Preserve architecture and data integrity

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

## 5. Backend security and business correctness

For every API operation, verify:
- Authentication and least-privilege authorization.
- Branch and warehouse access/data isolation where applicable.
- Object-level authorization and IDOR resistance.
- Request validation on the server; frontend validation is only UX assistance.
- Correct transaction boundaries, rollback behavior, concurrency and duplicate-submit handling.
- Auditability for material business changes.
- Consistent error/status/response contracts.
- No sensitive data leakage or trust in client-supplied permission, price, cost, stock, tax, approval, or ownership values.

## 6. Frontend quality requirements

Every applicable page must implement:
- Correct route-specific content and navigation; no modal in place of a required dedicated page.
- Loading, initial, empty, no-results, success, validation, server/network error, permission-denied, and read-only states.
- Visible labels, required indicators based on backend rules, field-level errors, submit loading, and double-submit prevention.
- Consistent save/cancel/back behavior and confirmation for destructive or consequential actions.
- Responsive layouts, keyboard navigation, visible focus, accessible names, semantic controls, and adequate contrast.
- Real API-backed data and server-side filtering/pagination where appropriate.
- No dead buttons, decorative controls presented as actions, silent failures, or misleading success messages.

Use the UI/UX guide's patterns. Simple master forms may use a modal/drawer; complex or multi-section forms and transaction workflows use dedicated pages where the guide and process require them. A product with multiple variants must follow the approved product/variant model and save flow; do not collapse variants into unrelated product records or fabricate fields.

## 7. Whole-system impact review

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
