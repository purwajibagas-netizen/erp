# CHG-PUR-020 - MariaDB Purchasing/AP/Bank integration regression (2026-12-16)

**Status: LOCAL MARIADB 10.4.32 FOCUSED REGRESSION PASS / MARIADB 10.11 ACCEPTANCE OPEN.**

## Scope

- Validate the existing integrated Purchase Invoice approval/posting -> AP Open Item -> Supplier Payment -> Bank Reconciliation -> next-period reversal path against a real MariaDB server.
- Preserve application behavior and API contracts. Changes are limited to regression-test assertions so decimal balance checks are portable across SQLite and MariaDB numeric serialization.

## Findings and changes

- The local server reports `10.4.32-MariaDB`; it is not the CI target MariaDB 10.11.
- Created isolated schema `erp_single_chgpur020_mariadb_audit`; the configured operational schema `erp_single` was not selected by migration or test commands.
- All **62/62** current migration files completed on the isolated schema. The focused test run's Laravel database refresh also rebuilt the schema successfully.
- Initial MariaDB run: **26 passed / 4 failed**. All four failures were assertion-format mismatches: MariaDB returned DECIMAL values as strings with scale (for example `0.0000`, `140.0000`) while tests expected unscaled strings (`0`, `140`). No business calculation, API response status, or transaction assertion failed.
- Updated AP reconciliation assertions in `PurchaseInvoiceApiTest.php` and `SupplierPaymentApiTest.php` to compare numeric values through assertion closures, preserving compatibility with SQLite and MariaDB serialization. No production code, migration, schema, API, or permission change.
- Final MariaDB focused suite:
  `php artisan test --filter='PurchaseInvoiceApiTest|SupplierPaymentApiTest|BankReconciliationAuditEventTest|BankReconciliationCarryForwardTest'`
  **30 passed / 349 assertions**, exit code 0, MariaDB 10.4.32.
- PHP syntax checks passed for both modified test files. `git diff --check` passed; Git reported the existing CRLF-to-LF warning for `PurchaseInvoiceApiTest.php`.

## Acceptance limits

- This is local MariaDB **10.4.32** evidence only; MariaDB **10.11** remains unverified for the current uncommitted tree.
- No independent-process concurrency suite was run. Windows runtime lacks `pcntl`; CI's Linux MariaDB 10.11 concurrency group remains the relevant gate.
- No populated production-like upgrade, rollback/data-preservation, browser E2E, responsive/accessibility test, live bank connector or business UAT was performed.
- Tax, FX, discount, landed-cost and inventory valuation-to-GL behavior remain outside this test's coverage.
- Purchasing/AP remains **PARTIAL** and is not production-ready.

## Safety and repository state

- Operational database `erp_single` was not targeted by the migration or test commands.
- The isolated audit schema remains present pending explicit cleanup approval; do not use it for application work.
- Branch remains `feat/purchasing-ui-ux-credit-settlement`, HEAD `940074f`. Existing local changes were preserved. No branch switch, commit, push, merge, reset, clean or stash.
