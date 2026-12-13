# CHG-INV-024 — Stock Opname gap analysis

## Status
AUDIT COMPLETE — IMPLEMENTATION BLOCKED BY MISSING BUSINESS CONTRACT

## Scope
Read-only repository audit of the Stock Opname menu entry and the Inventory database, backend, frontend and test surface on `main` at `565c182c0187a9f1f766557a7091dd6d0e530e9287eb5f4574d0a926ffab3050`.

## Verified findings

- `frontend/src/menu/menu.ts` contains the `Stock Opname` menu entry at `/inventory/stock-opname`.
- The Inventory route capability registry classifies Stock Opname as a `MenuPage fallback`; it is not an implemented Inventory workspace.
- `backend/routes/api.php` exposes inventory balances, ledger, reconciliation, adjustments, reservations, transfers, locations, batches and serial numbers. No Stock Opname endpoint is registered.
- The API controller inventory contains `InventoryController`, `InventoryTrackingController`, `StockReservationController` and `StockTransferController`; no Stock Opname controller/model/service was found.
- The inspected inventory migrations create stock dimensions, balances, ledger, reservations, transfers and tracking entities. No Stock Opname session/count tables were found in the migration inventory.
- The Inventory feature test inventory contains stock, reconciliation, tracking, reservation and transfer tests. No Stock Opname feature test was found.
- The development registry marks Inventory & Warehouse Foundation as partial and explicitly lists Stock Opname as a next action.

## Contract gap — decisions required before implementation

The repository does not currently define a verifiable Stock Opname contract for:
1. Document lifecycle and allowed state transitions.
2. Count scope: warehouse, location/bin, product, variant, batch and serial dimension behavior.
3. Whether and when stock movement is frozen, or how movements during counting are reconciled.
4. Count entry policy: single count, blind count, recount and variance approval.
5. Variance calculation baseline and cut-off semantics.
6. Posting behavior, including whether an approved variance creates an auditable stock adjustment/ledger event and how idempotency is enforced.
7. Role/permission matrix and approval thresholds.
8. Cancellation, reopening, duplicate submission and concurrency behavior.

These are not safe to infer from Stock Adjustment or Stock Reconciliation. Reconciliation is a read-only comparison of recorded balances and ledger totals; adjustment is a separate stock movement command. Neither implements physical counting sessions.

## Impact and implementation boundary

No application code, database schema, API, permission catalog or frontend route behavior was changed by this audit. No placeholder was converted into a simulated workflow.

Implementation must remain blocked until the business owner confirms the lifecycle, count controls, variance approval and posting rules. After confirmation, implement the approved contract database → backend → frontend, with authorization, warehouse scoping, idempotency, concurrency and regression tests.

## Verification
- Repository source inspected through GitHub: menu, API routes, InventoryController, inventory models/migrations, Inventory feature-test inventory, route capability registry and Development Registry.
- No application tests were run in this documentation-only audit.
- No browser UAT was run.
