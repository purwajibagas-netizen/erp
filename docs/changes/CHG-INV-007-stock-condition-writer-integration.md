# CHG-INV-007 — Stock Condition Writer Integration (2026-12-16)

## Status

**STOCK QUANTITY WRITER INTEGRATION SELESAI TERBATAS / QUARANTINE RELEASE NOT YET ENABLED**

This change completes the first writer integration for the normalized condition subledger introduced by CHG-INV-006. It does not yet switch the availability read model away from legacy mirrors, and it does not implement Quarantine Release.

## Integrated posting paths

All application-level physical `on_hand` mutations found in the backend were routed through `StockConditionBalanceService`:

- Goods Receipt: inbound quantity enters `available`.
- Inventory Adjustment: inbound enters `available`; outbound consumes `available` after active reservation guard.
- Delivery Order: consumes `available`; existing reservation fulfillment remains in the same outer transaction.
- Stock Transfer: dispatch consumes source `available`; receipt adds destination `available`; in-transit quantity remains separately tracked.
- Stock Opname: positive variance adds `available`; negative variance consumes `available) without crossing active reservations.
- Purchase Return: restockable enters `available`; quarantine disposition enters `quarantine`; damaged disposition maps to `damaged` defensively, while existing approval policy continues to block damaged Purchase Return until the separate disposal path is accepted.
- Stock Disposal: consumes `damaged` only.

## Service behavior

- `increaseOnHand` and `decreaseOnHand` lock the physical balance and condition rows, maintain the invariant `available + quarantine + damaged = on_hand`, synchronize legacy quarantine/damaged mirrors, and write immutable source-linked condition movement events.
- Available-stock outbound can enforce `available - reserved_quantity >= requested quantity` for adjustment, transfer dispatch and stock opname variance.
- Delivery fulfillment keeps its own reservation validation and reduces the reservation in the enclosing transaction before condition issue.
- `reclassify` changes condition without changing physical on-hand.
- Every operation fails closed if the condition subledger and physical balance or transitional mirrors have diverged.

## Verification

Command:
`php artisan test --filter='StockConditionBalanceServiceTest|StockDisposalApiTest|StockOpnameApiTest|InventoryStockApiTest|StockTransferApiTest|GoodsReceiptApiTest|DeliveryOrderApiTest|PurchaseReturnApiTest'`

Result: **43 passed / 428 assertions**, SQLite in-memory, exit code 0.

Also passed PHP syntax checks for the service and all seven integrated controllers. `git diff --check` exit code 0 (existing CRLF/LF conversion warnings only).

## Remaining gates

- Availability read model still uses legacy `qty_quarantine`/`qty_damaged` mirrors; do not remove these fields until populated migration and reconciliation acceptance.
- Quarantine Release API/UI and its draft reservation/inspection/approval/posting lifecycle are not implemented.
- Add an operational reconciliation report and prove all historical/current dimensions satisfy condition total = physical on-hand and mirror parity.
- MariaDB 10.11 populated upgrade and independent-connection concurrency are not tested. SQLite does not prove InnoDB lock behavior.
- Browser E2E, accessibility and business UAT remain open.
- Inventory & Warehouse overall remains **PARTIAL**, not production-ready.

## Repository safety

- Branch remains `feat/purchasing-ui-ux-credit-settlement`; HEAD remains `940074f`.
- Feature tests use SQLite in-memory. No migration was executed against the operational database.
- No commit, push, merge, branch switch, reset, clean or stash.
