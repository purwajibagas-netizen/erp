# CHG-ERP-037C - FIFO serial Supplier Return Dispatch (2026-12-17)

## Scope

Add a separate physical dispatch transaction for approved FIFO serial Purchase Returns. Dispatch covers all allocated serials in a Purchase Return as one atomic document. It does not post Supplier Credit Note, AP, GL, or change the Purchase Return financial status.

## Implementation

- Added `supplier_return_dispatches` and `supplier_return_dispatch_serials`. A unique Purchase Return constraint allows at most one dispatch document; each allocation and Stock Ledger event can be linked once.
- Added `purchasing.returns.dispatch` permission and `POST /api/v1/purchasing/purchase-returns/{purchaseReturn}/dispatch`, protected by the existing idempotency middleware and warehouse access check.
- Dispatch requires an approved Purchase Return, dispatcher distinct from requester/approver, and FIFO serial-tracked items only. Every item must dispatch its complete allocated serial set; partial dispatch is deliberately not modeled.
- Re-locks and validates the Goods Receipt serial link, serial, original stock dimension, Stock Opname freeze, exact one-unit physical/quarantine balances, zero reservation, and exactly one open original cost layer with one remaining unit.
- For each serial, appends immutable `supplier_return_out` Stock Ledger evidence, decreases physical on-hand from the quarantine condition, records FIFO cost consumption against the original receipt layer, clears `current_stock_dimension_id`, and stores immutable dispatch-to-serial/ledger/layer linkage in the same transaction.
- Purchase Return remains `approved`; its existing `post()` behavior and Supplier Credit Note/AP/GL lifecycle are not conflated with physical shipment.

## Verification

- `php artisan test --filter=PurchaseReturnApiTest`: **11 passed / 135 assertions**, SQLite in-memory. Includes one complete serial dispatch, quarantine/on-hand reduction, original FIFO layer depletion, Stock Ledger and cost-consumption provenance, serial location clearing, and duplicate dispatch rejection.
- PHP syntax checks for controller, permission seeder, routes, test, migration and dispatch models: PASS.
- Migration is exercised by the test suite's fresh SQLite schema. No operational database migration was run.
- Not verified: MariaDB 10.4/10.11 dispatch behavior or independent-connection race, browser UI/E2E, dispatch cancellation/reversal, mixed non-serial Purchase Return lines, partial dispatch, credit-note/accounting integration and UAT.

## Status

CHG-ERP-037C backend vertical slice **SELESAI TERBATAS**. It is not yet a complete operational workflow: frontend dispatch UI, MariaDB concurrency validation, reconciliation coverage and CHG-ERP-037D regression remain open. Purchase Return serial `post()` remains fail-closed; dispatch is the separate physical outbound transaction.
