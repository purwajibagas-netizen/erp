# CHG-INV-006 — Stock Condition Subledger Foundation (2026-12-16)

## Status

**SCHEMA + DOMAIN SERVICE FOUNDATION SELESAI TERBATAS / CONDITION WORKFLOW NOT YET ENABLED**

This change selects and implements the normalized stock-condition balance option already allowed by CHG-PUR-010 §5.16. It is an additive foundation only. It does not claim that all stock posting paths have cut over to the condition subledger, and it does not enable Quarantine Release yet.

## Design decision

Use a normalized condition balance subledger keyed by the existing canonical `stock_dimension_id`, rather than adding condition to the stock dimension canonical key.

Rationale:
- Existing FIFO layers and cost consumptions are keyed by `stock_dimension_id`; changing that key for condition would require controlled layer splitting/relinking and wider source migration.
- Existing stock dimension already represents branch, warehouse, product, variant, location, batch and serial. Condition is an orthogonal stock-state balance, not a new physical/product identity.
- One physical quantity remains represented once in physical `stock_balances.on_hand`; normalized condition rows split that total into `available`, `quarantine`, and `damaged`.
- Legacy `qty_quarantine` and `qty_damaged` remain compatibility mirrors while old write paths are being migrated. They must not be subtracted a second time if condition balances become the availability source.

## Implemented

- Additive migration: `2026_12_16_220000_create_stock_condition_subledger.php`.
- `stock_condition_balances`: unique per stock dimension and condition code, decimal quantity.
- `stock_condition_movements`: source-linked, immutable condition reclassification events.
- Models: `StockConditionBalance`, `StockConditionMovement`; relations on `StockDimension`.
- Service: `StockConditionBalanceService`.
  - Lazy legacy normalization for dimensions created after the migration.
  - Fails closed if quarantine + damaged exceeds physical on-hand.
  - Reclassification locks the physical balance and condition rows, rejects insufficient source quantity and same-condition movements, preserves physical on-hand, synchronizes legacy mirrors, and writes immutable movement evidence.
- Migration backfill fails closed when a legacy stock balance has no stock dimension or blocked quantities exceed physical on-hand. It does not clamp or invent missing stock.

## Important non-cutover warning

The normalized subledger is not yet the sole runtime source of truth:
- Existing Goods Receipt, Inventory Adjustment, Delivery Order, Stock Transfer, Stock Opname, Purchase Return and Stock Disposal write paths still require complete integration/reconciliation.
- In particular, Purchase Return changes quarantine/damaged buckets and Stock Disposal consumes damaged stock; both must write condition balances in the same transaction before Quarantine Release is enabled.
- Physical on-hand inbound/outbound and stock opname variance must update the appropriate condition row atomically.
- Availability remains on the legacy accessor until all writers are migrated and reconciliation proves equality. Do not expose the condition table as authoritative availability yet.
- No Quarantine Release API/UI was added in this change.

## Verification

- `php -l` passed for migration, both models, service and feature test.
- Focused condition service test: **4 passed**.
- Combined regression:
  `php artisan test --filter='StockConditionBalanceServiceTest|StockDisposalApiTest|StockOpnameApiTest|InventoryStockApiTest|StockTransferApiTest|GoodsReceiptApiTest|DeliveryOrderApiTest|PurchaseReturnApiTest'`
  Result: **41 passed / 421 assertions**, SQLite in-memory, exit code 0.
- Coverage: legacy balance normalization, quarantine-to-available reclassification, unchanged physical on-hand, compatibility mirror synchronization, immutable condition event, insufficient condition quantity, invalid legacy negative available balance, plus Stock Disposal/Opname/Inventory/Transfer/GR/Delivery/Purchase Return regression.
- No MariaDB 10.11 populated upgrade or independent-process concurrency evidence. SQLite tests do not prove InnoDB locking behavior.

## Next safe implementation sequence

1. Integrate StockConditionBalanceService with Purchase Return restockable/quarantine/damaged posting and Stock Disposal posting.
2. Integrate available-condition receipt/issue and Stock Opname variance paths; add consistency/reconciliation assertions for every write path.
3. Add DB-level/operational reconciliation that proves `available + quarantine + damaged = on_hand` and legacy mirrors match during transition.
4. Only then enable Quarantine Release API with inspection evidence, authorization, SoD, idempotency and immutable condition movement.
5. Add frontend workspace, MariaDB 10.11 independent-connection races, populated upgrade, browser E2E and UAT.

## Repository safety

- Branch remains `feat/purchasing-ui-ux-credit-settlement`; HEAD remains `940074f`.
- Existing modifications were preserved.
- Feature tests use SQLite in-memory. No migration was executed against an operational database.
- No commit, push, merge, branch switch, reset, clean or stash.


## Implementation follow-up — CHG-INV-007 (2026-12-16)

The initial schema/service foundation has since been integrated with all backend `on_hand` writers: Goods Receipt, Inventory Adjustment, Delivery Order, Stock Transfer, Stock Opname, Purchase Return and Stock Disposal. See `CHG-INV-007-stock-condition-writer-integration.md`. The condition subledger and legacy mirrors are now maintained atomically by those application posting paths, with fail-closed consistency checks. The availability read model remains on legacy mirrors until populated upgrade/reconciliation acceptance; Quarantine Release remains unimplemented.
