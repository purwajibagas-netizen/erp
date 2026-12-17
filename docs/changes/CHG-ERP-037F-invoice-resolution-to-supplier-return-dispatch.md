# CHG-ERP-037F - End-to-end FIFO serial Purchase Invoice valuation to Supplier Return Dispatch

Date: 2026-12-17

## Scope

Replace the direct FIFO cost-layer fixture in the serial Supplier Return Dispatch regressions with a real Purchase Invoice matching and `ReceiptCostResolver` flow. The fixture creates Goods Receipt serial links and receipt Stock Ledger rows, matches an invoice line to the PO and Goods Receipt with explicit serial IDs, marks the matched invoice posted, and invokes the production `ReceiptCostResolver::resolvePostedInvoice()` service.

## Assertions

- Invoice matching returns `matched` using the PO unit price; the fixture does not bypass three-way matching.
- Receipt cost resolution creates FIFO layers with a non-null receipt cost resolution reference and the expected unit cost.
- Receipt movement provenance is linked to the corresponding Goods Receipt Stock Ledger.
- The positive Supplier Return Dispatch test consumes the resolved original FIFO layer and preserves serial/ledger/dispatch traceability.
- The two-serial atomicity regression now uses two resolver-created layers; dispatch still rolls back all effects when one original layer is unavailable.

## Verification

- `php -l backend/tests/Feature/PurchaseReturnApiTest.php`: PASS.
- `php artisan test --filter=PurchaseReturnApiTest`: 12 passed / 156 assertions, SQLite in-memory.
- Combined Purchase Return, Stock Transfer, Delivery Order and Stock Condition regression: 33 passed / 344 assertions, SQLite in-memory.
- Full backend SQLite suite: 225 passed / 1,663 assertions; 22 MariaDB/MySQL independent-process concurrency tests skipped; exit code 0.

## Boundaries

This verifies the receipt-cost-resolution-to-dispatch lineage in SQLite feature tests. It does not verify MariaDB independent-connection concurrency, browser UI/E2E, reversal/correction workflows, accounting credit-note integration, or UAT. No production database migration was run and no commit/push was made.