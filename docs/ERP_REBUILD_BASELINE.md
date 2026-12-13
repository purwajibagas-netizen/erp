# ERP End-to-End Rebuild Baseline

> **Mandatory project rules:** All work must follow [`docs/WORKING_RULES.md`](./WORKING_RULES.md). These rules apply to every contributor and every task in this repository.


Status: ACTIVE — baseline and delivery controls  
Branch: `rebuild/erp-end-to-end`  
Baseline branch: `main` at `d15cb982d5caaeb96f496c0468ca80e016baf12149ad22e95a6a69cd1948663f`

## 1. Governing sources

1. Master ERP specification received as `Dokumen_Induk_ERP_Single_Company_Lengkap_dengan_Diagram_Integrasi_v1_2.docx` — its title page states Version 1.0 (11 December 2026) and Draft status. Filename/version mismatch is unresolved; use the internal title-page version until the owner approves a correction.
2. Frontend UI/UX Guide received as `Pedoman_Design_UI_UX_Frontend_ERP_Single_Company_v1_0.docx` — title page states Version 1.0 (11 December 2026); it is a recommendation baseline, not evidence of implementation acceptance.
3. Repository code, migrations, seeders, API routes, automated tests and CI — evidence of implementation, never a substitute for business requirements.
4. `docs/DEVELOPMENT_REGISTRY.md`, `docs/MASTER_EXECUTION_PLAN.md`, change records and this baseline — delivery traceability.

When sources conflict, stop only the affected requirement, record the exact evidence and obtain a decision. Do not silently reinterpret requirements.

## 2. Fixed architecture baseline

- Single company, multi-branch, multi-warehouse; one ERP business database.
- Modular monolith with Laravel REST API and React TypeScript/TSX + Vite.
- MariaDB is the target database.
- No generic `tenant_id` or `company_id` on every table.
- Shared master data unless an approved requirement scopes it.
- Backend owns business rules, workflow, authorization and branch/warehouse data scope.
- Frontend is not allowed to fabricate business states, permissions, fields or successful transactions.

Repository evidence on `main`: `backend/composer.json` requires PHP `^8.2` and Laravel `^12.0`; frontend uses React 19, TypeScript 7 and Vite 8. The Master ERP source also specifies Laravel 12. The Development Registry has a stale/inconsistent Foundation row mentioning Laravel 13; correct the registry through a traceable documentation change, not by changing the runtime stack.

## 3. Rebuild rule

Existing code is an input to audit, not presumed complete. Preserve valid behavior and data. Do not perform destructive resets, rewrite migrations that may have run, or drop existing data. Schema corrections must use additive migrations with both fresh-install and upgrade-path tests.

Deliver each capability as a complete vertical slice:

1. Requirement and process mapping.
2. Schema and migration.
3. Model, domain/service logic and transaction boundaries.
4. API routes, request validation, authorization and data scope.
5. Automated backend tests.
6. Frontend API/types/hooks and complete page states.
7. End-to-end and integration tests.
8. Documentation and registry evidence.

No module is complete merely because a menu, route, controller, model, form or dashboard exists.

## 4. Implementation order

Follow the Master ERP source's dependency order:

| Stage | Domain | Completion gate |
|---|---|---|
| 01 | Foundation | Environment, conventions, API envelope, tracing, logging, error handling, CI |
| 02 | Core & Organization | Company profile, branches, warehouses, currencies, exchange rates, periods, numbering |
| 03 | Identity & Authorization | Users, roles, permissions, branch/warehouse access, audit |
| 04 | Master Data | Products and variants, UOM/conversions, customers, suppliers, price/tracking/cost configuration |
| 05 | Shared Services | Workflow, notifications, attachments, outbox, idempotency |
| 06 | Inventory & Warehouse Foundation | Stock dimensions, ledger, balance, reservations, valuation, locations/tasks |
| 07 | Purchasing | PR, RFQ, quotations, comparison, PO, GR, matching, invoices, returns, payments |
| 08 | Sales | Quotation, SO, reservation, DO, invoice, returns, receipts, commission |
| 09 | Finance & Accounting | Cash/bank, AR/AP, allocation, COA, journals, GL, close and statements |
| 10 | Tax | Tax setup, determination, transactions and reporting |
| 11 | Manufacturing | BOM, production, material issue, WIP, actual costing and variance |
| 12 | HR & Attendance | Employee, assignment, shifts, attendance, leave and overtime |
| 13 | Payroll | Periods/runs, components, tax/BPJS, approval, payslip and posting |
| 14 | Fixed Assets | Register, acquisition, depreciation, transfer and disposal |
| 15 | Reports & Dashboard | Operational, financial, accounting, tax, HR and manufacturing reporting |
| 16 | System validation & Go-live | E2E, security, performance, backup/restore, UAT and cutover |

Dependency changes require a written impact analysis and must not bypass prerequisite controls.

## 5. Required quality gates per capability

- Unit tests for domain calculations and rules.
- Feature/API tests for validation, lifecycle, permissions and database behavior.
- Integration tests for cross-module source-document flows.
- Concurrency/idempotency tests for numbering, stock, allocation and posting.
- Regression tests for affected existing capabilities.
- Security tests for branch isolation, warehouse scope, IDOR and privilege escalation.
- Performance checks for N+1, pagination and large datasets.
- UAT for real business scenarios.
- MariaDB verification; SQLite alone is not sufficient evidence for MariaDB-specific behavior.

Required reconciliations include stock ledger vs stock balance, stock valuation vs inventory GL, AR/AP subledgers vs control accounts, balanced journals, Trial Balance vs GL, payroll vs journal, and asset net book value vs fixed-asset GL.

## 6. Frontend acceptance

Every implemented page must provide appropriate loading, success, empty, no-results, validation, server/network error, permission-denied and read-only states. Lists require server-side pagination/filtering where applicable. Forms require labels, required markers grounded in API validation, field errors, submit loading and double-submit protection. Complex transactions use dedicated pages. Responsive behavior, keyboard access, focus states and accessible labels must be checked. Do not use mock data as production data.

## 7. Unresolved business decisions — implementation blockers where applicable

Preserve the Master ERP decision register; do not invent values:
- DEC-001 default product valuation (FIFO or Moving Weighted Average).
- DEC-002 company base currency (IDR is an assumption, not approval).
- DEC-003 tax policy and reporting periods.
- DEC-004 three-way matching tolerance.
- DEC-005 fixed-asset depreciation method by category.
- DEC-006 payroll/PPh 21/BPJS rules against current regulation.
- DEC-007 attendance device/source.
- DEC-008 email/push provider.
- DEC-009 final approval thresholds and authorized officers.
- DEC-010 retention and backup policy.

A capability may be developed behind an explicit configurable policy only where the source permits it; otherwise mark it blocked pending the relevant decision.

## 8. Initial baseline observations

- The current repository contains a Laravel 12 / PHP 8.2 backend and React 19 / TypeScript / Vite frontend.
- The current menu has a broad module catalogue. Menu presence is not implementation evidence.
- Existing repository registries contain status descriptions that require reconciliation against current code, migrations, API tests and CI.
- PR #9 is an earlier audit/hardening effort and remains separate. This rebuild branch starts from `main`; it does not silently merge or discard that work.
- Browser UAT and production deployment validation have not been established by CI alone.

## 9. Definition of done

The ERP is not declared complete until all in-scope menu capabilities have traceable requirements, schema/API/UI implementations, authorization and data-scope checks, cross-module behavior, automated test evidence, MariaDB validation, responsive/accessibility checks, documented UAT sign-off, operational backup/restore and go-live readiness. A blocked decision or unverified requirement remains explicitly open.


## 9. Source document control — 2026-12-14

See [Source Document Register](./SOURCE_DOCUMENT_REGISTER.md) for source version, authority, availability and unresolved metadata. Both Word documents were available as conversation uploads for this review but are not yet committed as repository files. A clean repository checkout therefore does not contain their binary contents. Do not claim the repository is self-contained until the owner-approved source files are added.

The Master ERP document itself says its 190-table count is inherited baseline scope and that the schema is not final executable SQL or production-ready until migrations and tests pass.
