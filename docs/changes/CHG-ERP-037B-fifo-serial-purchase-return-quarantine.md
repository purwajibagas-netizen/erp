# CHG-ERP-037B ? Quarantine serial Purchase Return at approval (2026-12-17)

## Scope

Move each approved FIFO serial Purchase Return unit from the available condition bucket to quarantine while it physically remains in the original Goods Receipt warehouse and stock dimension. This is a condition reclassification only, not a physical stock receipt or dispatch.

## Implementation

- On approval, after re-locking and revalidating the receipt serial link, serial, original stock dimension and duplicate return allocation, the workflow also checks Stock Opname freeze and locks the serial Stock Balance.
- Approval requires one physical unit on-hand, at least one available unit, zero active reserved quantity, and zero existing quarantine/damaged quantity for that serial dimension. This prevents approval from silently overriding a prior reservation or another blocked condition.
- Calls `StockConditionBalanceService::reclassify(available, quarantine, 1)` for each selected serial in the same approval transaction. Source movement is `purchase_return_quarantine` with Purchase Return/item and serial/receipt-link provenance.
- Physical `on_hand`, serial `current_stock_dimension_id`, and original FIFO cost layer are not changed. No Stock Ledger movement, cost layer, or FIFO layer movement is created by quarantine.
- Existing reservation, Delivery Order and Stock Transfer available-stock checks already subtract quarantine/damaged balances; quarantined serials therefore have zero available quantity for ordinary reservation/dispatch. No serial status enum was introduced because the existing nullable status field has no established lifecycle contract.
- FIFO serial `post()` guard remains fail-closed. Approval is the quarantine transition; physical supplier dispatch remains a separate CHG-ERP-037C transaction.

## Verification

- `php artisan test --filter=PurchaseReturnApiTest`: **10 passed / 120 assertions**, SQLite in-memory. Covers quarantine condition/movement, unchanged physical on-hand and serial location, preserved serial FIFO layer, rejection after serial movement, and rejection while reservation is active.
- Combined regression (`PurchaseReturnApiTest|StockTransferApiTest|DeliveryOrderApiTest|StockConditionBalanceServiceTest`): **31 passed / 305 assertions**.
- Full backend SQLite suite: **223 passed / 1,624 assertions; 22 skipped**. Skips are MariaDB/MySQL independent-process concurrency tests not executable in the current local test environment.
- PHP syntax checks: controller, Purchase Return feature test and supporting model PASS. `git diff --check`: PASS; Git emits existing mixed CRLF/LF working-tree warnings.
- Not verified: MariaDB independent-connection concurrency, browser E2E, Supplier Return Dispatch, FIFO layer consumption at dispatch, credit-note/accounting integration and UAT.

## Status

CHG-ERP-037B **SELESAI TERBATAS**. FIFO serial Purchase Return remains **PARTIAL / not postable** until CHG-ERP-037C Supplier Return Dispatch and CHG-ERP-037D regression/reconciliation are complete.
