# CHG-ERP-034 — MariaDB fresh-install migration validation

**Date:** 2026-12-16  
**Status:** FRESH INSTALL PASS ON LOCAL VERSION / CONCURRENCY VALIDATION INCOMPLETE

## Environment verified

- Local MariaDB server reports **10.4.32**. This is not MariaDB 10.11.
- PHP 8.2.12; `pdo_mysql` and `pdo_sqlite` are loaded.
- `proc_open` is available; `pcntl` is not available on this Windows runtime.
- The application `.env` selects MySQL database `erp_single`. Its migration status was inspected read-only; no migration or write operation was run against it during this validation.

## Fresh-install test

- Created a new isolated schema: `erp_single_migration_audit_20261216`.
- Ran `php artisan migrate --force --no-interaction` with the isolated schema selected through process environment overrides.
- All **61 migration files completed successfully** on MariaDB 10.4.32, including the timestamp-collision groups on 2026-12-14 and the inventory valuation, Purchase Return, Supplier Credit Note and Supplier Credit Settlement migrations.
- `php artisan migrate:status` on the isolated schema reported all migrations as Ran after the fresh-install run.
- This proves fresh-install execution on MariaDB 10.4.32 only. It does not prove MariaDB 10.11 compatibility or an upgrade from every historical deployment state.

## Concurrency attempt

- Prepared a temporary PHPUnit configuration targeting only the isolated schema and selected all `tests/Feature/MariaDb*Test.php` classes.
- The batch ran for 708.40 seconds and was manually interrupted after it stopped yielding useful output. PHPUnit ended with exit code -1 and only four progress dots; no final test summary was produced. Therefore **no concurrency pass count is claimed**.
- The environment lacks `pcntl`; test cases guarded by `pcntl_fork` cannot run here. `proc_open` is available, but the broader batch did not complete reliably in this Windows runtime.
- The interrupted batch left the disposable schema partially migrated (22 Ran / 46 Pending). The schema created solely for this audit was then dropped after the PHPUnit process stopped. The operational `erp_single` database was not targeted by the test configuration or cleanup.

## Findings

1. Fresh-install migration ordering, including same-timestamp migration names, succeeded on the local MariaDB 10.4.32 server.
2. Local MariaDB is older than the 10.11 target mentioned in the prior acceptance plan. A separate MariaDB 10.11 environment remains required before that acceptance gate can close.
3. Windows runtime lacks `pcntl`, so a Linux/CI runner with MariaDB 10.11 and the required process extensions is needed for the full independent-process concurrency suite.
4. Migration upgrade-path testing, rollback/data-preservation testing and schema metadata audit are still open. No rollback was run against a populated database.

## Safety and cleanup

- No migration, truncate, rollback, test fixture or write command was run against `erp_single`.
- The temporary PHPUnit XML and temporary PHP probe scripts were removed.
- The audit-only database `erp_single_migration_audit_20261216` was dropped after the interrupted concurrency attempt.
- No application code, migration source, branch, commit or remote ref was changed by this validation.

## Acceptance

**Fresh-install MariaDB 10.4.32:** PASS (61/61 migrations).  
**MariaDB 10.11 compatibility:** NOT VERIFIED.  
**Independent-process concurrency:** INCOMPLETE / NO RESULT.  
**Upgrade path and rollback safety:** NOT VERIFIED.  
**Production readiness:** NOT ESTABLISHED.
