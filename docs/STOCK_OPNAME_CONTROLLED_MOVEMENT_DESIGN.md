# Stock Opname — Technical Design (Controlled Movement)

Status: quantity schema/model foundation, scoped read API, and draft creation API implemented on the feature branch; cutoff/count lifecycle, costing, workflow integration, frontend and runtime verification remain pending.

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
- At count submission, acquire the warehouse lock before setting `counted_at` and reading post-cutoff ledger movements. This serializes the boundary against movement posting only if every stock-writing path follows the existing warehouse-lock convention.
- Reservations do not change on-hand and must not be added to the on-hand movement sum. Reservation quantity is displayed separately as context.
- Transfers are accounted for by ledger movements in the relevant warehouse/dimension. In-transit is not counted as on-hand at either warehouse.
- A stock dimension created after cutoff has a zero cutoff baseline; its post-cutoff ledger movements are still included if it is in the count scope.
- Do not adjust the live balance during count or reconciliation.

### 2.1 Stock-writer audit on current main

The following source paths were inspected:
- Manual adjustment: `InventoryController::adjust()` locks the warehouse row before dimension/balance work.
- Goods Receipt posting: `GoodsReceiptController` is a stock writer and uses the warehouse row lock in its posting transaction.
- Delivery Order posting: `DeliveryOrderController` locks the warehouse row before stock consumption and ledger creation.
- Transfer dispatch: `StockTransferController::dispatch()` locks the source warehouse before reducing on-hand and appending ledger.
- Transfer receipt: `StockTransferController::receive()` locks destination and source warehouse rows before receipt; current code acquires destination then source, unlike transfer creation which sorts warehouse IDs. This existing lock-order difference requires a concurrency/deadlock review before enabling opname against both ends of an active transfer.

This is a static source audit, not a concurrency proof. Before implementing cutoff capture/count submission, add MariaDB multi-connection tests that race each stock writer against opname boundary capture and count submission. Re-check any newly added stock writer.

Reservation creation/release changes reserved quantity, not on-hand. It must still be surfaced as a separate count context and protected from posting a variance that would violate eligible-stock/reservation rules.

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

Implemented additive migration `2026_12_15_100000_create_stock_opname_tables.php` and Eloquent models `StockOpname` / `StockOpnameItem`. The migration stores quantity snapshots only; it deliberately does not add valuation columns or workflow foreign keys. It uses branch/warehouse/stock-dimension references, RESTRICT audit-user deletes, explicit compact index names, and separate initial/recount actor fields. Draft creation now allocates the final document number inside the same transaction using `DocumentNumberService::next('stock_opname', branch_id, now())`; an active branch-specific sequence (or the service's configured global fallback) and exactly one financial year are required. Missing configuration is returned as a validation failure and rolls back the draft.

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

Repository currently has generic `inventory.stock.view` and `inventory.stock.manage` permissions; no dedicated opname/recount/approval permissions were found in the inspected permission seeder. Reuse of `inventory.stock.manage` for count, approve and post would collapse segregation of duties. Before implementing workflow, define dedicated permissions or configure the shared approval engine with an explicit approver route. Do not infer approver roles from role names.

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

Approved policy baseline:
- Every non-zero variance requires a recount; no quantity or monetary tolerance is applied in the initial release.
- Recount must be performed by a different user from the first counter.
- Initial count remains blind: do not return cutoff balance, movement delta, expected quantity or variance before count submission.
- Reconciliation details become visible only to authorized reviewers after submission.
- Recount quantity, counter, timestamp and reason are retained separately from the initial count; neither result is overwritten.
- After recount, the reconciled result proceeds to mandatory approval for every opname.
- Full and cycle count scopes must both enforce the same recount and approval controls.
- Batch products count by batch/location dimension. Serial products require serial-by-serial verification and quantity exactly one per serial. Existing Inventory adjustment flow currently blocks serial-tracked adjustments; serial opname posting must remain blocked until serial lifecycle/status transition and location reassignment semantics are explicitly implemented.


- Count entry must not return cutoff balance, movement delta, expected quantity or variance to the counter before count submission.
- After submission, reconciliation details become visible only to roles with the appropriate review permission.
- Recount must be performed by a different user from the first count where segregation-of-duties is enabled.
- Recount threshold/tolerance must be configuration-backed; do not hardcode currency/quantity thresholds without an approved policy.
- Batch products count by batch/location dimension. Serial products require serial-by-serial verification and quantity exactly one per serial. Existing Inventory adjustment flow currently blocks serial-tracked adjustments; serial opname posting must remain blocked until serial lifecycle/status transition and location reassignment semantics are explicitly implemented.

## 8. Frontend integration findings

The current `InventoryWorkspace` route map does not include `/inventory/stock-opname`; it falls through to the unsupported-route state. The UI implementation therefore requires an explicit route registration and a dedicated Stock Opname feature/page rather than merely adding a title to the shared route map.

The UI guide requires list filters, pagination, loading/empty/no-result/error states, server-owned statuses, permission-gated actions, field-level validation, double-submit prevention and responsive behavior.

## 9. Required verification

Feature tests:
- blind count response omits system quantity before submit;
- cutoff baseline and post-cutoff movement reconciliation;
- movement posted before/after count boundary;
- backdated occurred_at does not alter posted_at ordering;
- every existing writer is serialized by the same warehouse lock;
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

## 10. Explicit implementation gates

Before migration/API implementation:
1. Complete MariaDB race/deadlock proof for all stock writers, especially transfer receipt lock ordering.
2. Confirm document numbering convention and permission naming in repository.
3. Decide recount threshold and who can approve; use configuration/workflow rather than invented constants.
4. Confirm cycle-count scope semantics (location, product, batch/serial).
5. Confirm serial status/location transitions and costing integration for variance postings.
6. Review proposed FK/index schema against MariaDB 10.11 and existing migration conventions.

Until these gates are closed, this file is a design baseline, not evidence of implemented or accepted functionality.


## 11. Follow-up source audit — shared workflow and numbering (2026-12-15)

This section supersedes the earlier statement in section 5 that the repository only has generic inventory permissions and no reusable approval engine. The audit was expanded against the current `main` source at commit `940074f6fbe8115f15e5e0271375580f1200935f5dd681c212039dd83ead05b4`.

### 11.1 Shared approval workflow exists, but Stock Opname integration is not complete

Verified in source:
- `WorkflowController` exposes workflow definition/version creation and publication, approval request submission/resubmission, approver inbox, approve, reject and request-changes actions.
- Workflow routing supports role/user approvers, branch/currency/amount conditions, serial/parallel steps, immutable resolved approver snapshots and self-approval prevention.
- Generic approval submission accepts non-order document types only when the caller supplies a 64-character SHA-256 document hash. Existing source adapters and source-hash locking/verification are explicitly implemented for Sales Order, Purchase Order and Purchase Request; arbitrary document types use the supplied hash and do not automatically lock/re-read a Stock Opname source.
- The workflow submission contract requires `document_type`, `document_id`, `branch_id`, `amount`, `currency_id` and `document_hash` for an unsupported source adapter. Therefore Stock Opname must integrate through a dedicated source adapter or a server-owned orchestration service that locks the opname, derives branch/amount/currency (where applicable), computes the canonical hash, submits the request and persists its approval-request linkage atomically. Do not accept a client-provided hash as authoritative.
- The existing workflow controller changes Sales/Purchase source status as part of its built-in source adapters. A generic Stock Opname request will not automatically update opname status or enforce the opname lifecycle. Approval decision callbacks/events must be consumed by an explicit Stock Opname integration; approval alone must never post inventory.
- Existing generic permissions are `workflow.definitions.view/manage`, `workflow.requests.submit/inbox/decide`. Inventory permissions must remain separate from workflow administration. A dedicated permission matrix for create/count/recount/review/submit/post/close/cancel still requires approval; do not grant approval/post capability merely because a user can manage stock.

Implementation consequence: reuse the shared workflow engine, but add Stock Opname-specific source locking/hash verification, status synchronization, approval request linkage, decision handling and post authorization. Verify outbox/worker delivery semantics before relying on asynchronous events for a synchronous posting gate; posting must re-read and lock the authoritative approval request in its own transaction.

### 11.2 Document numbering integration

Verified in source:
- `DocumentNumberService::next(documentType, branchId, date)` requires an active caller transaction, resolves exactly one financial year containing the document date, selects an active branch-specific sequence with global fallback, locks the sequence row, increments its counter and formats prefix/period/padded counter.
- Sequence reset policy must be `year`; supported period formats are `year`, `month` and `none`.
- Existing Sales Order and Purchase Order consumers use this service inside creation transactions. Missing configuration currently has a legacy fallback in those consumers; Stock Opname must not silently copy that fallback without an approved operational numbering policy.

Implementation consequence: use a dedicated document type (proposed `stock_opname`) only after the corresponding active sequence is configured for each required financial year and branch/global scope. Allocate the number in the same transaction that creates the draft. Define behavior for a missing financial year/sequence as a deployment/configuration error rather than inventing a fallback. The branch/global uniqueness policy and prefix remain subject to the master decision register.

### 11.3 Inventory ledger and balance facts

Verified in source:
- `StockLedger` contains `posted_at`, `qty_in`, `qty_out`, `quantity_delta`, `unit_cost`, `total_cost`, source identifiers and transaction metadata; Eloquent model hooks reject update and delete.
- `StockBalance::available_quantity` subtracts quarantine, damaged and reserved quantities from on-hand. In-transit is represented separately and is not part of on-hand availability.
- `StockDimension` includes warehouse, product, variant, location, batch and serial dimensions.

These model facts confirm the field names and dimension shape, but do not prove the required database indexes, ledger query plan, all writer lock ordering or MariaDB race behavior. Those remain mandatory schema and runtime checks before enabling cutoff/count submission.

### 11.4 Revised open gates

1. Add a Stock Opname source adapter/integration for the shared approval engine, including authoritative source hash and decision-to-status synchronization; never trust client-supplied approval amount/hash.
2. Confirm workflow document type, currency/amount semantics for a non-monetary stock count, and published routing configuration. If the shared workflow's amount routing is not meaningful for Stock Opname, use a documented neutral routing contract or extend the engine explicitly; do not invent a monetary value.
3. Confirm dedicated Inventory permission codes and role assignments for count, recount, review, submit, approve (through workflow), post and close/cancel.
4. Confirm active `stock_opname` document sequences per branch/financial year and approved missing-sequence behavior.
5. Complete MariaDB race/deadlock proof for each stock writer against cutoff capture and count submission, especially transfer receipt's destination/source lock order.
6. Confirm full/cycle scope selection and recount threshold/segregation policy.
7. Resolve serial stock lifecycle/location reassignment and costing/valuation policy before allowing serial or valuation-sensitive variance posting.

This audit is static source inspection only. No Stock Opname migration, controller, route, frontend page, feature test or MariaDB concurrency test has been added or executed by this update.


## 12. Follow-up audit — inventory posting and database contract (2026-12-15)

### 12.1 Existing adjustment is not a valid Stock Opname posting adapter

The current `InventoryController::adjust` implementation:
- Authorizes `inventory.stock.manage`, locks the warehouse row, then locks the Product row and the relevant StockBalance row.
- Rejects serial-tracked products because serial lifecycle policy is not complete.
- For outbound adjustment, atomically decrements on-hand only when `on_hand - qty_quarantine - qty_damaged >= reserved_quantity + quantity`; inbound adjustment increments on-hand.
- Appends immutable ledger movements with `movement_type=adjustment_in|adjustment_out`, `source_type=manual_adjustment`, a UUID event/transaction key and server `posted_at`.
- Does not set `unit_cost` or `total_cost` on the adjustment ledger row. Thus the existing endpoint does not establish a valuation/costing policy for opname variance posting.

Implementation consequence: do not call this endpoint internally or copy it unchanged for Stock Opname. A dedicated posting service must reuse the same warehouse/balance locking and eligible-on-hand invariant, but costing treatment must be explicitly defined before creating ledger entries. Do not derive a unit cost of zero or silently omit accounting valuation effects.

### 12.2 Verified dimension and balance schema details

The current migration history establishes:
- `stock_dimensions` is the canonical grain with branch, warehouse, product, optional variant, location, batch and serial; `canonical_key` is unique.
- `stock_balances` is keyed to `stock_dimension_id` and stores on-hand, in-transit, reserved, quarantine and damaged quantities. The available quantity is on-hand less quarantine, damaged and reserved; in-transit is separate.
- `stock_ledger` stores event/transaction UUID, branch, stock dimension, qty_in/qty_out, quantity_delta, optional unit_cost/total_cost, source identifiers, occurred_at, transaction_date and posted_at.
- FK delete behavior in these inventory tables is generally RESTRICT; explicit index names are used in later migrations to control identifier lengths.

Schema consequence: an opname item should reference the canonical stock dimension and preserve immutable dimension/product labels or equivalent audit snapshots if master data can change. The proposed movement snapshot table remains optional; query/index design must be measured against the real ledger volume before adding it.

### 12.3 Numbering is implementable but configuration is external

The exact `DocumentNumberService::next` contract was verified: it requires an active outer transaction; exactly one FinancialYear must contain the document date; it selects an active sequence for the document type and financial year, prefers a branch-specific sequence and falls back to global; it locks the sequence row; and it accepts only `reset_policy=year` with period format `year|month|none`. Missing sequence or ambiguous financial year throws rather than falling back.

This means the Stock Opname draft-creation service can allocate `stock_opname` inside its creation transaction once Operations configures the sequence. The implementation should fail closed if the financial year/sequence is missing. No prefix or branch/global uniqueness policy is inferred here.

### 12.4 Transfer receipt lock order and concurrency evidence

Static inspection of `StockTransferController::receive` shows it locks the transfer row, then destination warehouse, then source warehouse, and then processes source/destination dimensions and balances. Dispatch locks the transfer row then source warehouse. A prior development-registry entry describes an endpoint-level MariaDB test for concurrent duplicate receipt, but that test alone does not prove deadlock freedom when receipt races with opname cutoff/count submission or another cross-warehouse operation.

Before enabling opname cutoff, add MariaDB multi-process tests using actual controller/service transactions for:
- receipt vs cutoff/count submission on source and destination warehouses;
- dispatch vs cutoff/count submission on source warehouse;
- two transfers with opposite source/destination pairs, to expose lock-order cycles;
- goods receipt, delivery posting and manual adjustment vs cutoff/count submission;
- reservation create/release vs count/post (reserved quantity is not an on-hand ledger movement, but it constrains eligible stock).

Do not claim the warehouse mutex is globally deadlock-safe until these tests pass on MariaDB 10.11. If necessary, standardize all multi-warehouse commands on ascending warehouse ID lock order in a separate reviewed change before Stock Opname depends on that guarantee.

### 12.6 Draft creation and count scope implementation

- `POST /api/v1/inventory/stock-opnames` creates only a `draft`; it does not capture cutoff, lock stock balances, accept counts, or post ledger movements.
- Full Count scope is server-derived from all active stock-item `stock_dimensions` in the selected warehouse. The client cannot provide or narrow the dimension list.
- Cycle Count requires explicit unique `dimension_ids`; every selected dimension must belong to the selected warehouse and reference an active stock item.
- Both modes require warehouse access, `inventory.stock.manage`, and an active warehouse and branch. The route uses the existing idempotency middleware.
- Document number allocation uses the existing `DocumentNumberService` in the draft transaction. Missing active sequence / unambiguous financial-year configuration fails closed; the draft and sequence increment roll back together.
- Initial `cutoff_on_hand` remains zero as a placeholder until the separate start/cutoff operation snapshots the locked balances. Do not expose this placeholder as an actual stock quantity in the UI.


## 12.7 Start operation and cutoff snapshot implementation

- `POST /api/v1/inventory/stock-opnames/{stockOpname}/start` is permission-protected by `inventory.stock.manage`, checks warehouse access, and uses the existing idempotency middleware.
- The operation locks the opname row, then the warehouse row. The warehouse row is the serialization boundary also used by the manual inventory adjustment path.
- After acquiring the warehouse lock, the server captures `cutoff_at` and copies `stock_balances.on_hand` into each scoped `stock_opname_items.cutoff_on_hand` by `stock_dimension_id`. A dimension with no balance row is snapshotted as zero.
- Matching balance rows are selected with `FOR UPDATE`; snapshot and transition to `counting` occur in one transaction. Only a `draft` can start; an empty opname is rejected.
- This implementation does not yet calculate post-cutoff movements, expose count-entry APIs, or prove that every inventory writer consistently locks the warehouse. All goods receipt, delivery, transfer, reservation and adjustment paths still require a lock-order audit and MariaDB concurrency verification before relying on this cutoff contract in production.
- The cutoff timestamp is application-generated after the warehouse lock is acquired. The next stage must reconcile ledger rows using the immutable `posted_at` boundary, not `occurred_at` or `transaction_date`.
- The initial zero `cutoff_on_hand` placeholder is replaced by the snapshot during start. Do not start the operation twice; non-draft status rejects repeated starts.
## 12.5 Current implementation boundary

Approved operational rules now include independent recount for every non-zero variance, mandatory approval before posting, and separation of approval from posting. Remaining blockers are DEC-001 costing method/effective-dated policy, exact workflow source adapter/routing semantics, and serial lifecycle/status/location transition rules. Quantity-only schema and read/count APIs may be implemented, but valuation-dependent posting and serial-tracked posting must remain disabled.

Feature tests now cover schema fields, warehouse-scoped reads, and draft request scope validation (`StockOpnameSchemaTest`, `StockOpnameReadApiTest`, `StockOpnameDraftApiTest`). These tests have not yet been executed; migration, MariaDB compatibility and application behavior remain unverified.


## 12.8 Blind count submission and controlled-movement reconciliation

- Added `POST /api/v1/inventory/stock-opnames/{stockOpname}/counts`, protected by `inventory.stock.manage` and the existing idempotency middleware.
- The endpoint accepts the complete set of opname item IDs and counted quantities in one request. Partial submissions, duplicate item IDs, foreign item IDs, resubmission, negative values and values beyond six fractional digits are rejected.
- While status is `counting`, detail and start responses hide cutoff on-hand, counted values, movement delta, expected quantity and variance fields. The initial count is not exposed through the blind-count read response.
- Submission locks the opname and then its warehouse, matching the existing start-operation order. It captures one server timestamp after the warehouse lock and uses only ledger rows where `cutoff_at < posted_at <= counted_at`, scoped by warehouse and stock dimension.
- Reconciliation formula: `expected_at_count = cutoff_on_hand + SUM(qty_in - qty_out)`; `variance_quantity = counted_quantity - expected_at_count`. Fixed-point arithmetic is delegated to the database; PHP floating-point arithmetic is not used.
- The initial count actor and timestamp are stored once and cannot be overwritten. Any non-zero variance moves the item and header to `recount_required`; all-zero variance moves the header to `pending_approval`. This endpoint does not implement recount, approval, posting, valuation or journal integration.
- Added feature-test cases for blind-field suppression, movement reconciliation, non-zero variance routing, zero-variance routing, immutable initial count and item-scope validation. Tests are authored but have not been executed.
- Important concurrency limitation remains: locking the warehouse in Stock Opname does not prove that every inventory writer uses the same warehouse mutex and compatible lock order. Existing receipt, delivery, transfer, reservation and adjustment paths still need a complete audit and MariaDB 10.11 concurrent-process verification. Do not treat cutoff/reconciliation as production-safe until that evidence exists.
- DEC-001 costing policy, workflow source adapter/routing and serial lifecycle remain blockers for valuation-dependent posting, workflow approval activation and serial-tracked posting.

- Ledger movement deltas are aggregated in one grouped query for the complete opname dimension scope, rather than issuing one aggregate query per item. Per-item fixed-point updates remain inside the same transaction.


## 12.9 Independent recount implementation

- Added `POST /api/v1/inventory/stock-opnames/{stockOpname}/recounts`, protected by `inventory.stock.manage` and idempotency middleware.
- The endpoint is available only when the header is `recount_required`. The submitted item set must exactly match every item whose current variance is non-zero; partial, duplicate and unrelated item submissions are rejected.
- Every recount requires a quantity and a non-empty reason. The recount actor must differ from the original counter for every affected item. A recount cannot overwrite a prior recount.
- Initial `counted_quantity`, `counted_by` and `counted_at` remain unchanged. Recount quantity, actor, timestamp and reason are persisted separately. The final variance is recalculated against the previously reconciled `expected_at_count`.
- Once all required independent recounts are submitted, the header transitions to `pending_approval`, even if a variance remains. Approval must review the final recount quantity and variance; recount does not post inventory or imply acceptance of the variance.
- Added feature tests for independent actor enforcement, immutable initial count, final variance recalculation, mandatory reason and complete recount scope. Tests are authored but not executed.
- This stage does not implement approval workflow integration, posting, costing, journal entries or serial-tracked posting. DEC-001 and workflow source adapter/routing remain unresolved.


## 12.10 Multi-warehouse lock-order correction (2026-12-15)

Static audit confirmed that Stock Transfer receipt previously locked the destination warehouse before the source warehouse. Two receipts for opposite-direction transfers could therefore acquire the same warehouse mutexes in opposite orders. The receipt operation now selects both warehouse rows with `ORDER BY id FOR UPDATE`, then resolves source and destination from the locked set. This establishes one deterministic warehouse-lock order for this multi-warehouse command.

The existing single-warehouse stock writers inspected in this stage acquire the warehouse mutex before balance mutation: manual adjustment, Goods Receipt, Delivery Order posting, reservation creation and reservation release. Stock Transfer dispatch acquires only its source warehouse mutex. This is a source-level audit, not proof that every inventory writer in the repository or every future writer follows the convention.

Verification limitation: a MariaDB multi-process regression test for two opposing transfer receipts has now been authored. It dispatches A→B and B→A transfers, starts independent receipt workers behind a barrier, and asserts both receipts complete with balanced stock, ledger, transfer-leg and outbox records. The test has not been executed. Stock Opname-vs-movement concurrency cases also remain pending. Do not claim deadlock freedom or production readiness until these tests pass on MariaDB 10.11.


## 12.11 Opposing transfer receipt concurrency regression

Added `MariaDbStockTransferConcurrencyTest::test_opposing_transfer_receipts_complete_with_deterministic_warehouse_lock_order`, assigned to the `mariadb-concurrency` PHPUnit group. The test prepares stock in two warehouses, dispatches transfers in both directions, then starts two independent PHP application workers concurrently to receive them. It asserts both receipts complete and the final on-hand/in-transit quantities, stock ledger rows, transfer legs and outbox messages reconcile. The test is authored only; it has not been run in this environment. This test does not cover Stock Opname cutoff racing with stock movements.
