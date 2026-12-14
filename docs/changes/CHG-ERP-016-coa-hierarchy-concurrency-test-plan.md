# COA Hierarchy Concurrency Test Plan

## Status and scope

This document defines the verification design required before accepting the hierarchy mutex introduced by PR #28. It is a test plan, not evidence that concurrency behavior has been tested.

The current implementation serializes API hierarchy mutations through the singleton row in chart_of_account_hierarchy_locks. The controller acquires the row lock inside a database transaction before creating an account with a parent or changing an existing account's parent_id. Descendant traversal is performed after the lock is acquired.

The existing ChartOfAccountsApiTest uses Laravel's RefreshDatabase trait and covers sequential self-parent and descendant-cycle rejection, mutex seeding, child creation, and parent clearing. It does not create competing transactions or independent database connections.

## CI facts relevant to test design

The current CI workflow runs PHP 8.2 and enables the pcntl extension in both backend and MariaDB jobs. The MariaDB job uses MariaDB 10.11. The backend test configuration defaults to in-memory SQLite, while the MariaDB job overrides the connection to MariaDB.

The existing COA feature test uses RefreshDatabase. A concurrency test must not inherit an uncommitted fixture transaction and then fork workers that cannot see those fixtures. It must also avoid treating SQLite's locking behavior as proof of MariaDB row-lock semantics.

The current Composer development dependencies do not declare Symfony Process. Do not introduce a dependency or assume a process orchestration library exists without an explicit dependency decision.

## Required test architecture

1. Run the concurrency suite only against MariaDB (the CI MariaDB 10.11 job), and fail or explicitly skip with a clear reason when the required driver or process capability is unavailable. SQLite results must not be reported as concurrency evidence.
2. Use a dedicated test class that does not wrap the shared fixture setup in the RefreshDatabase per-test transaction pattern. Establish committed fixtures before starting workers and clean them deterministically after all workers have exited.
3. Each worker must establish its own independent database connection after process start. Do not reuse an inherited PDO connection across a fork.
4. Coordinate workers with deterministic barriers so the test proves overlap at the critical section rather than relying on timing sleeps. Capture each worker's outcome and exit status; always release/terminate and reap workers in teardown.
5. Exercise the real hierarchy mutation boundary. Prefer invoking the same application service/controller path used by production API writes. A test that manually locks the mutex in isolation is insufficient.
6. Assert both the resulting parent graph and the expected request outcomes. A passing test must prove that no cycle was committed, not merely that a lock query executed.
7. Isolate fixture account codes and clean up only rows created by the test. Do not run destructive database-wide cleanup against a shared CI schema.

## Mandatory race scenarios

### A. Opposing parent moves

Create two root accounts A and B. Concurrently request A.parent = B and B.parent = A. Exactly one operation may commit; the other must observe the committed hierarchy and reject the cycle. The final graph must be acyclic and contain exactly one parent edge between A and B.

### B. Child creation versus parent move

Create root accounts A and B. Concurrently create C under A and move A under C. The outcome must not permit A → C → A. Depending on lock acquisition order, one operation may succeed and the other must reject after reading the serialized hierarchy.

### C. Competing child creations / hierarchy updates

Run concurrent child insertions and parent changes against the same hierarchy mutex. Verify all successful edges are represented in the final graph and no cycle exists. This also verifies that the lock protocol is applied consistently to every supported mutation path.

### D. Rollback while holding the mutex

Inject a controlled failure after acquiring the mutex and before transaction commit. Verify the failed mutation leaves no account/parent-edge change and releases the lock so a subsequent independent operation can complete.

### E. Missing mutex row

Delete or isolate the singleton row in a dedicated test database fixture and verify hierarchy mutation fails closed. Restore fixture state during teardown. Never perform this against a shared or non-test database.

## Additional verification gates

- Verify migration up and down behavior for the mutex table and seeded singleton row.
- Verify lock wait behavior and transaction isolation against the exact MariaDB 10.11 CI service.
- Ensure every supported hierarchy write path uses the same mutex protocol. Controller-only protection does not cover future imports, jobs, commands, services, or direct database writes.
- Run the existing sequential COA feature tests and the full Laravel suite on SQLite and MariaDB after adding the dedicated tests.
- Record exact CI run IDs and commit SHA. A CI pass without the race scenarios is not a concurrency acceptance result.
- Browser UAT remains a separate acceptance gate for the COA UI/API workflow.

## Acceptance criteria

PR #28 must remain unaccepted until scenarios A, B, and D pass on MariaDB 10.11 with independent connections/processes, scenario E proves fail-closed behavior, migration rollback is verified, and the broader test suite passes. Scenario C should also pass before hierarchy mutation is exposed to additional write paths.

No accounting posting or General Journal implementation should rely on the hierarchy mutex until these gates are satisfied.

## Known limitations and open implementation choices

This plan does not prescribe a production service extraction or a particular worker harness. Before implementation, confirm how the repository bootstraps Laravel in child workers, how worker results and synchronization are transported, and how fixture cleanup is guaranteed after worker crashes. The current CI extension availability makes process-level testing feasible, but does not itself prove that the proposed harness is safe or deterministic.

The mutex currently protects controller paths only. Centralizing hierarchy mutation in a service is a recommended follow-up so imports, jobs, commands, and API controllers cannot independently reimplement or bypass the locking protocol. That refactor must preserve the current API contract and authorization boundary.