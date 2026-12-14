# CHG-ERP-010 — General Journal and COA Account Mapping Contract

- Date: 2026-12-14
- Status: Proposed contract; requires accounting-owner review before schema/application implementation
- Related: CHG-ERP-004, CHG-ERP-005, CHG-ERP-006, CHG-ERP-007, CHG-ERP-008, CHG-ERP-009
- Scope: General Journal account selection and configurable source-to-COA posting mappings. This change defines a contract only; it does not implement journals, posting rules, or operational integrations.

## 1. Requirement

The General Journal must use the company COA as its authoritative account catalogue. It must also support explicit, auditable mappings from approved operational source events to COA accounts. These are two related but distinct capabilities:

1. Manual journal lines select a valid posting account from COA.
2. Automated journal generation resolves source-event debit/credit legs through configured mapping rules.

A journal line's account selection is not a substitute for source-event mapping. Conversely, automated mapping must produce ordinary journal lines under the same centralized posting boundary and validation rules as manual journals.

## 2. Manual General Journal to COA mapping

- Each journal line references exactly one COA account by immutable account ID; account code/name are display snapshots only if the approved journal schema requires snapshots.
- Only active, posting-enabled leaf accounts may be selected for a new draft or posted journal. Grouping accounts with children are not postable.
- The backend revalidates account existence, company scope, active state, leaf/posting eligibility, and authorization on save and again at posting.
- The UI account selector is searchable by code and name, shows hierarchy/class, and excludes non-postable accounts by default. UI filtering is not a security or integrity boundary.
- Journal lines carry debit or credit amounts according to the approved journal contract; a line cannot carry both positive debit and positive credit. Zero/negative amount policy and precision/rounding must be resolved in the monetary contract.
- A journal must balance in its journal currency before posting. Base-currency conversion and rounding remain blocked by DEC-002 and related monetary policy.
- Posted journal lines and their account references are immutable. Corrections use an approved reversal/correction flow; do not edit or delete posted effects.

## 3. Automated source-event account mapping

Introduce a dedicated mapping configuration concept (logical name: Account Posting Mapping; final table/API names remain subject to repository conventions and schema review). It maps a typed business event to one or more journal legs.

A mapping definition should identify:
- source event type and version;
- mapping purpose / accounting effect (to distinguish different effects from the same source document);
- debit or credit side;
- target COA account;
- optional, explicitly approved resolution dimensions such as branch, product category, warehouse, tax treatment, or business-partner class;
- effective-from/effective-to dates and active state;
- priority or specificity rule where multiple candidates could match;
- required/optional status and deterministic fallback behavior;
- mapping version and audit metadata.

Do not introduce arbitrary free-form expressions or executable scripts as mapping rules. Resolution must be deterministic, validated, permission-controlled, and explainable.

### 3.1 Resolution precedence

The eventual resolver must use a documented, deterministic specificity order. A more specific dimension match may override a general mapping only when the precedence is explicitly configured and tested. Ambiguous matches must fail closed; never select an arbitrary first row.

If a required mapping is absent, inactive, outside its effective date, points to a non-postable account, or matches ambiguously, posting must fail with an actionable validation error. It must not silently post to a suspense/default account unless such behavior is separately approved and explicitly configured.

### 3.2 Source and effect identity

Each generated journal must preserve source type, source ID, source event ID/version, and mapping version (or equivalent immutable provenance). A unique database constraint must prevent the same source effect from being posted twice, independently of HTTP idempotency-key TTL.

One source document may legitimately create multiple distinct accounting effects (for example, receipt accrual and later invoice recognition); therefore uniqueness must include a stable effect/purpose identity, not merely source document ID.

The resolver must be invoked inside the centralized accounting posting boundary. It must not be duplicated in individual operational controllers.

## 4. Initial event catalogue — candidates, not approved mappings

The following event families are candidates for later, individually approved integration slices. This table does not prescribe debit/credit accounts or assert that each event is currently supported by source code.

| Domain | Candidate source event / effect | Mapping decision boundary |
|---|---|---|
| Purchasing | Goods Receipt posted | Inventory recognition / receipt accrual policy; costing and valuation blocked by DEC-001; no automatic account pair assumed |
| Purchasing | Purchase Invoice posted | AP recognition, tax and GR/IR treatment; DEC-003 and invoice-match policy required |
| Purchasing | Supplier Payment posted | AP settlement and cash/bank account selection; payment allocation and bank model required |
| Purchasing | Purchase Return posted | Return disposition, supplier credit/settlement, tax and inventory valuation policy |
| Sales | Sales Invoice posted | Revenue, receivable, tax and any required cost recognition; DEC-003 and DEC-001 apply |
| Sales | Customer Receipt posted | AR settlement and cash/bank account selection; allocation rules required |
| Sales | Sales Return posted | Revenue reversal/contra-revenue, tax, refund/credit and stock disposition policy |
| Inventory | Approved stock adjustment | Adjustment reason, valuation and approval policy; DEC-001 applies |
| Finance | Manual General Journal posted | Direct COA account references; balanced-entry and permission controls |

A mapping is not ready merely because an event name exists. Each event needs an approved source lifecycle, amount basis, currency/tax treatment, recognition timing, reversal behavior, branch/dimension behavior, and acceptance tests.

## 5. Posting and audit invariants

- All manual and automated journals pass through one centralized posting service.
- The posting transaction validates journal state, account eligibility, balanced debit/credit totals, financial period, source/effect uniqueness, and numbering policy.
- Journal header/lines, source-effect link, audit record, and outbox event commit atomically where the approved architecture requires them.
- Period close and posting must share a MariaDB-safe lock protocol; FinancialPeriod CRUD status alone is not a posting guard.
- Outbox consumers must tolerate at-least-once delivery; outbox delivery is not the accounting ledger.
- Mapping changes are effective-dated/versioned and audited. Existing posted journals retain the mapping version and account references used at posting.
- Mapping edits must not rewrite previously posted journals. Reprocessing requires a separately authorized reversal/correction and new source effect.
- Branch and warehouse scope are validated against the actor and source transaction; COA itself remains company-wide.

## 6. Proposed logical data model (not final physical schema)

Logical records to evaluate during schema design:
- Account Posting Mapping header/version;
- Account Posting Mapping Rule / journal leg;
- source-event/effect identity link;
- immutable mapping-version reference on the posted journal/source link.

Do not create duplicate account master records or store account code strings as the authoritative foreign key. Prefer FK to COA account ID. Add unique constraints for mapping identity/version and source-effect identity after exact dimensions and database semantics are agreed.

## 7. Permissions and UI surface

Proposed permission families, subject to existing permission naming conventions and authorization audit:
- `accounting.journals.view`
- `accounting.journals.manage`
- `accounting.journals.post`
- `accounting.mappings.view`
- `accounting.mappings.manage`

UI scope:
- General Journal list, draft editor, line-level searchable COA selector, validation feedback, posting confirmation and immutable posted detail.
- Account Mapping workspace with source event/effect, effective dates, dimensions, debit/credit legs, target account, active/version status and audit history.
- Preview/explain-resolution capability before activation or posting, showing matched rule and resulting journal legs without posting.
- No UI may permit editing posted journals or bypassing server-side mapping/account validation.

## 8. Acceptance gates before implementation

1. Approve COA taxonomy, account code conventions, leaf/posting behavior and control-account policy from CHG-ERP-009.
2. Resolve DEC-002 and monetary precision/rounding/conversion policy for journal totals.
3. Approve source-event lifecycle and accounting treatment one event at a time; DEC-001 blocks valuation-dependent inventory events, DEC-003 blocks tax-dependent events, DEC-004 blocks automated three-way-match assumptions, and DEC-009 blocks unspecified approval thresholds.
4. Approve mapping dimensions, specificity precedence, effective-date overlap policy, fallback behavior (default fail-closed), versioning and maker/checker requirements.
5. Confirm journal numbering and FinancialPeriod close/post concurrency contract.
6. Verify current repository routes, permissions, audit conventions and schema before implementation; do not infer from menu placeholders.
7. Add functional, authorization, duplicate/concurrency, ambiguous-match, missing-mapping, effective-date, immutable-history, reversal, and MariaDB 10.11 tests.

## 9. Explicit non-goals

- No default account codes or debit/credit account pairs are seeded by this change.
- No automatic Goods Receipt, invoice, payment, return, tax, inventory valuation, payroll or fixed-asset posting is authorized.
- No account mapping is hard-coded into operational controllers.
- No suspense-account fallback, tax rate, base currency, valuation method, approval threshold, or financial statement classification is invented.
- No application code, migration, API, permission seeder, frontend, tests or CI changes are included.

## 10. Verification boundary

This is a documentation-only contract proposal. It has not been implemented or tested. Implementation must be split into reviewed vertical slices with repository evidence and test results recorded against the exact PR head.
