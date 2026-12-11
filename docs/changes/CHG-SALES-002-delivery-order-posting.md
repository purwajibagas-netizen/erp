# CHG-SALES-002 — Delivery Order posting against reservation

## Status
IN PROGRESS

## Source-aligned scope
- Delivery Order is created from an existing Sales Order only. The master document marks the direct-Delivery-Order rule as undecided, so direct DO creation is not enabled.
- Partial delivery is supported.
- DO draft quantities must be covered by active reservations for the same Sales Order line and warehouse.
- Posting is the physical stock issue point and must happen once.

## Implemented
- Additive Delivery Order header/detail migration and Eloquent models.
- Protected list/detail/create/post API routes with idempotency on create and post commands.
- Draft allocation accounting across other draft Delivery Orders.
- Atomic posting of on-hand decrement, reserved decrement, reservation fulfillment, Sales Order delivered quantity, stock ledger movement and transactional outbox event.
- Reservation release guard for quantities allocated to draft Delivery Orders.

## Acceptance criteria
- Partial DO posting consumes only the matching active reservation.
- On-hand and reserved decrease by exactly the posted quantity.
- Sales Order delivered quantity and reservation fulfilled quantity increase by the same quantity.
- One immutable stock ledger movement and one outbox event are written per successful DO posting transaction.
- Replaying the same idempotency key does not duplicate stock effects.
- Unreserved, over-reserved, cross-order and cross-warehouse quantities are rejected.

## Verification boundary
GitHub Actions run 48851092815 passed 70 Laravel tests / 389 assertions; React lint and production build passed. MariaDB locking/concurrency behavior and browser E2E are not yet verified.
