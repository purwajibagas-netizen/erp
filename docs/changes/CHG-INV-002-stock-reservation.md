# CHG-INV-002 — Stock Reservation Foundation

## Status
IMPLEMENTED — CI verified; MariaDB concurrency and browser E2E remain pending

## Approved policy
- Reservation tidak memiliki expiry otomatis.
- Backorder tidak diizinkan.
- Release dan fulfillment hanya melalui command eksplisit.
- Reservation tidak mengubah kuantitas fisik `stock_balances.on_hand` dan tidak membuat stock-ledger movement.
- Fulfillment mengurangi on-hand dan menulis stock ledger dalam satu transaksi database.
- Available quantity = on-hand eligible dikurangi reservation aktif. Untuk fondasi saat ini, eligible stock hanya mencakup produk dengan `tracking_type=none`; batch/serial/location dimensions belum tersedia pada schema aktif dan tidak boleh diasumsikan sudah didukung.

## Scope
1. Additive schema untuk kuantitas reserved dan reservation lifecycle.
2. Explicit Sales Order reserve command dengan warehouse yang dipilih dan diotorisasi.
3. Explicit release command untuk melepas sisa reservation.
4. Explicit Delivery Order posting yang memenuhi reservation, mengurangi on-hand dan menulis ledger secara atomik.
5. Feature tests untuk invariants, insufficient available stock, scope, and idempotency.
6. Update development registry and changelog after evidence is available.

## Verification
- GitHub Actions run `48854988860` passed the complete Laravel test suite on MariaDB 10.11: 73 tests / 410 assertions. This includes the stock reservation and delivery-order feature tests. This is database compatibility evidence, not a concurrent multi-connection race test.
- GitHub Actions run 48853780269 passed on commit `88687061af031012f1b31a7127f4e0fea8ea4ed2527ce22b0451fbb19a7ed16c`: Laravel test job, React lint and production build all passed. Regression coverage includes reservation permission/scope, partial release, manual issue protection, DO over-allocation across drafts, release protection for draft allocations, partial fulfillment and idempotent posting. Exact test/assertion totals were not extracted from this workflow summary.
- MariaDB locking/concurrency behavior and browser E2E are not yet verified.

## Constraints
- Preserve PR #1 and work on `feature/core-organization-foundation`.
- Do not edit applied migrations; add a new migration.
- Keep batch/serial tracking rejected until its stock dimensions are implemented.
- No auto-expiry, no backorder, no speculative reservation priority.
- MariaDB and browser verification remain separate acceptance gates.

## Acceptance criteria
- Reserving stock changes reserved quantity only; on-hand and ledger remain unchanged.
- Concurrent reservations cannot exceed available quantity. This invariant still requires MariaDB multi-connection verification; SQLite CI does not prove row-lock behavior.
- Release restores available quantity without changing on-hand or ledger.
- Fulfillment reduces on-hand and reserved quantity exactly once and appends one immutable ledger row.
- All commands enforce branch/warehouse scope, permissions, valid SO line ownership, and idempotency.
- Partial fulfillment/release leaves accurate remaining reservation state.
- Replayed commands do not duplicate business effects.
