# CHG-ERP-036C — MariaDB validation and serial matching hardening

Date: 2026-12-16  
Status: LOCAL MARIADB 10.4 VALIDATION PASSED / MARIADB 10.11 ACCEPTANCE OPEN

## Scope

Continue CHG-ERP-036B by validating the new serial allocation migration and Purchase Invoice matching behavior on a real MySQL-protocol database, correct test fixtures that violated the stock-ledger schema, and strengthen the locking read used to detect prior serial allocation.

## Changes

1. Added `lockForUpdate()` to the existing serial-allocation existence check. The matching transaction already locks the selected Goods Receipt serial-link rows in deterministic ID order; the additional locking read ensures the prior-allocation check uses a current locking read rather than relying on a potentially older consistent-read snapshot.
2. Corrected two MWA test fixtures in `PurchaseInvoiceApiTest` to create and assign the required stock dimensions to their Stock Ledger rows:
   - MWA outbound movement test uses the warehouse/product dimension.
   - MWA transfer dispatch and receipt tests use source and destination dimensions respectively.
   The production NOT NULL constraint was not relaxed.

## Isolated database validation

- Local server: MariaDB **10.4.32** (not 10.11).
- Created isolated schema: `erp_single_chg036b_audit_20261216`.
- Ran the complete migration set: **62 migrations recorded, all status Ran**, including `2026_12_16_200000_create_three_way_match_allocation_serials`.
- Inspected the new table in `information_schema`: non-null FK columns, primary key, unique index on `goods_receipt_item_serial_id`, composite unique index, and both restrictive foreign keys were present.
- Rolled back and reapplied the target serial-allocation migration successfully. Laravel emitted “Migration not found” notices for other migrations in the same batch because the rollback was path-scoped; those migrations were not rolled back. The target migration itself reported DONE on rollback and DONE on reapply.
- Ran `PurchaseInvoiceApiTest` against the isolated MariaDB schema: **22 passed, 211 assertions**.
- The first MariaDB run exposed two fixture errors (missing required `stock_dimension_id`); after correcting the fixtures, the complete class passed.
- Dropped only the isolated audit schema after validation. The configured operational schema `erp_single` was not migrated, truncated, or dropped.

## Regression and static checks

- Full backend suite on configured SQLite in-memory test environment: **200 passed, 1,344 assertions, 22 skipped**. The skipped cases are guarded independent-connection MariaDB/MySQL concurrency tests; skipped does not mean passed.
- PHP syntax checks passed for PurchaseInvoiceController, PurchaseInvoiceApiTest, ThreeWayMatchAllocationSerial model and the new migration.
- Targeted Oxlint on PurchaseInvoiceWorkspace: **0 errors, 2 warnings** (existing Date initializer purity and state-setting effect warnings).
- `git diff --check`: no whitespace errors; Git printed line-ending normalization warnings for existing mixed-CRLF/LF worktree files.

## Explicit limitations

- This is evidence for MariaDB 10.4.32 only. It does not prove MariaDB 10.11 compatibility.
- The MariaDB concurrency group was not run to completion. Independent-connection duplicate-allocation races are not accepted by this change.
- MariaDB upgrade-path behavior against a populated production-like schema, browser E2E, serial return/transfer/issue lifecycle, reversal/correction and inventory-to-GL reconciliation remain open.
- No operational database was changed. No commit, push, merge or branch switch was performed.
- Inventory & Warehouse remains PARTIAL and is not production-ready.

## Serial FIFO lifecycle audit checkpoint (2026-12-16)

A source-code call-path review was performed after the MariaDB regression:

- **Delivery Order / issue:** the controller validates a serial-tracked reservation against one serial stock dimension and quantity exactly one, verifies the serial's current dimension, then calls FIFO planning by that stock dimension and records immutable consumption against the Delivery Order Stock Ledger row. This path is dimension-scoped and is structurally compatible with one FIFO layer per serial. A dedicated end-to-end test with an actually valued FIFO serial layer was not run in this checkpoint.
- **Stock Transfer:** dispatch validates the serial's current source dimension, plans FIFO cost by that dimension, and records transfer allocations against source layers. Receipt creates destination child layers from the in-transit allocations using the destination serial dimension. Physical serial location is cleared during transit and set to the destination dimension on receipt. Existing serial transfer tests validate physical tracking; existing FIFO transfer tests validate layer cost preservation, but a combined valued-FIFO-serial transfer E2E test was not evidenced in this checkpoint.
- **Purchase Return:** posting explicitly rejects FIFO serial-tracked products with a validation message that per-serial layer allocation is still required. The Purchase Return workspace also has no serial selection control. This is fail-closed behavior, not accepted serial-return functionality.
- **Return policy remains unresolved:** before enabling FIFO serial Purchase Return, define how a return identifies the exact serials from the source Goods Receipt, how partial returns map to original invoice/receipt cost layers, and how return disposition and serial current-dimension state interact. Do not remove the existing guard until that policy and reversal/accounting implications are accepted.

Follow-up completed in CHG-ERP-036D: combined valued-FIFO-serial Delivery Order and Stock Transfer API tests now prove serial-dimension FIFO issue and source-to-destination layer provenance. Focused tests passed on SQLite and local MariaDB 10.4.32; full SQLite backend regression passed (220 tests / 1,596 assertions). This does not close MariaDB 10.11 or independent-process concurrency acceptance.

Next implementation slice: design FIFO serial Purchase Return with explicit serial selection and traceable original layer linkage. Keep the existing return guard until source-GR serial identity, current-dimension/disposition behavior, cost lineage and accounting/reversal policy are specified. No return behavior was changed in CHG-ERP-036D.
