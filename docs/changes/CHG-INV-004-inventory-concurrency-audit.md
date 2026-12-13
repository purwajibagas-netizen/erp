# CHG-INV-004 — Inventory Concurrency and Idempotency Audit

## Status
Idempotency atomicity fix implemented. Added MariaDB independent-application-worker concurrency tests for Stock Reservation service execution and Goods Receipt controller posting; Delivery Order, Stock Transfer, and full HTTP middleware concurrency coverage remain outstanding. No database schema changed.

## Scope
Review the current reservation, Goods Receipt, Delivery Order, and Stock Transfer posting paths before adding independent-process API concurrency tests.

## Findings from current implementation

### Reservation
- `StockReservationService::reserveSalesOrderLine` runs in a database transaction.
- It locks the warehouse, Sales Order, Sales Order line, product, and the existing stock balance.
- The Sales Order and balance locks serialize requests sharing the same order or stock balance when the balance row already exists.
- The service rejects insufficient available stock and does not create a missing balance row.
- A real concurrent API test is still required to prove that two independent requests cannot reserve more than available stock.

### Goods Receipt
- `GoodsReceiptController::store` runs in a transaction and locks the Purchase Order, warehouse, and each selected PO line.
- The Purchase Order lock serializes receipts against the same PO; the PO line lock protects remaining ordered quantity.
- The stock balance is locked when it exists. When it does not exist, the code creates it; the unique warehouse/product/variant key is the final duplicate-row guard.
- A real concurrent API test is still required to prove no over-receipt and no duplicate stock balance under competing requests.

### Delivery Order
- Draft creation locks the warehouse, Sales Order, selected Sales Order lines, and reservation rows.
- Posting locks the Delivery Order and revalidates the allocations before changing stock and reservation quantities.
- A real concurrent posting test is still required to prove a delivery order cannot be posted twice and competing delivery orders cannot consume the same reservation.

### Stock Transfer
- Draft creation locks source and destination warehouses in ascending ID order.
- Dispatch locks the transfer, source warehouse, and stock balance rows; receipt locks the transfer, destination/source warehouses, and relevant stock balance rows.
- The transfer row lock serializes repeated commands against one transfer document. The current receive warehouse lock order is destination then source; opposing transfers may contend in opposite order. Transaction retry is configured, but a stable sorted warehouse lock order should be considered to reduce deadlocks.
- A real concurrent API test is still required to verify dispatch/receipt state transitions, transit quantity, ledger legs, and outbox counts.

## Idempotency risk and implemented mitigation

The current `IdempotencyMiddleware` commits the idempotency-key reservation before invoking the controller. The controller then commits its business transaction. The middleware stores the response after the controller returns.

This creates a crash window: if the business transaction commits but the process terminates before the response is persisted to `idempotency_keys`, the key remains incomplete. After the five-minute reclaim threshold, a retry with the same key can execute the command again. That can create a second business document/event even though the first business transaction committed.

The current middleware also responds with HTTP 409 while an identical key is still marked as processing; it does not wait for the first request to finish and replay its eventual response.

### Implemented mitigation
- Wrapped the idempotency claim, downstream controller execution, and successful response persistence in one outer database transaction.
- Existing controller transactions now execute as nested transactions on the same Laravel database connection. Their writes cannot commit independently from the idempotency response snapshot.
- A competing insert for the same unique key waits for the first transaction to commit or roll back; it then replays the completed response or becomes the owner.
- Kept payload-hash conflict behavior and 24-hour key retention. Legacy incomplete records from the prior middleware can still be reclaimed after five minutes.
- Set the outer transaction attempt count to one. This avoids automatically invoking downstream controller code again if the outer transaction encounters a deadlock; the client can safely retry with the same idempotency key.
- Added `IdempotencyMiddlewareAtomicityTest` to verify rollback of both a downstream business write and the key claim when the controller throws, and to verify payload mismatch returns HTTP 409.

### Remaining verification
- MariaDB 10.11 and SQLite suites have passed on CI for the current middleware and test changes.
- Added `MariaDbIdempotencyClaimConcurrencyTest`: two independent PHP processes/connections contend for the same unique idempotency key; the second connection must observe the first transaction's completed response after commit.
- This test exercises the database unique-key/transaction serialization primitive, not a full HTTP middleware request from two application worker processes.
- Hard process-termination testing at the commit boundary remains outstanding.

## API concurrency test acceptance criteria

1. Reservation: two independent requests competing for a shared stock balance; final reserved quantity never exceeds on-hand and exactly the permitted request(s) succeed.
2. Goods Receipt: two independent requests competing for the same remaining PO quantity; total received never exceeds ordered quantity; balance, ledger, receipts, and outbox agree.
3. Delivery Order: competing posts against the same DO/reservation; only one posting transition is committed; no duplicate ledger/outbox event.
4. Stock Transfer: competing dispatch and receive commands; status transitions occur once; source on-hand, source in-transit, destination on-hand, transfer legs, ledger, and outbox remain consistent.
5. Idempotency: same key + same payload never creates duplicate business effects; same key + different payload returns conflict; downstream exception rolls back both business writes and key claim. Independent-process replay and hard process-termination coverage remain required.

## Test harness constraints
- Use MariaDB 10.11, independent OS processes and independent PDO/HTTP connections.
- Fixture setup must be committed before worker requests start; do not share a forked PDO connection.
- Use distinct idempotency keys for competing business commands unless the test specifically covers same-key replay.
- Do not treat the existing `MariaDbWarehouseLockConcurrencyTest` as proof of endpoint-level concurrency; it verifies only the database row-lock primitive.

## Non-goals
- This change does not implement Stock Dimension, redesign the stock ledger, introduce costing, enable batch/serial tracking, or define Stock Opname lifecycle.
- No changes to approved reservation, fulfillment, partial delivery, or backorder rules.


### Process termination verification
- Added a MariaDB-only independent-worker test that writes the idempotency claim and a representative business outbox row in one uncommitted transaction, then terminates the worker with SIGKILL. The observer connection must find neither row, demonstrating database rollback when the worker connection is lost before commit.
- This is a database transaction/process-death test. It does not launch two concurrent HTTP requests through Laravel's middleware; that end-to-end application-worker test remains a separate verification item.


### Stock Reservation competing-worker verification
- Added `MariaDbStockReservationConcurrencyTest`. It creates two separate Sales Orders against one shared stock balance (on-hand 5), then starts two independently bootstrapped Laravel worker processes behind a shared start barrier. Each worker invokes `StockReservationService::reserveSalesOrderLine` for 4 units using its own application/database connection.
- Acceptance: exactly one worker succeeds and one receives a domain validation rejection; final on-hand remains 5, reserved quantity is 4, exactly one reservation exists, combined Sales Order reserved quantity is 4, and no stock ledger movement is created.
- Scope: this is a real multi-process service-level concurrency test, not an HTTP request through routing, authentication, authorization, and IdempotencyMiddleware. The Goods Receipt competing-worker/API test remains outstanding.
- SQLite skips this MariaDB-specific process test; CI's MariaDB 10.11 job is the authoritative execution environment.


### Goods Receipt competing-worker verification
- Added `MariaDbGoodsReceiptConcurrencyTest`. It prepares one approved Purchase Order line for 10 units, then starts two independently bootstrapped Laravel application processes behind a shared start barrier. Each invokes the actual `GoodsReceiptController::store` with a distinct command payload requesting 7 units against the same PO line.
- Acceptance: exactly one worker posts and one receives a domain validation rejection; PO line received quantity is 7, PO status is `partially_received`, and exactly one Goods Receipt, Goods Receipt item, stock ledger row, outbox event, and stock balance effect are committed.
- The controller is invoked directly inside independent Laravel processes with an authenticated actor. This exercises controller authorization and transaction/locking logic, but bypasses HTTP routing, middleware stack, and IdempotencyMiddleware. The independent concurrent HTTP/middleware test remains outstanding.
- SQLite skips this MariaDB-specific process test; MariaDB 10.11 CI is the authoritative execution environment.



## Follow-up — additional Inventory concurrency regression tests (2026-12-14)

### Stock Transfer receipt
- Added `MariaDbStockTransferReceiptConcurrencyTest` on branch `rebuild/erp-end-to-end`.
- The fixture creates and dispatches a transfer, then starts two independent Laravel workers invoking the actual `StockTransferController::receive` concurrently.
- Acceptance assertions: exactly one worker receives successfully; the competing worker is rejected; transfer status is `received`; source in-transit is zero; destination on-hand reflects one receipt; dispatch + receipt produce exactly two ledger rows, two transfer legs and two outbox messages.
- This is controller-level concurrency in independent application processes. It does not exercise HTTP routing or IdempotencyMiddleware.

### Reservation release versus fulfillment
- Added `MariaDbStockReservationReleaseFulfillmentConcurrencyTest`.
- The fixture creates a 5-unit reservation and a draft Delivery Order allocating 3 units. Two independent Laravel workers race a 2-unit reservation release against posting the 3-unit Delivery Order.
- Both operations are expected to commit because the quantities are disjoint and the release leaves exactly the draft allocation available. Final assertions require 3 fulfilled + 2 released, zero reserved balance, on-hand 2, Sales Order delivered 3/reserved 0, one ledger movement and two outbox events (Sales Order creation + Delivery Order posting).
- The final reservation status follows the existing service/controller rule and is `released` when all units are settled and any units were released.

### Verification boundary
- Both test files are committed to `rebuild/erp-end-to-end`.
- Neither test has yet been executed in this session. MariaDB 10.11 runtime, PHP syntax checks, CI and failure-log review are still required.
- At the time this follow-up was first recorded, multi-transfer reconciliation was still open. The later section in this same record documents the subsequently added multi-transfer test. Partial-receipt and reversal reconciliation remain open because the current API does not support those lifecycles. No production code, schema, API contract or inventory business rule was modified.


### Multi-transfer reconciliation coverage
- Added `InventoryReconciliationMultipleTransfersTest`: two separate transfers share a source stock dimension; both dispatch, one is fully received and one remains in transit. The test introduces a controlled one-unit discrepancy in the source in-transit balance and verifies the reconciliation query derives four units in transit from the transfer ledger rows.
- The fixture also asserts source on-hand and ledger quantities remain aligned, isolating the intended in-transit discrepancy.

### Partial receipt and reversal scope boundary
- Current route/controller inspection found only transfer draft creation, dispatch and full receipt. The receive endpoint has no per-line quantity input and there is no transfer reversal/cancellation endpoint.
- Therefore partial-receipt and reversal reconciliation tests cannot yet represent supported application flows. Do not fabricate lifecycle behavior in tests. Define and approve the partial receipt/reversal state model and API contract before adding these scenarios.
- No application runtime code or schema changed in this follow-up.
