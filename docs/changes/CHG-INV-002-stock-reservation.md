# CHG-INV-002 — Stock Reservation Foundation

## Status
IN PROGRESS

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
- GitHub Actions run 48851092815 passed 70 Laravel tests / 389 assertions; React lint and production build passed.
- MariaDB locking/concurrency behavior and browser E2E are not yet verified.

## Constraints
- Preserve PR #1 and work on `feature/core-organization-foundation`.
- Do not edit applied migrations; add a new migration.
- Keep batch/serial tracking rejected until its stock dimensions are implemented.
- No auto-expiry, no backorder, no speculative reservation priority.
- MariaDB and browser verification remain separate acceptance gates.

## Acceptance criteria
- Reserving stock changes reserved quantity only; on-hand and ledger remain unchanged.
- Concurrent reservations cannot exceed available quantity.
- Release restores available quantity without changing on-hand or ledger.
- Fulfillment reduces on-hand and reserved quantity exactly once and appends one immutable ledger row.
- All commands enforce branch/warehouse scope, permissions, valid SO line ownership, and idempotency.
- Partial fulfillment/release leaves accurate remaining reservation state.
- Replayed commands do not duplicate business effects.
