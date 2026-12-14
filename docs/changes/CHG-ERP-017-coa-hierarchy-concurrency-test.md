# COA Hierarchy Concurrency Test — Implementation Note

## Scope

CHG-ERP-017 adds a dedicated process-level regression test for the opposing-parent-move race. It exercises the existing ChartOfAccountController update method and the same hierarchy mutex used by the API. It does not refactor the production mutation boundary.

## Test isolation

- The test is tagged with PHPUnit group mariadb-concurrency and is excluded from the ordinary test-suite pass.
- The MariaDB CI job runs the ordinary suite first, rebuilds its dedicated test schema with migrations, then runs only this group.
- The concurrency test deliberately does not use RefreshDatabase. Its fixtures are committed before workers are forked.
- Each worker disconnects and purges the inherited Laravel database connection, reconnects to MariaDB, loads its own actor, and invokes the controller.
- A socket barrier releases both workers together. Worker responses and exit statuses are collected by the parent test process.

## Implemented scenario

Two root accounts A and B are created. Two independent workers concurrently request A.parent = B and B.parent = A. Exactly one request must return HTTP 200 and the other HTTP 422. The final persisted graph must contain exactly one of the two possible parent edges and no cycle.

## Verification limits

This test covers one high-value race only. It does not yet cover child creation versus parent movement, rollback injection while holding the mutex, missing-mutex behavior, migration rollback, worker crash cleanup, or browser UAT.

The test has been authored but must not be described as passing until the dedicated MariaDB CI job completes successfully on the current PR head. A simultaneous start barrier creates competing operations but does not prove a deterministic interleaving at a particular instruction boundary.

The direct controller invocation exercises the controller's production transaction and mutex path, but does not exercise HTTP middleware, Sanctum authentication, route model binding, or the browser UI. Those remain separate coverage/UAT concerns.
