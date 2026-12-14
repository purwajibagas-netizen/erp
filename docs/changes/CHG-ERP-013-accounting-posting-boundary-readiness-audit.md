# CHG-ERP-013 — Accounting Posting Boundary Repository Readiness Audit

- Date: 2026-12-14
- Status: Technical audit; findings and implementation gates, not accounting-policy approval
- Related: CHG-ERP-009, CHG-ERP-010, CHG-ERP-011, CHG-ERP-012
- Repository baseline reviewed: current `main` source for organization-period, document numbering, idempotency and outbox components; COA API source reviewed from PR #21/#22 diffs.

## 1. Executive finding

The repository has useful shared infrastructure, but the reviewed components do not yet provide an accounting posting boundary. In particular, financial period CRUD/model state, HTTP idempotency, document numbering and transactional outbox are separate capabilities. None independently guarantees that period close and journal posting serialize against each other, that one source/effect creates at most one journal, or that a journal and its provenance/audit/outbox record commit atomically.

No accounting journal, mapping resolver, GL, AP/AR subledger or centralized accounting posting implementation was found in the reviewed source baseline. This is a scoped source review, not a claim that every repository file has been exhaustively searched.

## 2. Reviewed repository components

| Component | Observed implementation | Accounting implication |
|---|---|---|
| `FinancialYearController` | Creates non-overlapping financial-year ranges using a persistent `organization_date_range_locks` mutex row; creates periods under a locked parent financial-year row and rejects duplicate period codes/overlapping periods within that year. | Useful organization-calendar integrity. The inspected controller exposes creation/listing, not an accounting close/post mutual-exclusion protocol. |
| `FinancialPeriod` model | Stores `financial_year_id`, `period_code`, start/end dates, `status`, `closed_at`, `closed_by`. | State fields exist, but a model does not enforce posting authorization or serialize close against journal posting. |
| `FinancialYear` model | Stores name, start/end dates and status; has periods relation. | Year metadata exists; no accounting posting guard is provided by this model. |
| `DocumentNumberService::next()` | Requires caller-owned DB transaction; finds exactly one financial year containing document date; locks active document sequence row; allocates number. | Good sequence allocation boundary for document numbering. It checks financial year, not whether the accounting period is open or whether journal posting is allowed. |
| `IdempotencyMiddleware` | Scopes HTTP idempotency by actor, method and route; hashes request body; persists response snapshot in a transaction; TTL is 24 hours. | Protects HTTP retries within its key scope and TTL. It is not a durable source/effect uniqueness constraint for accounting. |
| `OutboxMessage` / `PublishOutboxMessages` | Outbox rows carry event identity/type, aggregate, payload, attempts and publication/retry state. Publisher claims a row under transaction/row lock, dispatches after that transaction, then marks published or schedules retry. | Delivery is at-least-once in failure windows; consumers must be idempotent. Outbox is a publication mechanism, not an accounting ledger. |
| COA API PR #21/#22 diffs | Company-wide COA table/model; account code uniqueness; self-parent hierarchy; active flag; five account types; API authorization and query validation. | COA master is a prerequisite only. The reviewed implementation does not include journal line persistence, period guard, mapping resolver or posting. |

## 3. Critical design gaps before accounting implementation

### 3.1 Period close and journal posting must share one lock protocol

The existing financial-year mutex protects year-range creation. The parent-year row lock protects period creation within a year. Neither is evidence of a common close/post protocol.

Before posting implementation:
- Define one authoritative lock target for a financial period (or another rigorously defined scope).
- Period close and journal posting must acquire the same lock in the same order.
- Posting must re-check period status and date eligibility after acquiring the lock, inside the posting transaction.
- Close must not mark a period closed while a posting transaction that passed an earlier unlocked check can still commit.
- Define reopen/reversal behavior and authorization separately; do not infer it from `status`, `closed_at`, or `closed_by` columns.

### 3.2 Durable source/effect uniqueness is still required

The HTTP idempotency middleware has actor+method+route scope and a 24-hour expiry. It cannot prevent a duplicate accounting effect submitted with a new key, by another actor, from another integration path, or after expiry.

The accounting schema must enforce a durable unique identity for each source/effect. The exact key should be designed from immutable source identity, source event/version where relevant, and effect/purpose. Duplicate attempts must resolve to the already-posted result or a stable conflict without creating another journal.

### 3.3 Atomic accounting transaction boundary

The posting transaction must atomically persist:
- journal header and lines;
- immutable source/effect link and unique identity;
- mapping-version provenance for automated effects;
- posting audit record;
- transactional outbox event, if publication is required.

Any failure must roll back all of the above. Outbox dispatch remains asynchronous and at-least-once; downstream consumers must be idempotent. A published event must never be treated as proof that the accounting journal itself is balanced or valid.

### 3.4 Document numbering is not a posting control

`DocumentNumberService` allocates sequence numbers under a caller transaction and checks exactly one containing financial year. Journal numbering may reuse the service only after the journal transaction has already passed the period guard. A sequence allocation must roll back with a failed posting; numbering must not be used to infer posting order or journal validity.

### 3.5 COA eligibility and hierarchy

The COA API diff checks hierarchy cycles on update and exposes an `isPostable()` helper based on active status and absence of children. The future posting service must independently enforce eligibility within the posting transaction. The helper alone is not a database invariant and does not settle concurrent changes that could turn a target into a grouping account while posting is in flight.

The COA implementation also needs an explicit policy for changing account type/normal balance or deactivating an account after historical postings exist. No such lifecycle policy is inferred by this audit.

## 4. Recommended implementation sequence

1. Complete COA Slice A review: execute PR #22 tests/CI; add MariaDB concurrency coverage for duplicate codes and hierarchy mutation; verify permissions and API behavior. Keep COA changes isolated from journal implementation.
2. Obtain owner decisions for mapping dimensions/precedence and unresolved DEC-001/002/003/004/009 dependencies where they affect event accounting.
3. Specify and test the period close/post lock protocol before enabling any journal posting.
4. Design durable journal/source-effect schema and unique constraints; define transaction and audit contract.
5. Implement manual General Journal draft/validation/post/reversal through one posting service.
6. Implement automated mapping resolution behind the same posting service only after owner decisions; retain CHG-ERP-011 fail-closed behavior.
7. Integrate operational event families one at a time with end-to-end MariaDB concurrency and rollback tests.

## 5. Required verification gates

- MariaDB 10.11 concurrent close-vs-post test proving no post can commit after close wins the shared lock.
- Concurrent duplicate source/effect posting test proving exactly one journal is committed.
- Failure injection at each write stage proving journal, source/effect identity, audit and outbox are all rolled back together.
- HTTP retry test plus a separate durable duplicate test using different idempotency keys/actors.
- Outbox duplicate-delivery test proving consumer idempotency.
- COA target deactivation/parent-child mutation concurrency tests against posting.
- Reversal tests proving posted journals are immutable and corrections are represented by linked reversing/correcting entries.
- Browser UAT for COA and General Journal workflows after UI exists.

## 6. Explicit non-goals

- This audit does not approve mapping dimensions, precedence, wildcard semantics, account pairs, tax treatment, costing, base currency, approval thresholds or financial close policy.
- It does not introduce a physical schema, migration, model, API, UI, journal service, resolver, permission or seed data.
- It does not authorize operational automatic postings.
- It does not claim tests, CI, browser UAT or production verification.

## 7. Source paths reviewed

- `backend/app/Http/Controllers/Api/V1/FinancialYearController.php`
- `backend/app/Models/FinancialYear.php`
- `backend/app/Models/FinancialPeriod.php`
- `backend/app/Models/DocumentSequence.php`
- `backend/app/Services/DocumentNumberService.php`
- `backend/app/Http/Middleware/IdempotencyMiddleware.php`
- `backend/app/Models/OutboxMessage.php`
- `backend/app/Console/Commands/PublishOutboxMessages.php`
- PR #21/#22: `ChartOfAccount` model, migration, controller, routes, permission seeder and API tests (reviewed from PR diffs).

## 8. Verification boundary

Documentation-only audit. No source code was changed by this change. No application tests, CI run, migration execution, concurrency test, browser UAT or production verification was performed.
