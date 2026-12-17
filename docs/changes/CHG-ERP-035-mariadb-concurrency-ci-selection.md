# CHG-ERP-035 - MariaDB concurrency CI test selection (2026-12-16)

## Finding

The repository already contains `.github/workflows/ci.yml` with a MariaDB 10.11 service job. The job runs the general Laravel suite with `--exclude-group=mariadb-concurrency`, then runs `php artisan test --group=mariadb-concurrency` as a dedicated step.

Before this change, only three test classes were tagged with the `mariadb-concurrency` PHPUnit group. Thirteen `MariaDb*ConcurrencyTest.php` files existed, but most were not selected by the dedicated CI command. Their tests were therefore excluded from the MariaDB-specific run (and guarded/skipped in the SQLite job), leaving a material coverage gap.

## Change

- Added the PHPUnit `Group('mariadb-concurrency')` class attribute to all 13 `MariaDb*ConcurrencyTest.php` classes.
- Preserved the two existing Chart of Account hierarchy concurrency test classes in the same group.
- Kept the workflow configuration unchanged; the existing group commands now select the intended suite.

## Historical CI baseline (commit 940074f)

Read-only inspection of GitHub Actions run #1595 for commit `940074f` confirms the workflow used MariaDB 10.11.20. On that exact commit:

- The general MariaDB test step passed **163 tests / 1,017 assertions**.
- The dedicated `mariadb-concurrency` group passed **7 tests / 35 assertions**. These were the two Chart of Account hierarchy classes and the three document-number concurrency test methods.
- Other MariaDb concurrency classes were executed in the general MariaDB test step, not in the dedicated group, because they were not tagged yet.
- All three workflow jobs completed successfully.

This is historical evidence for commit `940074f`, not execution of the current uncommitted CHG-ERP-035 changes. The updated local group now discovers 22 test methods; the next CI run must confirm those 22 pass under MariaDB 10.11.
## Verification

- PHPUnit 11.5.58 `--list-tests --group=mariadb-concurrency` discovers 22 tests across the 13 MariaDB concurrency files and the 2 Chart of Account hierarchy classes.
- PHP syntax checks passed for all 13 `MariaDb*ConcurrencyTest.php` files.
- `git diff --check` passed; only existing line-ending normalization warnings were reported.
- The MariaDB 10.11 concurrency suite was not executed in this Windows session. Actual runtime pass/fail remains pending GitHub Actions/Linux execution.

## Scope and status

No CI workflow, database, migration, application service, branch, commit, or remote ref was changed. The operational database remains untouched. This change fixes test selection only; it does not claim that the MariaDB concurrency tests pass.

Status: **TEST DISCOVERY COVERAGE FIXED / MARIA DB RUNTIME VALIDATION PENDING**.