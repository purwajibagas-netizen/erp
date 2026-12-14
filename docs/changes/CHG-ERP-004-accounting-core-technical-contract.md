# CHG-ERP-004 — Accounting Core Technical Contract (Proposal)

- Date: 2026-12-14
- Type: Technical design proposal
- Status: PROPOSED — requires business and technical approval
- Scope: Finance & Accounting foundation, before application implementation
- Business source: Dokumen Induk ERP Single Company Lengkap dengan Diagram Integrasi (received filename v1_2; title page identifies Version 1.0, Draft, 11 December 2026).

## 1. Purpose and decision boundary

This document translates the Master ERP accounting requirements into a proposed implementation contract. It is not authorization to create migrations or operational posting behavior. It does not decide unresolved business policies.

The contract must preserve these source requirements:
- Source transaction → journal generation → journal → General Ledger → Trial Balance → P&L, Balance Sheet, Cash Flow → closing.
- Posted journals are balanced, traceable to source, immutable, subject to period lock, and corrected through reversal/correction.
- Multi-currency journals balance in company base currency; historical document exchange rates are retained.
- Payments and payment allocations are separate entities; allocation cannot exceed outstanding.
- Posting is retry-safe and consistent with source transactions; asynchronous integration uses a transactional outbox and idempotent consumers.

## 2. Explicitly unresolved decisions

The following must remain configurable or blocked until approved:
- DEC-001: inventory costing method (FIFO or Moving Weighted Average). No valuation journal mapping or cost calculation is fixed here.
- DEC-002: company base currency. The design uses the existing company base-currency reference; it does not assume IDR or any other currency.
- DEC-003: tax policy, tax determination, reporting periods and rounding treatment. No tax rate or tax account is specified.
- DEC-004: PO-GR-Invoice matching tolerances and exception policy.
- DEC-009: approval thresholds and authorized approvers.
- Fiscal-period close/reopen authority, posting cut-off, FX gain/loss policy, COA structure/account codes, and journal numbering policy also require explicit approval where not already governed by an approved source.

## 3. Proposed domain boundaries

### 3.1 Chart of Accounts (COA)
COA is the controlled master for ledger accounts. Proposed minimum concepts:
- Account code and name.
- Account classification/type and normal balance.
- Parent account for hierarchy, if hierarchical reporting is approved.
- Posting-enabled/status flag.
- Control-account designation and restrictions where applicable.
- Effective/active dates and audit metadata.

Rules:
- Account codes and classifications must not be invented by operational modules.
- A posted journal line must reference a valid posting-enabled account.
- Parent/header accounts must not accept direct postings if the approved COA policy defines them as grouping-only.
- Deactivation must not invalidate historical journal references.
- Account code uniqueness and hierarchy constraints must be enforced server-side and transactionally.

The final account taxonomy, mandatory fields, code format, hierarchy depth and control-account list are pending COA approval.

### 3.2 Journal entry and lines
Proposed journal header concepts:
- Immutable document identifier/number.
- Posting date and financial period reference.
- Status and lifecycle timestamps.
- Branch/company scope as required by the repository's organization model.
- Transaction currency context where relevant.
- Description/reference and source metadata.
- Created/posted actor and audit metadata.

Proposed journal line concepts:
- Account reference.
- Debit and credit in base currency.
- Optional foreign currency reference, exchange rate, debit foreign and credit foreign.
- Branch and other approved dimensions.
- Description and source-line reference where applicable.

Invariants:
- A journal must contain valid lines and must balance: sum(debit_base) = sum(credit_base).
- A line must not contain both a positive debit and positive credit unless a formally approved representation explicitly requires it; default proposal is one-sided amount per line.
- Amount precision, rounding mode and tolerance must be approved and consistently applied.
- Foreign-currency amounts preserve the document's historical rate; they are not recalculated using the latest exchange rate.
- The base-currency identity is read from the approved company configuration, never hard-coded.
- Draft journals may be edited under permission; posted journals are immutable.
- Posting must validate the financial period and account status inside the same transaction as the journal state transition.

### 3.3 Source traceability and idempotency
Proposed source-link contract:
- Source module/type, source document ID, source line ID where applicable.
- Source event/lifecycle trigger (for example, approved invoice or posted receipt), not merely a mutable document status.
- Journal ID and posting purpose/version.
- Stable idempotency key unique within a defined source scope.
- Correlation/causation identifiers and audit metadata.

Rules:
- A repeated request with the same idempotency key returns the original posting result and must not create another journal.
- A conflicting payload using an already-consumed key must be rejected or surfaced as a conflict; it must not silently mutate the original journal.
- The unique constraint is enforced in the database, not only by application pre-check.
- Concurrent posting attempts must serialize safely and produce at most one committed journal for the same source event.
- Distinct legitimate accounting effects from one source document must use distinct, explicit posting purposes/event identities.
- Source correction is a new traceable event; it must not rewrite the historical source link.

### 3.4 Centralized posting boundary
All modules request accounting through one application-level posting boundary. Operational controllers must not write journal tables directly or embed account codes.

Proposed responsibilities:
1. Validate source event identity and authorization.
2. Resolve effective-dated accounting mappings/configuration.
3. Validate source state and required evidence.
4. Resolve posting date, company base currency and open financial period.
5. Build journal lines using approved mapping and calculation policies.
6. Validate account eligibility, dimensions, currency context and balance.
7. Persist journal, lines, source link and audit/outbox records atomically.
8. Return a stable posting result for idempotent replay.

The posting boundary must not decide missing tax, costing, account mapping, approval or tolerance policies by fallback assumptions. Missing required configuration fails closed with an actionable validation error.

### 3.5 Period control
- Normal posting is permitted only to an open/active financial period covering the posting date.
- Period validation and journal posting must share a transaction/locking strategy that prevents a close/post race.
- Closed periods reject normal posting.
- Exceptional reopen requires a dedicated permission, reason, actor and audit record.
- Reopening does not silently edit or repost existing journals.
- Period close checklist, subledger reconciliation requirements and final close authority remain to be approved.

### 3.6 Reversal and correction
- Posted journals cannot be edited or deleted.
- Reversal creates a new journal linked to the original journal and records reason, actor, timestamp and reversal type.
- The reversal must preserve traceability and balance under the same currency rules.
- Reversal posting is subject to period rules; the policy for current-period versus original-period reversal must be approved.
- Source correction is a separate business transaction/event and must not overwrite the original source or posted journal.
- Duplicate reversal attempts are idempotent.

## 4. Transaction and integration consistency

For operations that must be atomic in the same database, use a database transaction. For asynchronous cross-module work, write the outbox event in the same transaction as the source state change; consumers must be idempotent.

The source document and accounting journal may be committed in one database transaction when they share the same database and business operation requires atomicity. If accounting is processed asynchronously, the source must expose a durable pending/posted/failed integration state and support retry without duplicate posting. The final choice is an implementation-level decision based on the existing repository architecture; it must not weaken the invariants above.

No event should be published as successfully committed before the database transaction commits.

## 5. Initial accounting event catalogue — placeholders, not mappings

The following are candidate source events for future vertical-slice design, not approved debit/credit mappings:
- Goods Receipt posted.
- Purchase Invoice approved/posted.
- Supplier Payment posted.
- Sales Invoice posted.
- Customer Receipt posted.
- Payment allocation posted.
- Purchase Return / Supplier Credit Note posted.
- Sales Return / Customer Credit Note posted.
- Inventory issue/adjustment/transfer valuation events.

Each event requires its own approved source contract, accounting treatment, effective-dated mapping, tax treatment where applicable, reversal policy and integration tests. A physical Goods Receipt must not automatically be assumed to create a supplier liability; receipt accrual treatment requires explicit policy.

## 6. Read models and reconciliation

Proposed read capabilities after journal posting is established:
- General Ledger by account, date range, branch and approved dimensions.
- Trial Balance by period/date cut-off and branch/company aggregation.
- Drill-down from report row → journal → source document.
- P&L, Balance Sheet and Cash Flow only after account classification, report mapping and accounting policies are approved.

Reconciliation gates:
- Total debits equal total credits for every posted journal and reporting cut-off.
- Trial Balance totals reconcile to the General Ledger.
- AP/AR open items reconcile to their GL control accounts once subledgers exist.
- Cash/bank balances reconcile to the cash/bank transaction ledger and statement matching.
- Inventory valuation reconciles to stock valuation and inventory GL at the same cut-off after DEC-001 is resolved.

## 7. Security and audit

- Enforce company/branch scope and permissions server-side; frontend visibility is not authorization.
- Separate permissions for COA maintenance, journal draft, journal posting, reversal, period close and exceptional reopen.
- Record actor, timestamp, action, entity, reason and correlation ID for sensitive operations.
- Do not expose journal mutation endpoints that permit edits to posted entries.
- Audit logs must not be treated as a substitute for immutable accounting source records.

Exact permission names and role assignments remain subject to the repository's Identity/Authorization conventions and DEC-009.

## 8. Proposed implementation sequence

1. Confirm this contract and resolve the blocking policies/decisions.
2. Inspect current repository conventions for migrations, models, services, authorization, audit, outbox, numbering and API tests.
3. Implement COA master and permissions.
4. Implement journal header/lines and centralized posting boundary.
5. Implement source links, database uniqueness/idempotency and reversal.
6. Implement period posting enforcement and controlled close/reopen.
7. Implement GL and Trial Balance read APIs.
8. Integrate one approved operational event at a time, beginning with a business-approved Purchasing/Receiving accounting treatment.
9. Add AP/AR, payment/receipt allocation, cash/bank and reconciliations as separate vertical slices.
10. Verify SQLite and MariaDB behavior, concurrency, API authorization, integration tests and browser UAT.

No schema, API, account mapping, migration or application behavior is authorized by this proposal.

## 9. Acceptance criteria before implementation can be considered complete

- Every posted journal balances in company base currency.
- Historical foreign-currency context and rate are preserved.
- Duplicate source events cannot create duplicate journals under retry or concurrency.
- Posted journals are immutable and correction is traceable through reversal/correction.
- Closed periods block normal posting; exceptional reopen is permissioned and audited.
- All posting is routed through the centralized boundary.
- Missing accounting configuration fails closed.
- Source-to-journal drill-down is available.
- GL and Trial Balance reconcile.
- Branch/company access is enforced server-side.
- Tests cover balance, invalid accounts, duplicate keys, concurrent posting, closed periods, reversal, authorization and MariaDB transaction/locking behavior.

## 10. Verification boundary

This is a design proposal derived from the Master ERP source requirements. It has not been validated against a fresh full repository implementation review, and no application code, migration, API, permission or frontend behavior is changed by this document. No tests, CI, database migration, browser UAT or production verification are claimed.
