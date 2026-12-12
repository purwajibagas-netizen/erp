# CHG-INV-003 — Inventory stock workspace

## Scope
- Provide a stock balance view separating on-hand, reserved and available quantities.
- Provide a Stock Ledger view with server-side pagination and warehouse filtering.
- Provide a manual stock adjustment form only when the backend permission allows it.

## Implementation
- Uses GET /api/v1/inventory/balances, GET /api/v1/inventory/ledger, GET /api/v1/organization/warehouses and POST /api/v1/inventory/adjustments.
- The three KPI values are totals for the current balance page, not company-wide totals; the UI labels them accordingly.
- Manual adjustment is not offered to users without inventory.stock.manage. The API remains responsible for rejecting unsupported batch/serial tracking and preventing stock-out below active reservations.

## Verification boundary
- CI verification pending on the latest branch head.
- Browser responsive, accessibility and live permission-scope checks remain outstanding.
