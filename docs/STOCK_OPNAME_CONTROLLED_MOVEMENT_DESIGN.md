# Stock Opname — Technical Design (Controlled Movement)

Status: implementation baseline; subject to schema/API review and test verification.

## 1. Source-of-truth constraints

This design follows the ERP master document:
- Inventory flow includes receipt, issue, reservation, adjustment, opname, transfer, batch/serial trace, valuation and reorder.
- `stock_ledger` is immutable after posting; corrections use new reversal/adjustment transactions.
- `stock_balances` is a materialized balance rebuildable from the ledger and reservation events.
- Reservations do not reduce on-hand. Available quantity excludes active reservations, quarantine, damaged and in-transit stock as applicable.
- Negative stock is prohibited; critical operations use database transactions, `SELECT ... FOR UPDATE`, validation and atomic commit.
- Batch/serial tracking follows product tracking policy; serial quantity is one unit per serial.
- The master document requires lifecycle/status transition matrices, idempotency/concurrency tests, MariaDB migration tests and schema review before migrations.

The UI/UX guide requires dedicated list/detail/complex-transaction pages, backend-owned status and permissions, loading/empty/error states, server-side validation and responsive layouts.

## 2. Controlled-movement policy

A Stock Opname has an immutable cutoff timestamp and warehouse scope. Stock movements remain enabled after cutoff. A count line records the physical quantity and server-side `counted_at`.

For each counted stock dimension:

`expected_at_count = cutoff_on_hand + SUM(posted ledger qty_in - qty_out where cutoff_at < posted_at <= counted_at)`

`variance = counted_quantity - expected_at_count`

Important:
- Use `posted_at` as the ordering boundary, not user-supplied `occurred_at` or `transaction_date`; those fields may be backdated and are not a reliable commit-order cursor.
- Cutoff baseline must be captured transactionally while locking the warehouse row, using the same warehouse lock convention as stock movement services.
- At count submission, acquire the warehouse lock before setting `counted_at` and reading post-cutoff ledger movements. This serializes the boundary against movement posting only if every stock-writing path follows the existing warehouse-lock convention. Audit every writer before enabling the feature.
- Reservations do not change on-hand and must not be added to the on-hand movement sum. Reservation quantity is displayed separately as context.
- Transfers are accounted for by ledger movements in the relevant warehouse/dimension. In-transit is not counted as on-hand at either warehouse.
- A stock dimension created after cutoff has a zero cutoff baseline; its post-cutoff ledger movements are still included if it is in the count scope.
- Do not adjust the live balance during count or reconciliation.

## 3. Proposed document lifecycle

Backend state machine (frontend must consume server status):
- `draft`: scope can be edited; no baseline captured.
- `counting`: submitted scope and cutoff are immutable; count entry is open.
- `recount_required`: at least one line is flagged by policy; recount is open for those lines.
- `pending_approval`: all required counts/recounts are complete; variance is awaiting approval.
- `approved`: approver accepted the reconciled result.
- `posted`: adjustment ledger entries committed atomically.
- `closed`: final, read-only.
- `cancelled`: permitted only before posting; reason required.

Transitions:
- draft -> counting (start/capture cutoff)
- counting -> recount_required OR pending_approval (complete counts)
- recount_required -> recount_required OR pending_approval (submit recount)
- pending_approval -> approved (approve) OR counting (return for recount, reason required)
- approved -> posted (post once)
- posted -> closed
- draft/counting/recount_required/pending_approval -> cancelled subject to permission and policy; posted cannot be cancelled or edited.

No status transition is permitted solely by changing a client-supplied status field.

## 4. Proposed schema (new tables; no alteration of stock ledger contract)

### stock_opnames
- id, opname_no (unique), branch_id, warehouse_id
- count_mode (`full` or `cycle`)
- status
- cutoff_at, started_at, completed_at, approved_at, posted_at, closed_at
- created_by, approved_by, posted_by, closed_by
- reason/notes, cancellation_reason
- idempotency key / posting UUID with unique constraint
- timestamps

### stock_opname_items
- id, stock_opname_id, stock_dimension_id
- cutoff_on_hand DECIMAL(20,6)
- counted_quantity DECIMAL(20,6), counted_at
- movement_delta_at_count DECIMAL(20,6)
- expected_at_count DECIMAL(20,6)
- variance_quantity DECIMAL(20,6)
- recount_quantity DECIMAL(20,6), recounted_at, recounted_by
- count status, variance reason
- unique (stock_opname_id, stock_dimension_id)
- timestamps

### stock_opname_movements (optional immutable snapshot/audit detail)
- opname item id, stock_ledger id, quantity_delta, posted_at
- unique (opname item id, stock_ledger id)
- only add if query/audit requirements justify retaining a per-movement snapshot; otherwise derive movement delta from immutable ledger with indexed range query.

Schema review must confirm document numbering conventions, branch scope, user FK delete actions, index names/length limits, nullable rules and whether item-level movement snapshots are necessary before writing migrations.

## 5. API contract proposal

All endpoints under authenticated `/api/v1/inventory/stock-opnames`, with warehouse visibility checks and idempotency middleware on state-changing requests:
- GET list/detail; filters warehouse, status, date and search.
- POST create draft with warehouse, mode and explicit item/scope selectors.
- POST {opname}/start: lock warehouse; capture cutoff and baseline for selected dimensions; freeze scope.
- POST {opname}/items/{item}/count: blind count quantity and reason; server stamps counted_at and computes movement-adjusted expected quantity.
- POST {opname}/items/{item}/recount: independent recount; server stamps recounted_at.
- POST {opname}/complete: validate completeness and evaluate recount policy.
- POST {opname}/submit-approval; POST {opname}/approve; POST {opname}/return-for-recount.
- POST {opname}/post: lock warehouse and affected balances in deterministic dimension order; revalidate state; create one adjustment ledger row per non-zero variance; update balances; persist posting UUID atomically.
- POST {opname}/close; POST {opname}/cancel.

The exact route naming and whether approval uses the shared workflow engine must be reconciled with existing workflow conventions before implementation.

## 6. Posting invariants

- Never update/delete `stock_ledger`.
- Never directly overwrite a balance to the counted quantity. Apply approved variance as a new ledger movement and matching atomic balance increment/decrement.
- A negative variance must validate eligible on-hand after considering active reservations, quarantine and damaged quantities. If insufficient eligible stock, posting fails atomically and requires review; do not force negative stock.
- Post only non-zero variances. Zero variance lines remain in the audit document without a ledger row.
- One posting UUID per opname; unique constraint plus idempotency middleware prevents duplicate posting.
- All affected balances are locked in deterministic order; warehouse lock serializes against normal stock writers.
- Save source_type/source_id/source_line_id and source_reference linking every ledger movement to the opname header/item.
- Store count, cutoff, movement delta, expected, variance, user and timestamp snapshots for audit.
- A posted document cannot be edited, cancelled or reposted.

## 7. Blind count and recount

- Count entry must not return cutoff balance, movement delta, expected quantity or variance to the counter before count submission.
- After submission, reconciliation details become visible only to roles with the appropriate review permission.
- Recount must be performed by a different user from the first count where segregation-of-duties is enabled.
- Recount threshold/tolerance must be configuration-backed; do not hardcode currency/quantity thresholds without an approved policy.
- Batch products count by batch/location dimension. Serial products require serial-by-serial verification and quantity exactly one per serial. Existing Inventory adjustment flow currently blocks serial-tracked adjustments; serial opname posting must remain blocked until serial lifecycle/status transition and location reassignment semantics are explicitly implemented.

## 8. Required verification

Feature tests:
- blind count response omits system quantity before submit;
- cutoff baseline and post-cutoff movement reconciliation;
- movement posted before/after count boundary;
- backdated occurred_at does not alter posted_at ordering;
- movement from all existing writers is serialized by warehouse lock;
- reservations do not change on-hand reconciliation;
- full/cycle scope, new dimensions after cutoff and batch dimension behavior;
- recount and segregation-of-duties;
- approval permissions and status transition rejection;
- positive/negative/zero variance posting;
- reservation/quarantine/damaged constraints and negative-stock rejection;
- concurrent movement vs count submission and concurrent duplicate posting;
- transaction rollback on any failed line;
- duplicate Idempotency-Key / posting UUID;
- ledger immutability and balance-to-ledger reconciliation;
- serial-tracked posting rejected until serial lifecycle is supported.

CI acceptance: Laravel tests, MariaDB 10.11 migration/tests and concurrency tests, TypeScript checks, lint, production build, browser E2E and UAT. Passing SQLite alone is insufficient.

## 9. Explicit implementation gates

Before migration/API implementation:
1. Audit all stock ledger writers and prove they lock the same warehouse row.
2. Confirm document numbering convention and permission naming in repository.
3. Decide recount threshold and who can approve; use configuration/workflow rather than invented constants.
4. Confirm cycle-count scope semantics (location, product, batch/serial).
5. Confirm serial status/location transitions and costing integration for variance postings.
6. Review proposed FK/index schema against MariaDB 10.11 and existing migration conventions.

Until these gates are closed, this file is a design baseline, not evidence of implemented or accepted functionality.
