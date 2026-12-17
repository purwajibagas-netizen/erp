# Master Execution Plan — ERP Single Company

> Baseline: 2026-12-14 (documentation review). This plan is a delivery index, not a replacement for the Master ERP Document, UI/UX Guide, module contracts, or `docs/DEVELOPMENT_REGISTRY.md`.
> Status is copied from the current Development Registry and must only be promoted when implementation evidence and acceptance tests exist.

## 1. Governing sources and conflict rule

1. `Dokumen Induk ERP Single Company Lengkap dengan Diagram Integrasi` (received filename includes v1_2; title page says Version 1.0, 11 December 2026, Draft): business requirements, schema baseline, module scope, transaction and integration rules. Version conflict must be resolved by the document owner; do not silently treat v1.2 as approved.
2. `Pedoman Design UI/UX Frontend ERP Single Company` (title page Version 1.0, 11 December 2026): frontend interaction, page patterns, responsive and accessibility acceptance.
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
| Master Data catalog | FOUNDATION IN PROGRESS | Catalog schema/APIs/UI and test evidence exist; product costing must implement FIFO as the default and retain per-product FIFO/MWA configuration under DEC-001. | Close remaining catalog and commercial-master-data acceptance, MariaDB and browser E2E. |
| Commercial Master Data | FOUNDATION IN PROGRESS | Customer/supplier, groups, supplier products and price-list workflows are recorded. | Define unresolved price-list duplicate/overlap policy; complete browser and MariaDB acceptance. |
| Shared Services / Workflow | FOUNDATION IN PROGRESS | Idempotency, outbox and approval foundations and CI evidence are recorded. | Notification listeners, approval operational controls, department/SLA/delegation decisions and outbox worker verification. |
| Inventory & Warehouse | FOUNDATION PARTIAL — ACCEPTANCE GATES PENDING | Stock ledger, dimensions, reservations, Goods Receipt, Delivery Order and Stock Transfer foundations are recorded. | Stock Opname, valuation/costing with FIFO default and per-product FIFO/MWA (DEC-001), picking/packing/tasks, complete reconciliation, browser E2E and UAT. |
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
| DEC-001 | Inventory/product costing valuation method | Master Data costing, Inventory valuation, Manufacturing costing, Accounting | Implement FIFO as the default and retain per-product FIFO/MWA selection; complete effective-dated controlled-transition policy and valuation acceptance before production posting. |
| DEC-002 | Base currency | Core, Finance, Accounting, AR/AP, reporting | Do not assume a company base currency. |
| DEC-003 | Tax policy and period | Sales, Purchasing, Tax, invoices and journal posting | Configurable PPN/PPh selection per document is approved; company PKP status and tax computation/posting details still require validation. |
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


## 9. Feature-level execution roadmap (mandatory sequence)

The following is the execution breakdown for planning and tracking. It does not add business requirements beyond the governing Master ERP source. Exact fields, calculations, lifecycle statuses, permission codes and acceptance rules must be verified against that source and current repository contracts before implementation.

### 01 — Foundation
1. Runtime/environment/dependency baseline.
2. API versioning and success response contract.
3. Global exception and error response contract.
4. Request ID, structured logging and correlation.
5. Authentication middleware and API security baseline.
6. Validation error contract.
7. Idempotency and transaction conventions.
8. Frontend API client and error handling.
9. Frontend route guard and permission integration.
10. CI: backend, MariaDB, lint, typecheck and production build.

### 02 — Core & Organization
1. Company profile.
2. Branch management.
3. Warehouse management.
4. Currency management.
5. Exchange rates.
6. Financial years.
7. Financial periods.
8. Period close/reopen controls, only with approved audit/posting rules.
9. Document numbering configuration.
10. Document numbering integration with approved transaction consumers.

### 03 — Identity & Authorization
1. User management.
2. Employee-user relationship.
3. Role management.
4. Permission management.
5. Role-permission assignment.
6. Branch access.
7. Warehouse access.
8. Login/logout/password reset lifecycle.
9. MFA/TOTP and recovery, according to approved policy.
10. Session listing and revocation.
11. Login/security audit.
12. Authorization, object-level access and IDOR regression.

### 04 — Master Data
**Catalog:** categories -> brands -> UOM -> UOM conversions -> product -> variants -> barcodes -> product UOM conversions -> batch/serial tracking configuration -> costing configuration.

**Commercial:** customer groups -> customers -> supplier groups -> suppliers -> supplier-product relationship -> preferred supplier -> customer price-list headers -> price-list items -> duplicate/overlap validation policy.

Product and variants must use the approved parent/child model and supported API save flow. Costing/valuation must use FIFO as the default with per-product FIFO/MWA support; effective-dated transitions and valuation acceptance remain required. Do not invent catalog or commercial fields.

### 05 — Shared Services / Workflow
1. Workflow definition.
2. Workflow versioning.
3. Approval routing.
4. Approval request creation.
5. Sequential/parallel approval where specified.
6. Approve/reject/revise/resubmit lifecycle.
7. Delegation and escalation after policy approval.
8. Notification inbox.
9. Notification preferences.
10. Notification delivery/provider integration after DEC-008.
11. Attachment management.
12. Audit log.
13. Transactional outbox.
14. Retry, dead-letter/failure handling and worker operations.

### 06 — Inventory & Warehouse
1. Stock dimensions.
2. Stock ledger.
3. Stock balance.
4. Stock availability.
5. Batch management.
6. Serial number management.
7. Stock reservation.
8. Reservation release/expiry.
9. Goods Receipt posting.
10. Delivery Order posting.
11. Stock adjustment.
12. Stock opname.
13. Stock opname approval and posting.
14. Stock transfer dispatch.
15. Stock transfer receipt.
16. Partial receipt and discrepancy handling.
17. Warehouse locations.
18. Putaway.
19. Picking.
20. Packing.
21. Warehouse task management.
22. Stock valuation.
23. Cost adjustment.
24. Ledger-to-balance reconciliation.

Valuation and costing-dependent steps must follow the approved DEC-001 default (FIFO) and per-product FIFO/MWA capability; do not post until valuation implementation and controlled transitions are accepted. Tracked-item flows must carry batch/serial identity end-to-end; a master-data screen alone is not operational support.

### 07 — Purchasing
1. Purchase Request.
2. Purchase Request approval.
3. Request for Quotation.
4. Supplier invitation.
5. Supplier quotation.
6. Quotation comparison.
7. Purchase Order.
8. Purchase Order approval.
9. Purchase Order revision.
10. Goods Receipt.
11. Partial receipt.
12. Purchase Invoice.
13. Three-way matching.
14. Matching dispute handling.
15. Purchase Return.
16. Supplier Credit Note.
17. Supplier Payment.
18. Payment allocation.
19. AP integration.
20. Purchasing reconciliation.

Three-way matching tolerance is blocked by DEC-004. Invoice/payment posting must integrate with approved Finance contracts.

### 08 — Sales
1. Sales quotation.
2. Quotation revision.
3. Quotation approval.
4. Sales Order.
5. Sales Order approval.
6. Stock availability check.
7. Stock reservation.
8. Delivery Order.
9. Partial delivery.
10. Sales Invoice.
11. Invoice source allocation.
12. Sales Return.
13. Credit Note.
14. Customer Receipt.
15. Payment allocation.
16. Sales commission.
17. Commission rules.
18. AR integration.
19. Sales reconciliation.

Preserve current SO/DO contracts and complete only verified gaps. Direct delivery and commercial policy must follow the approved source.

### 09 — Finance & Accounting
1. Chart of Accounts.
2. Accounting periods.
3. Accounting configuration.
4. Cash accounts.
5. Bank accounts.
6. Cash transactions.
7. Bank transactions.
8. Bank transfers.
9. Bank reconciliation.
10. Journal entry.
11. Journal approval.
12. Journal posting.
13. Journal reversal/correction.
14. General Ledger.
15. Accounts Receivable.
16. AR open items and allocation.
17. Accounts Payable.
18. AP open items and allocation.
19. Accounting mapping.
20. Period closing.
21. Trial Balance.
22. Financial statements.
23. Subledger reconciliation.

DEC-002 base currency and applicable posting/period policies must be resolved before finalizing dependent behavior. Enforce balanced journals, source traceability, idempotency and immutable posted records as required by the source.

### 10 — Tax
1. Tax profiles.
2. Tax types.
3. Tax codes.
4. Tax rates.
5. Effective-dated tax rules.
6. Tax determination.
7. Sales tax transactions.
8. Purchase tax transactions.
9. Tax adjustments.
10. Tax periods.
11. Tax reporting.
12. Tax reconciliation.

DEC-003: PPN/PPh support and per-document selection are approved. Company PKP status, applicable tax codes/rates, input-tax recoverability, withholding, rounding, price tax treatment and reporting periods remain unresolved. Verify rules and effective dates before enabling automated tax calculation or posting; do not hardcode assumed rates.

### 11 — Manufacturing
1. Bill of Materials.
2. BOM versions.
3. Work centers.
4. Routing.
5. Operations.
6. Production planning.
7. Production Order.
8. Material requirements.
9. Material issue.
10. Work in Process.
11. Production receipt.
12. Scrap.
13. Actual production costing.
14. Cost variance.
15. Production reconciliation.

Manufacturing depends on Inventory, costing and Finance. Costing-dependent behavior waits for DEC-001.

### 12 — HR & Attendance
1. Department.
2. Position.
3. Employee.
4. Employee documents.
5. Employee contract.
6. Employee assignment.
7. Shift management.
8. Work schedules.
9. Attendance source/device after DEC-007.
10. Raw attendance logs.
11. Attendance processing.
12. Attendance correction.
13. Leave management.
14. Overtime.
15. Holiday/calendar.
16. Attendance reporting.

Apply sensitive-data access controls and audit to employee and attendance records.

### 13 — Payroll
1. Salary components.
2. Salary structures.
3. Payroll periods.
4. Payroll configuration.
5. Payroll calculation.
6. PPh 21 rules.
7. BPJS rules.
8. Payroll run.
9. Payroll adjustment.
10. Payroll approval.
11. Payslip.
12. Payroll payment.
13. Payroll journal posting.
14. Payroll reconciliation.

DEC-006 and applicable current statutory rules must be resolved and verified before production calculation.

### 14 — Fixed Assets
1. Asset categories.
2. Asset register.
3. Asset acquisition.
4. Asset capitalization.
5. Depreciation configuration.
6. Depreciation run.
7. Depreciation approval/posting.
8. Asset transfer.
9. Asset disposal.
10. Gain/loss journal.
11. Asset reconciliation.

DEC-005 depreciation policy must be approved before final calculation behavior.

### 15 — Reports & Dashboard
1. Role/branch-aware dashboard.
2. Operational dashboard.
3. Inventory reports.
4. Purchasing reports.
5. Sales reports.
6. Finance reports.
7. Accounting reports.
8. Tax reports.
9. Manufacturing reports.
10. HR reports.
11. Payroll reports.
12. Fixed Asset reports.
13. Report filters and exports.
14. Snapshot/data freshness controls.

Every KPI requires an approved definition, source, calculation, permission scope and reconciliation. Do not fabricate dashboard data.

### 16 — System Validation & Go-live
1. Full regression testing.
2. Cross-module integration testing.
3. End-to-end business scenarios.
4. Authorization/security/IDOR testing.
5. Concurrency and idempotency testing.
6. MariaDB fresh-install and upgrade migration testing.
7. Performance/load testing.
8. Responsive/accessibility testing.
9. Backup and restore rehearsal.
10. Monitoring and alerting.
11. Deployment automation and configuration review.
12. User Acceptance Testing.
13. Data migration/cutover rehearsal.
14. Go-live checklist.
15. Explicit production release approval.
16. Post-go-live monitoring.

## 10. Immediate execution recommendation

Start with verification, not a broad rewrite:
1. Verify document numbering migration/service, uniqueness, financial-year edge cases, MariaDB concurrency and SO/PO consumers.
2. Close Core & Organization browser and operational acceptance.
3. Close Identity & Authorization session, scope and browser acceptance.
4. Close Master Data catalog/commercial acceptance, including product-variant save flow and MariaDB/browser checks.
5. Close Shared Services operational controls and Inventory stock opname, tracked-item lifecycle and reconciliation.
6. Complete Purchasing and Sales browser E2E/UAT.
7. Begin Finance & Accounting only after its detailed scope/dependencies and relevant decisions are audited.

This sequence is a recommendation based on the current registry and dependency plan, not a claim that these work items have been completed. Update status only from current evidence.


## 11. Documentation baseline controls — 2026-12-14

- The received Master ERP filename includes `v1_2`, but its title page states Version 1.0 and Draft status. Until owner approval, record its internal version as 1.0 and keep the filename discrepancy open.
- The UI/UX Guide title page states Version 1.0 and explicitly describes a recommendation baseline, not implementation acceptance.
- The Master ERP document's 190-table count is inherited scope, not evidence of completed/validated migrations. The document itself says it is not final executable SQL or production-ready.
- Changelog IDs must be globally unique within the repository change history. See the 2026-12-14 changelog consolidation and `docs/SOURCE_DOCUMENT_REGISTER.md`.
- Status in this plan is an index only. Current implementation and verification evidence remain in Development Registry and commit/CI records.

## Decision status update - Purchasing owner decisions (2026-12-16)

The owner has selected FIFO as the default valuation method (DEC-001; per-product FIFO/MWA remains supported), IDR (DEC-002), configurable PPN/PPh selection per document (DEC-003), 0% price variance tolerance (DEC-004), and hybrid approval mode (DEC-009). Purchase Return may conditionally accept previously used goods after inspection and special approval.

DEC-003 detail: company PKP status is not determined. Each document can select no tax, PPN, PPh, or both PPN and PPh. Do not infer tax status or automatically apply a tax type. Tax rates, applicability, input-tax recoverability, withholding treatment, rounding, tax-inclusive/exclusive pricing and reporting periods remain unresolved. DEC-009 still requires approval thresholds, role matrix, document coverage, SoD, delegation and SLA/escalation. Return inspection disposition and inventory/AP/tax posting contracts also remain open. Do not represent dependent features as complete until these details and acceptance tests are closed.


## CHG-PUR-010 progress update (2026-12-16)
- Completed: positive Stock Opname variance requires documented base-currency unit cost and source evidence; FIFO/MWA valuation is posted atomically.
- Completed: MWA reconciliation is separated into one paginated row per warehouse/product scope; no repeated aggregate values in the dimension-level table.
- Completed: serial-linked MWA receipt cost resolution; FIFO serial receipt/return layer provenance remains fail-closed.
- In progress: Purchase Return first vertical slice (posted GR source, inspection/SoD, approval quantity reservation, FIFO/MWA stock posting, lifecycle API and UI) implemented and functionally tested.
- Outstanding: Supplier Credit Note, supplier credit balance/refunds, explicit invoice allocation, AP/GL journals and reversals; scrap disposal and quarantine release; FIFO multi-layer/serial return; tax/GL/period integration; MariaDB concurrency validation.
- Latest full backend regression: 196 passed / 1,283 assertions; 22 MariaDB/MySQL/process-concurrency tests skipped. Frontend build previously passed with 284 modules; rerun after inspector selector update.


### Supplier Credit Note implementation progress (2026-12-16)
- Implemented CN draft/submit/approve/post/cancel lifecycle, sequence numbering, multiple Purchase Return references with active draft reservations, explicit multi-invoice AP allocations, supplier credit balance and immutable balance movement history.
- CN posting is fail-closed unless period and active semantic GL mapping exist; mapped posting tested for AP reduction and supplier credit balance. Tax-bearing and foreign currency are blocked pending validated snapshots/conversion.
- Remaining: full DEC-009 workflow integration, refund, future invoice credit-balance application, reversal/counter-document, tax and FX, comprehensive audit/reconciliation, MariaDB concurrency tests.
- Full backend: 198 passed / 1,317 assertions; 22 concurrency tests skipped. Frontend: 285 modules built.


### Supplier Credit Balance settlement API progress (2026-12-16)
- Added explicit AP application and supplier refund request/approval/processing APIs, with transactional balance locks, branch/supplier/currency checks, mapping-driven journal posting, immutable settlement movement history, and a per-CN remaining-credit cap for applications.
- CHG-PUR-011 adds the initial permission-aware AP application and refund workflow UI, a branch-scoped paginated refund list endpoint, and a shared purchasing workspace visual baseline.
- Remaining: complete Purchasing screen-by-screen UI acceptance, dedicated application/refund lifecycle and concurrency tests, external refund confirmation/reconciliation, CN reversal, full reconciliation, browser E2E/UAT and DEC-009 workflow integration. Status remains IN PROGRESS.

## CHG-ERP-036A - Inventory receipt valuation linkage design (2026-12-16)

- Read-only call-path review confirmed one Goods Receipt item can emit multiple Stock Ledger rows (serial/dimension units), while three-way match permits partial/many-to-many invoice allocations.
- A single `stock_ledger_id` on the receipt cost resolution is not a safe general representation. A many-to-many provenance/allocation relation is the candidate; quantitative serial FIFO/MWA allocation semantics still require explicit owner approval.
- Preserve decisions already recorded in this plan: FIFO default, per-product FIFO/MWA; IDR base currency; configurable per-document selection of no tax, PPN, PPh or both. Do not describe these high-level choices as wholly undecided. Their detailed transition, FX, PKP/tax-rate/recoverability/rounding policies remain open.
- Inventory-to-GL trigger timing, GRNI/accrual, account mapping, price variance and reversal contract remain unapproved. No journal posting implementation should begin until Finance provides the posting contract.
- Design record: `docs/changes/CHG-ERP-036A-receipt-cost-linkage-design.md`. No code/schema/database change. Inventory valuation remains PARTIAL / implementation blocked by the detailed allocation and Finance decisions.

## Owner-approved inventory serial costing policy (2026-12-16)

- MWA serial-tracked products: valuation scope remains warehouse + product; serial number is for physical traceability, not individual average cost.
- FIFO serial-tracked products: each invoice matching allocation must explicitly identify the serial units billed. Only selected serials are cost-resolved; remaining serials stay pending. Serial selection must be unique and tied to the originating Goods Receipt item.
- This policy is implemented as the first vertical slice in CHG-ERP-036B. Detailed sequential invoice, serial lifecycle, concurrency, reconciliation and UAT acceptance remain open.
- This policy does not approve inventory-to-GL timing, GRNI, account mappings, tax/landed-cost treatment or reversal journals. Those remain Finance-owned decisions.

## CHG-ERP-036C — MariaDB validation checkpoint (2026-12-16)

- The new serial allocation migration and complete 62-migration set passed on an isolated local MariaDB 10.4.32 schema. The target migration rollback/reapply and FK/unique constraints were verified.
- PurchaseInvoiceApiTest passed 22/22 (211 assertions) on that MariaDB schema after two MWA test fixtures were corrected to provide mandatory Stock Ledger stock dimensions.
- Full SQLite regression passed 200 tests / 1,344 assertions; 22 independent-connection concurrency tests were skipped.
- This checkpoint is not MariaDB 10.11 acceptance. Run the full MariaDB 10.11 CI suite and dedicated concurrency group before considering database/concurrency acceptance complete.
