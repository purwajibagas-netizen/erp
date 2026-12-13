# CHG-ERP-007 — Accounting Core Build Specification and Verification Gates

- Date: 2026-12-14
- Status: PROPOSED IMPLEMENTATION SPECIFICATION — approval required before code/schema work
- Baseline: repository `main` at `dae1e33fb8efad169ef83e15a8a52e5830bd3b8871f53ed5c75e5948160d378f`
- Related: CHG-ERP-003, CHG-ERP-004, CHG-ERP-005, CHG-ERP-006
- Purpose: turn the Accounting Core technical contract into an implementable sequence, data responsibilities, transaction boundaries and verification gates without deciding unresolved accounting policies.

## 1. Scope and non-goals

### In scope for the first Accounting Core release
1. Chart of Accounts master.
2. Manual journal draft, validation and posting.
3. Durable source/effect identity infrastructure, even before operational source integrations.
4. Financial-period posting guard and controlled close/reopen foundation.
5. Journal reversal as a new immutable accounting event.
6. General Ledger and Trial Balance read APIs.
7. Audit trail and source/correlation traceability.

### Explicitly out of scope until separately approved
- Automatic journal mappings for Goods Receipt, Purchase Invoice, Sales Invoice, Supplier Payment, Customer Receipt, returns or stock valuation.
- AP/AR open-item and settlement behavior.
- Tax calculation, tax reporting and tax account mappings.
- FX gain/loss policy and revaluation.
- Inventory valuation method or valuation layer (DEC-001).
- Final COA account codes, hierarchy depth, report grouping and account taxonomy.
- Base currency selection (DEC-002), rounding/precision policy and journal numbering policy.
- Approval thresholds/approvers (DEC-009).

Manual journals are not a substitute for operational subledger integration. They establish the ledger core only.

## 2. Proposed bounded domain model

The following are logical responsibilities, not approved physical table names or final column types.

| Logical record | Responsibility | Key invariants |
|---|---|---|
| Account | COA account identity, classification and posting eligibility | Account code unique in approved scope; inactive/header accounts cannot receive new postings; historical references remain valid |
| Journal | Journal document, date, period, status, scope, currency context and totals | Draft mutable under permission; posted immutable; posting result traceable |
| Journal Line | Account, dimensions, debit/credit and optional foreign-currency values | One-sided line amount; valid posting account; journal totals balance |
| Posting Source Link | Identifies source event and accounting purpose/version | Unique durable source-effect identity; cannot be rewritten after posting |
| Journal Reversal Link | Connects reversal journal to original journal | One permitted reversal effect per original/policy scope; reversal itself is posted through normal boundary |
| Period Close Record | Records close/reopen action, actor, timestamp and reason | Explicit authorized action; history retained; no silent status flip |
| Accounting Audit Entry | Captures sensitive accounting action and correlation | Actor/action/entity/time/reason/correlation are queryable |
| Posting Outbox Event | Announces committed accounting result to consumers | Written in same transaction as journal; consumer tolerates redelivery |

Do not create all records mechanically from this table without reconciling existing audit, outbox, organization and financial-period schemas. Reuse existing infrastructure where its contract is proven.

## 3. State and command contract

### Journal lifecycle
- Draft: may be created/edited by authorized user; not in GL.
- Posted: immutable and included in GL/TB.
- Reversed: derived/read state only if needed; original remains posted and unchanged, linked to a separate reversal journal.
- Cancelled draft: optional terminal state only if product requirements need it; never delete a posted journal.

Commands:
- CreateDraft
- UpdateDraft
- ValidateDraft
- PostJournal
- ReversePostedJournal

All commands must validate company/branch scope and permissions server-side. Do not expose generic PATCH/DELETE behavior that can mutate posted journal content.

### Posting transaction
The posting service owns one database transaction and performs, in order:
1. Acquire/validate durable posting-effect identity.
2. Lock/read the journal draft and relevant account/period records as required.
3. Validate journal status, line count, account eligibility, branch/dimensions and currency context.
4. Validate period covers posting date and remains open under the chosen close/post lock protocol.
5. Validate debit/credit equality using approved precision/rounding rules.
6. Allocate document number using DocumentNumberService only after journal numbering policy is approved and sequence is configured.
7. Persist posted state, lines/totals, source link, audit record and outbox event atomically.
8. Commit and return stable journal identity/number.

The precise order of number allocation versus final validation may be adjusted to avoid consuming numbers on rejected requests; allocation must remain inside the same transaction so a rollback restores the counter. A failed transaction must not leave a posted journal, source link, audit posting event or outbox event partially committed.

### Period close/post race
A period status read without locking is insufficient. Design must choose one common serialization strategy:
- lock the FinancialPeriod row for both posting and close; or
- lock a dedicated period-control row used by both paths.

Both commands must acquire locks in a consistent order to avoid deadlocks. The final choice must be proven on MariaDB 10.11 with two-connection race tests. Do not implement close by directly changing `status` through a generic master-data endpoint.

## 4. Source/effect identity contract

The database must enforce uniqueness for the accounting effect, not merely the HTTP request.

Logical identity components to approve:
- source domain/type;
- source document identifier;
- source event/lifecycle identifier;
- accounting purpose (e.g. original, tax, settlement, reversal — examples only);
- mapping/effect version where a legitimate new accounting treatment may be introduced.

Requirements:
- Unique constraint is the final concurrency authority.
- Same identity + same canonical payload returns the original journal result.
- Same identity + different canonical payload is a conflict and must not overwrite the original.
- Different legitimate effects from one source document require different explicit purpose/event identities.
- HTTP Idempotency-Key remains useful for request replay but is not the permanent ledger uniqueness key.
- Outbox event consumers must deduplicate by stable event ID or consumer-specific unique receipt key.

Canonical payload hashing, identity column lengths, nullability and index design must be reviewed against MariaDB limits and repository conventions before migration.

## 5. COA configuration and unresolved taxonomy

COA implementation may proceed only after approval of:
- account type/classification taxonomy and normal balance;
- code format, uniqueness scope and hierarchy rules;
- posting-enabled versus grouping-only behavior;
- control-account types and restrictions;
- branch/company dimension behavior;
- effective dating/deactivation policy;
- report classification required for P&L, Balance Sheet and Cash Flow.

The API must reject postings to inactive, non-posting or otherwise restricted accounts. Account deactivation must not break historical journal rendering or reports.

Do not seed speculative account codes or mappings. A development fixture may use clearly labeled synthetic accounts only in tests, never as a production COA policy.

## 6. Currency and amount handling

- Base currency is read from the approved company profile setting; never hard-code IDR.
- Posted journal base-currency debit and credit totals must balance.
- Foreign-currency values and historical rate context are retained where the source transaction is foreign-currency denominated.
- Do not fetch a current exchange rate during replay or rewrite historical journal values.
- Amount precision, rounding mode, residual tolerance and rate precision remain blocked by DEC-002/DEC-003 and explicit accounting approval.
- Until approved, do not create final monetary column precision or silently round input values in application code.

## 7. API surface proposal

Route names are illustrative and must follow existing API v1 naming, permission and response conventions after route-level review.

| Capability | Proposed operation | Notes |
|---|---|---|
| COA | list/show/create/update/deactivate accounts | No hard delete where historical references exist |
| Journal | list/show/create draft/update draft | Draft-only mutation |
| Validation | validate draft | Returns actionable validation errors; does not post |
| Posting | post draft | Centralized service; idempotent durable source/effect key |
| Reversal | reverse posted journal | Reason required; period policy applies |
| GL | account ledger query | Date/period, branch and approved dimensions |
| Trial Balance | as-of or period query | Debits/credits and balances; aggregation scope explicit |
| Period | close/reopen commands | Separate permission, reason, audit and concurrency control |

The API must use existing request correlation and error envelope conventions. Exact paths, permission identifiers and payload schema must be confirmed against the repository before implementation.

## 8. Implementation slices and exit gates

### Slice A — COA
Deliverable: schema/model/service/API/permissions and tests.
Exit gate:
- uniqueness and hierarchy constraints;
- valid account classification;
- posting eligibility enforced server-side;
- branch/company scope enforced;
- historical references survive deactivation;
- authorization tests.

### Slice B — Manual Journal Draft
Deliverable: journal and line draft operations; no GL impact before posting.
Exit gate:
- empty journal, invalid account, invalid amount and malformed line rejected;
- draft edits authorized and scoped;
- posted journal cannot be edited/deleted;
- no account mapping assumptions.

### Slice C — Posting Boundary + Period Guard
Deliverable: centralized post command, source-effect uniqueness, numbering integration after approval, audit and outbox.
Exit gate:
- balanced journal only;
- duplicate replay same result;
- conflicting payload rejected;
- concurrent duplicate attempts create one posted journal;
- period close/post race yields one serializable outcome;
- rollback leaves no partial journal/source/audit/outbox state;
- MariaDB 10.11 concurrency evidence.

### Slice D — Reversal
Deliverable: reversal command and original/reversal linkage.
Exit gate:
- original journal unchanged;
- reversal balanced and traceable;
- duplicate reversal rejected/replayed deterministically;
- reversal period policy enforced;
- authorization and reason audited.

### Slice E — GL and Trial Balance
Deliverable: read-only ledger and trial balance queries.
Exit gate:
- GL lines drill through to journal/source;
- TB debit/credit totals reconcile to GL for identical scope/cut-off;
- branch/dimension filters are enforced;
- pagination and query plans tested with representative data.

### Slice F — First operational integration
Do not start until an individual source-event contract and accounting treatment is approved. Each event requires:
- trigger and source state preconditions;
- evidence/source fields;
- approved debit/credit mapping and amount calculation;
- tax/currency treatment;
- atomicity or outbox delivery model;
- reversal/correction treatment;
- idempotency identity;
- integration and reconciliation tests.

Goods Receipt must not be assigned a liability or inventory valuation journal by assumption.

## 9. Verification matrix

| Risk | Required test |
|---|---|
| Unbalanced journal | API/service rejects before posting |
| Duplicate source effect | Same identity returns same result |
| Conflicting payload | Same identity with different canonical payload returns conflict |
| Concurrent duplicate | Two independent MariaDB connections create at most one journal |
| Close/post race | Two independent transactions cannot post into a period after close wins |
| Number collision | Concurrent journal numbers remain unique within approved sequence scope |
| Rollback | Journal, source link, audit and outbox all roll back together |
| Outbox redelivery | Consumer processes same event once logically |
| Immutability | Posted header/lines reject update/delete paths |
| Scope | Cross-branch unauthorized reads/writes rejected |
| Reversal | Original immutable; reversal unique, balanced and period-valid |
| Reconciliation | TB equals GL for same filters and cut-off |

SQLite tests are useful for fast feedback but do not replace MariaDB 10.11 concurrency/locking verification.

## 10. Approval checklist / blockers

No application implementation should begin until the following approvals are recorded:
- [ ] CHG-ERP-004 technical contract approved.
- [ ] COA taxonomy/code/hierarchy/control-account policy approved.
- [ ] DEC-002 base currency approved.
- [ ] Amount precision, rounding and FX-rate precision approved.
- [ ] Journal numbering/document date/branch scope policy approved.
- [ ] Period close/reopen authority, locking and cut-off policy approved.
- [ ] Reversal period policy approved.
- [ ] Relevant DEC-003 tax policies approved for any tax-bearing journal.
- [ ] DEC-009 approval policy approved where workflow is required.
- [ ] Exact permission and audit conventions confirmed.
- [ ] MariaDB 10.11 concurrency test environment available.

DEC-001 remains a blocker for inventory valuation integration, not necessarily for manual journals/COA/GL foundations. DEC-004 is a blocker for three-way match automation, not for the manual journal core.

## 11. Verification boundary

This document is a proposed build specification. It does not claim that the repository already implements these capabilities. It does not create or authorize migrations, APIs, permissions, UI or posting behavior. No tests, CI, migration, concurrency run, browser UAT or production verification were performed for this documentation change.
