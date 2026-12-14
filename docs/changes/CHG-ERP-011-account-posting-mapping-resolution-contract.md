# CHG-ERP-011 — Account Posting Mapping Resolution Contract

- Date: 2026-12-14
- Status: Approved policy decision recorded; technical contract proposed; physical schema and application implementation require further review
- Related: CHG-ERP-009, CHG-ERP-010
- Scope: Define safe mapping-resolution behavior and implementation boundaries for automated journal generation.

## 1. Recorded owner decision

The accounting owner accepts the fail-closed recommendation:

- If a required mapping is missing, inactive, outside its effective period, points to an ineligible COA account, or resolves ambiguously, the accounting posting attempt must fail.
- The resolver must not silently substitute a suspense, clearing, default, or other fallback account.
- A suspense/clearing account may only be used when a separately approved, explicit mapping rule intentionally targets that COA account for a defined source event/effect. This is not a fallback.
- A failed mapping attempt must leave no partial journal posting, source-effect identity, or accounting outbox event committed. A diagnostic/audit record of the failed attempt may be recorded separately if the approved audit model supports it; it must not be mistaken for a posted accounting effect.
- Error responses must identify the source event/effect and the reason category (missing, inactive, out-of-date, ineligible account, or ambiguous) without exposing sensitive data.

This decision confirms the default fail-closed behavior already proposed in CHG-ERP-010. It does not approve any debit/credit account pairs.

## 2. Resolution input and output contract

The resolver is a domain service called only by the centralized accounting posting boundary. Operational controllers must not implement their own mapping lookup.

Minimum logical input:
- source event type and schema/version;
- immutable source document ID and source event/effect identity;
- accounting effect/purpose identifier;
- event effective/recognition date used for mapping validity;
- approved context dimensions supplied by the source (only after each dimension is approved);
- currency and monetary basis references needed by the journal contract (subject to DEC-002 and monetary policy).

Minimum logical output:
- resolved mapping rule/version identifiers;
- ordered journal legs, each with side (debit/credit), COA account ID and approved dimension/provenance;
- resolver trace explaining which rule matched and why;
- source/effect identity used for duplicate protection.

The resolver must not calculate accounting amounts, tax, inventory valuation, exchange rates, or recognition timing from undocumented assumptions. Those values must be supplied by the approved source-event contract or a separately approved accounting calculation service.

## 3. Required resolution algorithm

The implementation must follow these stages in order:

1. Validate the source event type/version and effect identifier against an explicitly enabled event catalogue.
2. Validate the source event is in an eligible business lifecycle state and its recognition date/context are authoritative.
3. Load mapping rules that match the event type, effect, active state, and effective date.
4. Apply only the approved dimension-matching and precedence policy. Do not infer specificity from database row order.
5. Require exactly one valid mapping configuration for each required journal leg after precedence is applied.
6. Validate every target COA account exists, is active, is a postable leaf, and is permitted for the accounting scope.
7. Validate the resolved leg set is structurally complete under the approved event/effect contract.
8. Pass the resolved legs to the centralized posting service, which independently validates journal balance, period, source/effect uniqueness, account eligibility and transaction invariants.
9. Persist the journal, immutable source/effect link, mapping-version provenance, audit record and required outbox event atomically within the approved transaction boundary.

Any failure before commit aborts the posting transaction. No partial legs may be posted.

## 4. Logical data model — design candidates, not approved physical schema

Evaluate the following logical entities during repository/schema review. Names and normalization are provisional.

### 4.1 Mapping definition/version
- stable mapping identity;
- source event type and schema version;
- accounting effect/purpose;
- mapping version;
- active state;
- effective-from and effective-to;
- approval/activation metadata;
- created/updated actor and timestamps.

### 4.2 Mapping rule / journal leg
- mapping version foreign key;
- debit/credit side;
- target COA account foreign key;
- explicit match dimensions and normalized values;
- required/optional leg indicator only if the event contract supports optional legs;
- deterministic rule priority/specificity metadata only after precedence is approved.

### 4.3 Source accounting effect identity
- source type and immutable source ID;
- source event ID/version;
- effect/purpose identifier;
- resulting journal ID;
- mapping version used;
- unique identity constraint preventing duplicate posting of the same effect.

The physical model must avoid storing account code/name as the authoritative account reference. Use the COA account ID. Posted journals retain the exact mapping version and COA account references used; later mapping edits cannot rewrite historical postings.

## 5. Decisions still open — implementation blockers

The following are not decided by the fail-closed approval and must not be invented:

| Decision | Required owner decision |
|---|---|
| Mapping dimensions | Which dimensions are allowed for each event/effect (e.g. branch, warehouse, product category, tax treatment, partner class), including mandatory/optional behavior. |
| Specificity precedence | Exact deterministic order when general and dimension-specific rules both match; whether explicit numeric priority is permitted and how ties are handled. |
| Effective-date overlap | Whether overlapping versions are prohibited at write time, allowed for different dimensions, or resolved by a formally defined precedence. |
| Maker-checker | Whether create/edit/activate/deactivate requires separate preparer and approver roles; emergency change policy if any. |
| Version activation | Whether activation is immediate or scheduled; whether a mapping version may be backdated; how retroactive corrections are authorized. |
| Event contracts | Approved source lifecycle, recognition date, amount basis, currency, tax, reversal and branch behavior for each event/effect. |
| Journal monetary policy | Base currency, precision, rounding and exchange-rate policy (DEC-002). |
| Accounting treatment | Inventory costing (DEC-001), tax (DEC-003), three-way match (DEC-004), and approval thresholds (DEC-009) where relevant. |
| Period concurrency | Exact lock/transaction protocol shared by period close and journal posting. |

Until these decisions are approved, do not create a production mapping catalogue, seed mapping rows, or enable automatic operational postings.

## 6. Failure taxonomy and operational behavior

The application should expose stable machine-readable error codes (final naming subject to API conventions) for:
- `MAPPING_NOT_CONFIGURED`
- `MAPPING_NOT_ACTIVE`
- `MAPPING_OUTSIDE_EFFECTIVE_PERIOD`
- `MAPPING_AMBIGUOUS`
- `MAPPING_TARGET_ACCOUNT_INELIGIBLE`
- `MAPPING_EVENT_NOT_ENABLED`
- `SOURCE_EFFECT_ALREADY_POSTED`

The API must not return a successful posting response when any required mapping leg is unresolved. Retrying an unchanged request must not create a duplicate effect. A corrected mapping does not automatically replay a failed source event; replay must use an explicit, authorized retry/reprocessing workflow with durable source/effect identity and audit.

## 7. Verification requirements before implementation acceptance

- Unit tests for each failure category and successful deterministic resolution.
- Tests for active/inactive and effective-date boundaries.
- Tests for missing, ambiguous, overlapping and tied rules after the owner-approved precedence policy exists.
- Tests for inactive, grouping, missing and cross-scope COA targets.
- Tests proving no journal, source-effect link or outbox event is committed on resolution failure.
- Duplicate/concurrency tests proving one source/effect can be posted at most once under MariaDB 10.11.
- Tests proving historical posted journals retain their original mapping version after later mapping changes.
- Authorization and maker-checker tests once permission policy is approved.
- Integration tests through the centralized posting service; do not test a resolver-only path as proof of end-to-end posting correctness.

## 8. Explicit non-goals

- No physical migration, model, API, resolver, UI, permission seeder or mapping seed data is implemented by this change.
- No default/suspense fallback is authorized.
- No debit/credit account pair or operational event posting is approved.
- No mapping dimensions, precedence, effective-date overlap policy or maker-checker workflow is inferred.
- No journal amount, tax, valuation, exchange-rate or recognition calculation is introduced.

## 9. Verification boundary

This is a documentation-only decision and technical contract. No application tests, CI, browser UAT, migration execution or production verification were performed by this change.
