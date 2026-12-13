# CHG-ERP-005 — Accounting Integration Readiness Assessment

- Date: 2026-12-14
- Status: AUDIT RECORDED — implementation readiness only
- Branch baseline: `main` at the current default-branch snapshot inspected for this change.
- Related design: `CHG-ERP-004-accounting-core-technical-contract.md`
- Scope: map existing shared infrastructure and verified repository boundaries before Accounting Core implementation.

## 1. Executive result

The repository already contains reusable platform capabilities relevant to Accounting:
- API v1 request tracing via request-ID middleware and `X-Request-ID`.
- An idempotency middleware alias and existing idempotency use on transactional Sales, Purchasing, Inventory and Workflow routes.
- Shared outbox infrastructure and an outbox publisher foundation.
- Workflow definitions/versions/approval requests and approval actions.
- Fiscal-year-aware document numbering foundation.
- Organization masters for currencies, exchange rates, financial years and periods.

These capabilities reduce duplicated platform work, but they do not constitute an accounting posting engine. The inspected API route file exposes no Accounting/Finance route group for COA, journal, posting, GL, Trial Balance, AP/AR, receipts, payments or bank reconciliation. The Finance & Accounting registry remains NOT STARTED / DECISIONS PENDING.

## 2. Evidence observed

### 2.1 API composition and shared middleware

Inspected `backend/routes/api.php`:
- Authenticated API groups exist for Identity, Master Data, Sales, Purchasing, Workflow and Inventory.
- Sales Order create/update, reservation, Delivery Order create/post, Goods Receipt create, Purchase Order create/update and selected Workflow commands use the `idempotency` middleware alias.
- No Finance or Accounting route/controller import or route group was present in the inspected file.

Inspected `docs/DEVELOPMENT_REGISTRY.md`:
- API v1 request-ID middleware is registered; request IDs are added to log context and returned as `X-Request-ID`.
- Idempotency/outbox/workflow foundations are recorded as partially implemented with prior CI evidence tied to specific historical commits.
- Fiscal-year document numbering is recorded as implemented but still has verification/rollout gates.
- Financial periods currently have year/period master APIs, but close/reopen and posting enforcement were not identified in the registry's audit notes.
- Finance & Accounting is recorded as not started / decisions pending.

### 2.2 Reuse boundary

| Existing capability | Reuse for Accounting | What must still be designed/verified |
|---|---|---|
| Request ID / correlation | Carry request correlation into posting logs, source links and audit records | Verify exception-path propagation and ensure correlation IDs are persisted where required |
| Idempotency middleware / records | Protect posting command endpoints against client retries | Define source-event identity, posting-purpose scope, database uniqueness, payload-conflict behavior and concurrent duplicate tests |
| Transactional outbox | Publish journal-posted events after commit when asynchronous consumers are needed | Verify exact transaction API, publisher retry semantics, consumer idempotency and failure/dead-letter operations |
| Workflow approval | Potentially approve COA changes, journals, reversals or period reopen | Do not assume workflow is mandatory; define approval matrix and thresholds under DEC-009 |
| Document numbering | Allocate journal/document numbers with approved scope | Verify allocator service/API contract, numbering policy, fiscal-year boundary, branch/global scope and MariaDB concurrency |
| Currency / exchange-rate masters | Resolve configured base/foreign currency and historical FX | DEC-002 remains open; verify rate direction, effective-date selection, precision and rounding contract |
| Financial year/period masters | Resolve posting period | Period close/reopen, lock strategy and posting-vs-close race controls are not established by master CRUD alone |

## 3. Accounting implementation gaps that remain

The following remain implementation scope, not merely integration configuration:
1. COA persistence, hierarchy/validation, posting eligibility and permissions.
2. Journal header/line persistence, balanced-base-currency validation and lifecycle.
3. Centralized posting application service and approved effective-dated account mappings.
4. Source event registry/links and unique idempotency semantics for accounting effects.
5. Immutable posted journals and controlled reversal/correction.
6. Atomic financial-period enforcement and close/reopen controls.
7. GL and Trial Balance read models/APIs and source drill-down.
8. AP/AR open items and payment/receipt allocation.
9. Cash/bank transactions, transfers and reconciliation.
10. Operational source integrations, beginning with a separately approved accounting treatment for each event.

## 4. Important non-equivalences

- Idempotency middleware does not by itself prove accounting-level uniqueness. A source document may legitimately produce multiple distinct accounting effects, while one effect must never be posted twice.
- An outbox event is not a journal. It is a delivery mechanism; journal invariants must be enforced in the accounting database transaction.
- Financial Period CRUD is not period-close enforcement. Posting and close must share a concurrency-safe boundary.
- Document numbering is not a posting service. Number allocation must be integrated without allowing gaps/retries to duplicate accounting effects or bypass period controls.
- Existing Goods Receipt stock posting is not evidence of inventory valuation or accounting accrual. Do not add a journal to GR until the business event trigger, recognition policy, valuation source and account mapping are approved.
- Workflow availability does not authorize an assumed approval threshold or approver.

## 5. Recommended implementation gates

### Gate A — decisions and contract
- Approve/amend CHG-ERP-004.
- Resolve DEC-002 base currency.
- Resolve the accounting-relevant parts of DEC-003 tax policy and DEC-009 approval authority.
- Approve COA taxonomy, journal numbering, precision/rounding, reversal-period policy and period close/reopen authority.
- Keep DEC-001 costing unresolved; do not implement inventory valuation postings until the costing method and valuation contract are approved.

### Gate B — code-level design verification
Before migration work, inspect and document exact contracts for:
- Idempotency middleware, key storage, retention and replay response.
- Outbox schema, dispatch lifecycle, retry/backoff and consumer deduplication.
- Document sequence allocator and its transaction/locking semantics.
- FinancialPeriod model/controller/schema, and authorization conventions.
- Audit logging and permission naming conventions.
- MariaDB 10.11 behavior for unique constraints, locking and transactional races.

### Gate C — first vertical slice
After approvals, implement COA and manual journal draft/post/reversal before operational source mappings. The first posting tests should prove balanced journals, base currency handling, period lock, immutability, idempotent replay, conflicting payload rejection, concurrent duplicate prevention, reversal traceability and branch authorization.

### Gate D — first operational integration
Only after the Accounting Core gates pass, select one approved source event and document its recognition timing, accounting mapping, tax effect, valuation basis, reversal and reconciliation. Goods Receipt is not automatically the first journal event merely because its stock posting exists.

## 6. Verification boundary

This assessment is based on the current `main` API route file and Development Registry content inspected on 2026-12-14. It is not a complete line-by-line review of every middleware, model, migration, service or test implementation. The registry records prior implementation evidence, but those historical CI runs are not current-head verification.

Documentation only. No application code, schema, migration, API, permission or frontend behavior changed. No tests, CI, migration, concurrency test, browser UAT or production verification was run for this change.
