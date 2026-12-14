# CHG-ERP-014 — Financial Period Close and Journal Posting Lock Contract

- Date: 2026-12-14
- Status: Proposed technical concurrency contract; requires owner review before implementation
- Related: CHG-ERP-009, CHG-ERP-010, CHG-ERP-011, CHG-ERP-013
- Scope baseline: current repository source for FinancialYearController, FinancialPeriod, FinancialYear and organization routes.

## 1. Purpose

Define a single serialization rule so a financial period cannot be closed while a journal posting for that period is concurrently committing, and a posting cannot commit after a close operation has won the serialization point.

This contract is about concurrency and transaction boundaries. It does not decide accounting policy, period status vocabulary, authorization thresholds, reopening policy, or which operational events may post.

## 2. Verified current behavior and gap

The inspected source shows:
- `FinancialPeriod` contains `financial_year_id`, `period_code`, `start_date`, `end_date`, `status`, `closed_at` and `closed_by`.
- `FinancialYearController::storePeriod()` locks the parent financial-year row while checking duplicate period codes and overlapping date ranges.
- The organization API routes expose financial-year and period list/create endpoints.
- The inspected routes/controller do not expose a period close/reopen endpoint or a journal posting endpoint.
- The existing period-creation lock is not, by itself, a close-vs-post protocol because neither close nor posting currently uses a shared period-row lock in the inspected code.

This is a scoped review of the named source files, not an exhaustive repository-wide proof.

## 3. Proposed serialization primitive

Use the existing financial-period row as the common mutex for all state-changing operations that must be serialized against posting.

For every posting or close operation:
1. Resolve the target period from the accounting document date using an explicit, deterministic rule. Exactly one eligible period must match; zero or multiple matches fail closed.
2. Begin one database transaction on the same database connection used for journal persistence.
3. Lock the selected `financial_periods` row using `SELECT ... FOR UPDATE` (Laravel `lockForUpdate()`).
4. Re-read and validate the period and its parent financial year after acquiring the lock. Do not rely on a status/date value read before the lock.
5. Perform the permitted state transition or journal posting while retaining the lock.
6. Commit only after all required writes succeed; any failure rolls the transaction back and releases the lock.

The period row is the serialization point. Do not implement one lock protocol in the close controller and a different lock protocol in the posting service.

### 3.1 Journal posting transaction

Inside the transaction and while holding the period lock:
- Verify the document date is within the locked period's inclusive date range.
- Verify the period is in the owner-approved postable state.
- Verify parent financial-year state is compatible with posting under an explicitly approved policy.
- Validate journal balance, currency/precision policy and eligible COA targets.
- Enforce durable source/effect uniqueness.
- Persist journal header and lines, source/effect identity, mapping provenance (for automated journals), audit and outbox row atomically.
- Allocate any journal number within the same transaction so a failed posting does not consume a number.

The above is a target contract. The required journal tables/services do not yet exist in the reviewed implementation.

### 3.2 Period close transaction

Inside one transaction:
- Lock the same period row using the same lock order.
- Re-read the period state.
- Apply the owner-approved close preconditions and authorization.
- Change the period state and close metadata only after all preconditions pass.
- Commit the state transition while retaining the lock.

The close preconditions are intentionally not invented here. Candidate controls such as pending approvals, unposted operational documents, reconciliation completion, tax reporting, or period-end adjustments require explicit business decisions and separate contracts.

## 4. Concurrency outcome

The database row lock serializes close and posting:

| First transaction to acquire period lock | Required result |
|---|---|
| Posting acquires lock first | Posting validates open/postable state and commits or rolls back. Close waits; after acquiring the lock it re-reads state and applies close policy. |
| Close acquires lock first | Close applies approved close transition and commits. Posting waits; after acquiring the lock it re-reads state and must reject if period is no longer postable. |
| First transaction rolls back | Waiting transaction acquires lock and evaluates the last committed state; no uncommitted state is treated as authoritative. |

No pre-lock status check can authorize posting. The post-lock re-check is mandatory.

## 5. Lock ordering and deadlock controls

Adopt one global lock order for accounting writes. Proposed order:
1. financial period row;
2. source business record(s), in ascending stable primary-key order;
3. durable source/effect identity row or unique-key claim;
4. COA target rows in ascending account ID order if they must be locked;
5. journal sequence row;
6. journal/audit/outbox inserts.

This is a proposed order, not a statement of current implementation. Before coding, verify all involved operations can follow it. Where a source workflow must lock its source record first, redesign the boundary or document a single alternative order and apply it consistently; do not permit cycles between close, posting and source workflows.

Use bounded deadlock/serialization retries only around a transaction that is safe to replay. A retry must reuse the same durable source/effect identity and must never duplicate a committed journal.

## 6. Period resolution and date boundaries

- A posting date must resolve to exactly one period.
- A missing period or overlapping periods must fail closed.
- Period dates are inclusive, consistent with the current overlap checks.
- Do not infer that periods are calendar months or that a year necessarily contains twelve periods.
- Do not silently route an out-of-period posting to an adjacent period.
- Backdated posting, future-dated posting and adjustment-period handling remain owner decisions.

## 7. Reopen, reverse and correction

This contract does not authorize reopening a closed period. Reopen requires explicit role/approval policy, audit reason, and a concurrency rule using the same period lock.

A posted journal is not edited in place. Reversal/correction must use the approved immutable-journal contract and its own source/effect identity. Whether a reversal may post into a closed period or must use a later open period is an unresolved accounting policy decision.

## 8. Required invariants

1. Close and posting lock the same period row on the same database connection.
2. State is re-read after acquiring the lock.
3. Journal persistence and period validation are in the same transaction.
4. No journal writes commit if the period is not postable.
5. No close transition commits while a posting that already passed the shared lock protocol remains uncommitted.
6. A durable unique source/effect constraint prevents duplicates independently of HTTP idempotency keys.
7. Journal, source/effect identity, mapping provenance, audit and outbox writes are atomic.
8. All write paths (manual journal, automated source events, imports, jobs and administrative actions) call the same posting boundary.
9. No application controller or job may bypass the posting service.
10. Failure and retry behavior is deterministic and auditable.

## 9. Verification gates before implementation is accepted

Use MariaDB 10.11 as the required concurrency target:
- Close starts first and holds period lock; posting blocks, then fails after close commits.
- Posting starts first and holds period lock; close blocks until posting commits/rolls back, then evaluates the resulting state.
- Posting fails after journal header insert but before line/source/audit/outbox completion; all writes roll back.
- Two concurrent requests with different HTTP idempotency keys attempt the same source/effect; exactly one journal commits.
- Deadlock retry does not duplicate a journal or consume multiple document numbers.
- Date at period start and end resolves to that period; date outside all periods fails.
- Overlapping periods (including legacy/corrupt data) produce deterministic fail-closed behavior.
- Parent financial-year state change and period close/post behavior follow an explicitly approved lock protocol.
- Run the complete Laravel test suite and MariaDB CI; browser UAT is required after UI implementation.

No test is claimed as run by this document.

## 10. Owner decisions still required

- Canonical period and financial-year status values and transition graph.
- Whether financial-year closure is a separate operation and its interaction with period locks.
- Close preconditions and required reconciliations.
- Who may close/reopen and whether maker-checker is mandatory.
- Reopen policy and audit requirements.
- Backdated/future-dated journal and adjustment-period policy.
- Reversal/correction treatment for closed periods.
- Whether close must also block non-journal source document posting or only accounting journal posting.

## 11. Explicit non-goals

- No migration, schema, model, API, controller, service, middleware, permission or UI is added.
- No account mapping dimensions, precedence, COA defaults, account pairs, tax rates, base currency, costing method or approval thresholds are approved.
- No journal posting or period close behavior is implemented.
- No tests, CI, migration execution, concurrency verification, browser UAT or production verification are performed.

## 12. Source paths reviewed

- `backend/app/Http/Controllers/Api/V1/FinancialYearController.php`
- `backend/app/Models/FinancialPeriod.php`
- `backend/app/Models/FinancialYear.php`
- `backend/routes/api.php`
- `backend/app/Services/DocumentNumberService.php` (transaction/sequence context only)
