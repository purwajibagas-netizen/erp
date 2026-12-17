# CHG-ERP-037D - Supplier Return Dispatch regression and atomicity (2026-12-17)

## Scope

Strengthen the regression evidence for the CHG-ERP-037C physical supplier dispatch endpoint. This slice adds a multi-serial failure scenario to prove that a valuation defect on any selected serial prevents the entire dispatch document from being written.

## Test coverage

- Creates a Purchase Return containing two allocated FIFO serials and moves both through approval-time quarantine.
- Simulates an original FIFO layer becoming unavailable after approval but before dispatch.
- Verifies dispatch fails with a valuation validation error and leaves no dispatch header or outbound Stock Ledger event.
- Verifies both serials remain at their original dimensions, physical on-hand and quarantine balances remain unchanged, the valid first FIFO layer is not consumed, and Purchase Return remains approved.
- Existing positive dispatch test continues to verify original layer consumption, Stock Ledger/cost-consumption linkage, dispatch serial trace, physical/quarantine decrement, serial location clearing, and duplicate rejection.

## Verification

- `php artisan test --filter=PurchaseReturnApiTest`: **12 passed / 151 assertions**, SQLite in-memory.
- Combined Purchase Return/Stock Transfer/Delivery Order/Stock Condition regression: **33 passed / 336 assertions**, SQLite in-memory, exit code 0.
- Full backend SQLite suite: **225 passed / 1,655 assertions; 22 skipped** (MariaDB/MySQL and independent-process concurrency tests unavailable in this local run), exit code 0.
- No operational database migration, branch switch, commit or push.

## Limitations

This is regression hardening, not proof of MariaDB row-lock/concurrency behavior. MariaDB independent-connection race testing, dispatch UI, browser E2E/UAT, reversal/cancellation, mixed non-serial dispatch and credit-note/accounting integration remain open. The existing 037C test fixture still creates its serial FIFO layer directly; production receipt-cost provenance should be represented by a full Goods Receipt/receipt-cost-resolution fixture before claiming end-to-end receipt-to-dispatch lineage.

## Status

Regression slice **SELESAI TERBATAS**. Overall serial Purchase Return and Supplier Return Dispatch remain **PARTIAL / not production-ready**.