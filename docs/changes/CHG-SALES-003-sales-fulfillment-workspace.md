# CHG-SALES-003 — Sales reservation and Delivery Order workspace

## Scope
- Expose explicit Sales Order reservation and release commands.
- Expose Delivery Order draft creation and explicit posting.
- Display active reservation quantities and Delivery Order status in the Penjualan workspace.

## Implementation
- Added scoped reservation list API GET /api/v1/inventory/reservations with warehouse visibility and optional Sales Order, warehouse and status filters.
- UI uses the Sales Order and warehouse APIs, reservation list API, and Delivery Order list/create/post APIs.
- Reservation does not change on-hand. Release is explicit. DO posting is explicit and confirmed before submission.
- The quantity offered for DO creation subtracts existing draft DO allocations; backend validation remains authoritative.
- Commands use idempotency keys.

## Verification boundary
- CI verification pending on the latest branch head.
- Browser responsive, keyboard/accessibility, API authorization and end-to-end workflows remain outstanding.
