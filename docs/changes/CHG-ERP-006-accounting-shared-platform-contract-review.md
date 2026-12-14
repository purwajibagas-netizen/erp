# CHG-ERP-006 — Accounting Shared Platform Contract Review

- Date: 2026-12-14
- Status: VERIFIED CODE-LEVEL REVIEW (bounded to files listed below)
- Baseline: `main` at review time
- Related: CHG-ERP-004 Accounting Core Technical Contract; CHG-ERP-005 Accounting Integration Readiness
- Scope: inspect concrete middleware/service/model/migration/test behavior to identify exact reuse contracts and gaps.

## 1. Findings

### 1.1 Idempotency middleware — reusable, but not an accounting source identity

Inspected:
- `backend/app/Http/Middleware/IdempotencyMiddleware.php`
- `backend/tests/Feature/MariaDbIdempotencyClaimConcurrencyTest.php`

Observed behavior:
- Requires `Idempotency-Key` header of 8–128 characters and an authenticated actor.
- Request scope is actor ID + HTTP method + route name (or path fallback).
- Request payload fingerprint is SHA-256 of raw request body.
- Claim, downstream request execution, and successful response snapshot are enclosed in one database transaction.
- Duplicate same-key/same-payload request replays stored successful response.
- Same key with a different payload returns HTTP 409.
- Incomplete legacy claim can be reclaimed after five minutes.
- Successful 2xx/3xx responses are cached; responses outside that range remove the key record.
- TTL is 24 hours; expired keys may be reused in place.
- MariaDB/MySQL concurrency tests exercise independent-connection waiting and rollback after process termination.

Accounting implications:
- This protects a retried HTTP command within a user/route scope; it is not the durable accounting uniqueness constraint.
- A posting can be initiated by outbox/queue/CLI or another actor and therefore needs its own source-event identity.
- A 24-hour request-key lifetime is not an adequate lifetime for permanent financial duplicate prevention.
- Accounting still needs a database-enforced unique key for the business effect, e.g. source event + posting purpose/version (exact key definition pending design), plus conflict detection for semantically different payloads.
- Do not rely solely on middleware for journal uniqueness.

### 1.2 Transactional outbox — durable dispatch with at-least-once delivery characteristics

Inspected:
- `backend/app/Models/OutboxMessage.php`
- `backend/app/Console/Commands/PublishOutboxMessages.php`
- `backend/tests/Feature/OutboxPublisherTest.php`
- `backend/tests/Feature/MariaDbIdempotencyClaimConcurrencyTest.php` (transaction rollback probe)

Observed behavior:
- Outbox model stores event ID/type, aggregate type/ID, payload, occurrence/availability timestamps, attempt count, published timestamp and last error.
- Publisher selects due unpublished rows, claims each row under a transaction and row lock, increments attempts, and schedules an initial retry window.
- Event dispatch happens after the claim transaction; success is then marked published.
- Exceptions record last error and schedule exponential retry, capped at one hour; command reports failure when any event fails.
- Tests verify dispatch, event ID propagation, published marker and that idempotency/outbox writes roll back together in the process-termination probe.

Accounting implications:
- A crash after event dispatch but before setting `published_at` can cause redelivery. Consumers must be idempotent.
- Publisher does not show a dead-letter/terminal-failure state or maximum-attempt cutoff in the inspected implementation.
- The outbox is a delivery mechanism, not the accounting ledger and not proof that a journal was committed.
- Journal persistence and its source-effect uniqueness must be atomic. A journal-posted event should be emitted from the same transaction as journal posting; downstream consumers must deduplicate by stable event identity.
- Operational monitoring/alerting for repeatedly failing messages remains to be verified.

### 1.3 Document numbering — transaction-bound and lock-based

Inspected:
- `backend/app/Services/DocumentNumberService.php`
- `backend/app/Models/DocumentSequence.php`
- `backend/database/migrations/2026_12_13_080000_create_document_sequences_table.php`
- `backend/database/migrations/2026_12_13_090000_add_financial_year_scope_to_document_sequences.php`
- `backend/database/migrations/2026_12_13_100000_enforce_document_sequence_scope_uniqueness.php`
- `backend/tests/Feature/DocumentNumberServiceTest.php`

Observed behavior:
- Caller must own an active database transaction.
- Document date must belong to exactly one Financial Year.
- Active sequence is selected by document type and financial year; branch-specific sequence takes precedence over global sequence.
- Sequence row is selected with `lockForUpdate`, incremented, and returned as prefix/period/padded counter.
- Reset policy must be `year`; period format supports year, month or none.
- Unique indexes normalize nullable branch and financial-year scopes with generated virtual columns.
- Tests cover fiscal-year boundary, backdating, branch precedence, global fallback, missing/overlapping fiscal years, duplicate sequence scope and transaction requirement.

Accounting implications:
- Reuse the service for journal numbering only after the journal document type and branch/global numbering policy are approved and the sequence is configured for each financial year.
- Allocate number in the same transaction as journal posting so rollback retains number allocation consistency.
- This allocator does not enforce financial-period status, posting authorization, journal balance or source idempotency.
- The service's branch fallback behavior is a business-visible numbering choice; confirm that it matches the approved journal numbering policy.

### 1.4 Financial period — master model is not a posting lock

Inspected:
- `backend/app/Models/FinancialPeriod.php`
- `backend/routes/api.php` (route composition)

Observed behavior:
- Model exposes financial year, period code, start/end dates, status, closed_at and closed_by.
- The inspected API route composition includes FinancialYearController for organization financial-year/period master management.
- No Accounting posting route or centralized close/reopen posting boundary is present in the inspected route file.
- The model alone does not establish immutable close history, close checklist, permissioned reopen, or serialization between period close and journal posting.

Accounting implications:
- Build a dedicated posting-period guard in the Accounting domain.
- Period status validation and journal insert must be concurrency-safe relative to close; a read-then-write check without a shared lock/transaction boundary is insufficient.
- Close/reopen must be explicit commands with authorization, reason and audit record; do not treat a generic status patch as an accounting close workflow.
- Exact period migration/controller implementation and all mutation routes still require a separate full review before code changes.

## 2. Consolidated reuse decision

| Capability | Decision |
|---|---|
| Request ID | Reuse for logs and API correlation; persist correlation reference where needed |
| Idempotency middleware | Reuse for HTTP retry UX; add accounting-level durable unique source-effect constraint |
| Outbox | Reuse for post-commit integration delivery; assume possible redelivery and require idempotent consumers |
| DocumentNumberService | Reuse inside posting transaction after numbering policy/configuration approval |
| FinancialPeriod model/master API | Reuse as period reference only; add posting/close concurrency contract |
| Workflow | Optional integration after DEC-009 approval policy; do not assume mandatory workflow for every journal |

## 3. Required implementation changes before first journal post

1. Define accounting posting identity and database unique constraint independent of the 24-hour HTTP idempotency cache.
2. Define journal/outbox atomic transaction and event consumer deduplication.
3. Define outbox operational policy for repeated failures (monitoring, alerting and any dead-letter handling) before production use.
4. Approve journal document type, branch/global sequence policy and configure fiscal-year sequences.
5. Design period close and journal posting around a common locking strategy.
6. Approve permissions, audit requirements, precision/rounding and base currency.
7. Test all critical races on MariaDB 10.11, not SQLite alone.

## 4. Not changed / not claimed

- No application code, migration, API, permission, frontend behavior or configuration was changed.
- No journal/COA schema was implemented.
- No accounting event mapping or debit/credit mapping was approved.
- No test suite, CI, database migration, concurrency test, browser UAT or production check was run for this documentation change.
- Review is bounded to the files listed; it is not a complete audit of every listener, scheduler, migration, audit logger or financial period mutation path.
