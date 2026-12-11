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
- GitHub Actions run `48861574134` passed: MariaDB 10.11 ran 77 tests / 470 assertions; Laravel 13/SQLite tests and React lint/build also passed.
- The CI suite verifies dispatch/receipt balance movements, per-line legs, ledger linkage, idempotency, and migration execution/rollback.
- End-to-end concurrent API tests are still outstanding. The existing multi-process test proves the MariaDB row-lock primitive only.

## Reconciliation limitation
The source baseline describes stock ledger rows with `qty_in`/`qty_out` and stock-dimension balances including `qty_in_transit`. The current repository ledger schema instead stores a signed `quantity_delta` per warehouse/product movement. The transfer workflow maintains transit quantity transactionally and exposes transfer-leg traceability, but a direct ledger-to-all-balance-buckets reconciliation is not yet implemented. Schema alignment must be designed as a separate change; this document does not claim that reconciliation is complete.
