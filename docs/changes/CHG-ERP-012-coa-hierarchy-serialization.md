# CHG-ERP-012 — Serialize Chart of Accounts hierarchy mutations

## Problem
The COA API previously checked descendant relationships and then wrote `parent_id` without a shared serialization boundary. Two concurrent requests could each validate against a stale tree and jointly create a cycle. Creating a child concurrently with moving an ancestor also needs to participate in the same serialization protocol.

## Change
- Add a persistent singleton mutex row in `chart_of_account_hierarchy_locks`.
- Acquire the row with `SELECT ... FOR UPDATE` inside the same database transaction before any API operation that adds or changes a parent-child edge.
- Perform descendant validation and the corresponding write while holding that mutex.
- Include child-account creation with a non-null `parent_id` in the same protocol; otherwise a concurrent create could bypass a move operation's hierarchy check.
- Root-account creation and non-hierarchy field updates do not acquire the hierarchy mutex.

## Concurrency contract
All code paths that mutate `chart_of_accounts.parent_id` or create a row with a non-null `parent_id` must acquire this mutex first, using the same database connection and transaction. Future importers, jobs, commands, and services must use the same boundary. Direct SQL or Eloquent writes outside this protocol are not protected.

The mutex serializes API writers; it does not itself prove the runtime behavior. MariaDB 10.11 independent-connection tests are required for:
1. Two opposing re-parent operations that would create a cycle if both validated before either write.
2. Child creation racing with a parent move.
3. A rejected cycle leaves the original parent relation unchanged.
4. Transaction rollback releases the mutex for a subsequent writer.

## Scope and verification
- No COA account taxonomy, code policy, posting eligibility, journal, mapping, or accounting policy is changed.
- This PR does not claim a concurrency test pass, MariaDB runtime verification, CI pass, browser UAT, or production readiness.
- Existing application tests must run on SQLite and MariaDB 10.11; the true race scenarios require independent database connections/processes.
