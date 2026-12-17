# CHG-ERP-036D — FIFO serial Delivery Order and Stock Transfer integration tests

**Date:** 2026-12-17  
**Status:** FOCUSED SQLITE AND LOCAL MARIADB 10.4 TESTS PASSED / MARIADB 10.11 CONCURRENCY ACCEPTANCE OPEN

## Scope

Continue the owner-approved serial valuation policy recorded in CHG-ERP-036B/036C. Add end-to-end API regression coverage for already-valued FIFO serial stock through Delivery Order issue and Stock Transfer dispatch/receipt.

## Changes

- Added a Delivery Order API test that reserves one explicit serial dimension, consumes its resolved FIFO cost layer, and verifies the Delivery Order Stock Ledger cost, immutable cost consumption/movement, depleted source layer, fulfilled reservation, zero physical balance and cleared serial location.
- Added a Stock Transfer API test that dispatches one valued FIFO serial and receives it at another warehouse. It verifies transfer-out cost and source-layer depletion, in-transit allocation provenance, serial location clearing/restoration, transfer-in cost, and creation of a destination child layer linked to the original source cost layer.
- Test fixtures create a receipt cost resolution and receipt ledger/movement so the tested outbound/transfer paths begin with a valued FIFO serial layer and auditable receipt provenance.
- No production application logic, schema, migration, API contract, permission, frontend behavior or business policy was changed. The existing FIFO serial Purchase Return guard remains in place.

## Verification

- PHP syntax: `php -l tests/Feature/DeliveryOrderApiTest.php` and `php -l tests/Feature/StockTransferApiTest.php` — PASS.
- Focused SQLite run: `php artisan test --filter='fifo_serial|delivery_order_consumes_the_resolved_fifo_layer'` — **3 passed / 51 assertions**, exit code 0. This includes the existing Purchase Invoice serial-allocation test plus the two new API integration tests.
- Focused local MariaDB run using a temporary PHPUnit configuration targeting isolated schema `erp_single_validation_20261217`: **3 passed / 51 assertions**, MariaDB **10.4.32**, exit code 0. All 64 migrations were present after the test runner's schema refresh.
- Full backend suite: `php artisan test --exclude-group=mariadb-concurrency` — **220 passed / 1,596 assertions**, SQLite in-memory, exit code 0.

## Acceptance limits

- Local MariaDB is 10.4.32, not the CI target 10.11. The focused result does not establish MariaDB 10.11 compatibility.
- Independent-process concurrency, including duplicate serial allocation races, still requires Linux with `pcntl` and MariaDB 10.11. This Windows PHP runtime has no `pcntl`; WSL has no installed distribution. No concurrency pass is claimed.
- Serial FIFO Purchase Return remains fail-closed pending explicit serial selection, original receipt/invoice cost-layer linkage, disposition/current-dimension rules and reversal/accounting policy.
- Serial FIFO Delivery Order/Transfer tests do not complete serial return, reversal/correction, inventory-to-GL reconciliation, browser E2E, accessibility or business UAT.

No operational database `erp_single` was targeted. The dedicated validation database is `erp_single_validation_20261217`. No branch switch, reset, clean, stash, commit, push or merge was performed.

**Inventory & Warehouse remains PARTIAL and is not production-ready.**
