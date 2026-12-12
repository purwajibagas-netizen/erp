# CHG-SALES-002 — Delivery Order posting against reservation

## Status
IMPLEMENTED — CI verified; MariaDB concurrency and browser E2E remain pending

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
GitHub Actions run `48854988860` passed the complete Laravel test suite on MariaDB 10.11 (74 tests / 424 assertions), including Delivery Order tests. This verifies migration and sequential feature-test compatibility on the target engine; it does not prove concurrent posting race safety. A multi-item rollback regression test now forces a later line to fail after an earlier line has been processed and verifies that earlier balance/reservation/SO/ledger/outbox effects are rolled back; this is transaction atomicity coverage, not a concurrent race test.

GitHub Actions run 48853780269 passed on commit `88687061af031012f1b31a7127f4e0fea8ea4ed2527ce22b0451fbb19a7ed16c`: Laravel test job, React lint and production build all passed. Regression coverage includes cross-draft over-allocation prevention, release guard for draft allocations, partial fulfillment and idempotent posting. MariaDB locking/concurrency behavior and browser E2E remain unverified. MariaDB locking/concurrency behavior and browser E2E are not yet verified.
