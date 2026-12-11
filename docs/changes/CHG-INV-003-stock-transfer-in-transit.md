# CHG-INV-003 — Stock Transfer In-Transit Tracking

## Scope
Align stock transfer posting with the inventory physical-schema baseline.

## Rules implemented
- Dispatch decreases source warehouse on-hand and increases that source balance's `qty_in_transit` by the dispatched quantity.
- Receipt validates and decreases the matching source transit quantity, then increases destination on-hand.
- Transit quantity is separate from available quantity and is not eligible for reservation or dispatch.
- Each DISPATCH and RECEIPT leg is recorded per transfer line with quantity and the corresponding immutable stock-ledger row.
- Existing header-level leg fields are retained for additive migration compatibility; new operational legs use line-level references.

## Technical changes
- Add `stock_balances.qty_in_transit DECIMAL(20,6) NOT NULL DEFAULT 0`.
- Extend `stock_transfer_legs` with nullable `transfer_line_id`, `quantity`, and `stock_ledger_id`; replace header-only uniqueness with per-line/per-leg uniqueness.
- Keep transfer dispatch and receipt atomic with ledger, balance, leg, status, and outbox writes in one transaction.

## Constraints
- Full receipt only; partial receipt and discrepancy handling are not enabled.
- Batch/serial/location stock dimensions and valuation layers are not included in this change.
- Existing legacy header-level leg rows may retain NULL line/quantity/ledger references; new legs populate all three.

## Verification
Pending CI execution after this commit. No local MariaDB runtime or browser end-to-end result is claimed.
