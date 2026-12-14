# Accounting — General Journal Requirements & Integration Mapping

- Date: 2026-12-14
- Source baseline: Dokumen Induk ERP Single Company v1.2; Pedoman Design UI/UX Frontend ERP Single Company v1.0; repository contract CHG-ERP-010.
- Status: Analysis/mapping baseline. Not approval of unresolved accounting policies or debit/credit account pairs.
- Scope: General Journal manual entry, journal lifecycle, centralized posting boundary, and source-to-accounting integration map.

## 1. Requirement traceability

| ID | Requirement | Implementation area | Acceptance evidence |
|---|---|---|---|
| JE-001 | Journal header and lines; every line references one COA account ID | Schema, Eloquent, API | FK integrity; line belongs to one journal; no authoritative account-code string |
| JE-002 | Only active, postable leaf COA accounts may be used | COA selector, request validation, posting service | Reject inactive, parent/group, missing, out-of-scope account on save and again on post |
| JE-003 | Journal must balance | Domain service, API validation, UI totals | Debit equals credit in required currency basis; reject unbalanced post |
| JE-004 | Journal date belongs to an eligible financial period | Period guard, posting service | Reject missing/closed period; period close and post serialized under same DB lock protocol |
| JE-005 | Draft lifecycle and controlled editing | API, state machine, UI | Draft editable only under permission; posted is read-only |
| JE-006 | Posting is atomic and idempotent | Central posting service, DB constraints | Concurrent/double requests create one accounting effect; rollback leaves no partial GL/source/audit/outbox state |
| JE-007 | Posted journal is immutable | DB/application policy, detail UI | Update/delete of posted header/lines rejected; correction uses reversal/correction |
| JE-008 | Reversal preserves provenance | Reverse command, source link, audit | Reversal references original; original remains unchanged; reversal itself balanced and posted through same guard |
| JE-009 | Source document/event is traceable | Source-effect link, detail drill-down | Source type/id/event/version/effect identity visible and queryable |
| JE-010 | Multi-currency lines preserve historical rate and base values | Monetary model, posting service | Foreign currency context/rate snapshots retained; base debit equals base credit; no latest-rate recalculation |
| JE-011 | Branch scope and actor authorization enforced server-side | Policies, query scopes, commands | Cross-branch IDOR and unauthorized post/reverse rejected |
| JE-012 | Numbering is unique and concurrency-safe | DocumentNumberService integration | Unique document number; sequence allocated within transaction under approved fiscal-year/branch policy |
| JE-013 | Audit and outbox are part of the posting boundary | Audit/outbox integration | Actor, time, entity, before/after, correlation ID; atomic event publication; retries do not repost |
| JE-014 | General Ledger and Trial Balance derive from posted effects | GL query/read model | GL drill-down to journal; Trial Balance totals reconcile to GL |
| JE-015 | Accounting UI follows transaction-page and accessibility standards | React page/components/styles | List and dedicated editor; labels/classes; keyboard/focus; responsive states; explicit actions |

## 2. General Journal lifecycle mapping

| Step | Actor / command | Preconditions | Result |
|---|---|---|---|
| Create draft | Accountant / create | journals.manage; branch scope; eligible period selection | Draft header and lines; no GL effect |
| Edit draft | Accountant / update | Draft only; journals.manage; version/concurrency guard | Draft recalculated and validated |
| Submit/approve | Workflow actor / workflow transition | Only if journal approval is enabled by approved policy | State transition from backend workflow; no implicit posting |
| Post | Authorized accountant / post | journals.post; eligible COA leaf accounts; balanced totals; open period; unique source effect; valid numbering | Atomic posted journal + GL effect + audit + outbox |
| Reverse | Authorized accountant / reverse | Posted original; reversal permission; eligible reversal period; reason/reference | New reversal journal; original immutable |
| Close period | Authorized accounting role / close | Reconciliation and closing preconditions; lock coordinated with posting | Period closed; normal posting rejected |

Approval is not assumed mandatory for every manual journal. The exact state machine and maker/checker policy must follow approved workflow configuration and DEC-009; do not invent thresholds.

## 3. Source-to-accounting integration map

The source document specifies the source modules and trigger events below. Account pairs are deliberately not hard-coded here. Each event needs a separately approved accounting treatment, amount basis, tax/currency handling, recognition timing, reversal rule, dimensions and acceptance tests.

| Source module / event | Trigger and accounting effect to resolve | Accounting output | Key dependencies / controls | Readiness |
|---|---|---|---|---|
| Sales — Sales Invoice posted | Invoice recognition: receivable, revenue, output tax; cost/inventory effect only where source lifecycle and valuation support it | Generated journals linked to invoice/effect | DEC-003 tax; DEC-001 costing; invoice lifecycle; duplicate prevention | Tax/cost portions blocked; event contract required |
| Sales — Customer Receipt posted + allocation | Cash/bank receipt and AR settlement; allocation is separate from receipt | Receipt journal and AR open-item allocation trace | Finance cash/bank; allocation <= outstanding; payment source uniqueness | Finance dependency |
| Sales — Sales Return / Credit Note | Reverse/adjust revenue, tax, receivable/refund and stock disposition as applicable | Reversal/credit journal linked to return and original invoice | DEC-003; inventory disposition/valuation; original source link | Policy required |
| Purchasing — Goods Receipt posted | Receipt accrual / inventory recognition, only per approved GR/IR and valuation policy | Inventory/receipt accrual journal | DEC-001 costing; PO/GR matching; stock ledger; idempotency | Blocked on valuation/treatment |
| Purchasing — Purchase Invoice posted | AP recognition, input tax, GR/IR clearing/expense or inventory recognition | Purchase invoice journal | DEC-003 tax; DEC-004 match tolerance; GR allocation and source invoice | Blocked on tax/matching policy |
| Purchasing — Supplier Payment posted + allocation | AP settlement and cash/bank movement | Payment journal and AP allocation trace | Finance cash/bank; allocation <= outstanding; payment uniqueness | Finance dependency |
| Purchasing — Purchase Return / Supplier Credit Note | Reverse supplier payable/tax/inventory or expense according to return | Return/credit journal | Original invoice/GR trace; tax and valuation policy | Policy required |
| Inventory — approved stock adjustment | Valuation delta by approved reason; no arbitrary cost | Inventory and adjustment effect journal | DEC-001 costing; reason/approval; stock ledger and valuation consistency | Blocked on costing |
| Inventory — transfer dispatch/receipt | Internal stock location/branch movement; accounting only if approved inter-branch accounting treatment requires it | Optional accounting effect; do not assume revenue/expense | In-transit ledger; branch dimensions; transfer identity | Treatment to confirm |
| Manufacturing — material issue / production output / variance | WIP capitalization, finished goods receipt, scrap/by-product and variance from actual cost | WIP/inventory/variance journals | DEC-001 costing; BOM vs actual usage; production order | Later wave |
| HR/Payroll — Payroll approved | Salary expense, payroll liabilities, withholding/tax/BPJS and payment lifecycle | Payroll journal; payment separately sourced | DEC-006; approved payroll run; branch allocation snapshot | Later wave |
| Fixed Assets — acquisition / depreciation / disposal | Capitalization, accumulated depreciation, NBV and gain/loss | Acquisition/depreciation/disposal journals | DEC-005 method; asset register; tax treatment | Later wave |
| Finance — manual General Journal | Accountant-selected COA legs | Manual journal with explicit reason/reference | journals.manage/post; balanced; audit; source description | Core General Journal scope |

### 3.1 Required event identity

For generated journals, persist immutable provenance equivalent to source_type/source_id, source_event_type/source_event_id/version, accounting_effect/purpose identity, mapping_rule_id/mapping_version, and event/correlation identifier. A unique DB constraint must prevent the same source effect from being posted twice even after an HTTP idempotency key expires. Do not enforce uniqueness only on source document ID because one document can produce separate legitimate effects (e.g. receipt accrual and invoice recognition).

## 4. Account mapping configuration contract

| Dimension | Requirement |
|---|---|
| Event | Typed source event + event schema/version |
| Effect | Named accounting purpose; unique within source event |
| Journal leg | Debit or credit side, target COA account ID |
| Optional dimensions | Only approved dimensions such as branch, product category, warehouse, tax treatment, partner class |
| Effective period | effective_from/effective_to, active status |
| Version | Immutable mapping version referenced by posted result |
| Precedence | Explicit deterministic specificity order; ambiguous match fails closed |
| Fallback | Required mapping missing/inactive/invalid => reject; no implicit suspense/default account |
| Governance | Manage permission, audit trail, and maker/checker if policy requires |
| Preview | Explain matched rule and proposed journal legs without posting |

Manual journal account selection and automated event-to-account mapping are separate capabilities. Both must use the same centralized posting service and account/period/balance invariants.

## 5. UI mapping

### Journal list
- Header: title, description, primary action 'Buat Jurnal'.
- Search: journal number, description/reference, source document.
- Filters: posting date range, financial period, branch, status, source type, creator.
- Server-side sorting/pagination; total/range; loading, empty, no-result, error/retry, permission states.
- Columns: journal number, date, period, description, branch, source, debit total, credit total, status, creator, actions.
- Posted row/detail is read-only; reversal is a separate permission-controlled action.

### Journal editor (dedicated page, not modal)
- Header section: journal date, period (resolved/validated by API), branch, currency, exchange rate where applicable, journal type/source, reference number, description/memo.
- Lines grid: row number, searchable COA code/name/hierarchy, line description, debit, credit, currency and foreign amounts when applicable, dimensions if approved, row actions.
- Debit and credit columns remain adjacent/aligned; one line cannot have both debit and credit positive.
- Summary: total debit, total credit, difference, balance state; server validation remains authoritative.
- Actions are explicit: Save Draft, Submit for Approval (only if configured), Post Journal (only when allowed), Cancel/Back.
- Posting confirmation names the journal and financial consequence; disable while request is pending; prevent double submit.
- Validation errors appear beside fields and in a summary; retain valid user input.

### Journal detail
- Number, status, posting date, period, branch, source, totals and currency at top.
- Lines and account hierarchy; source-document drill-down; reversal relationship; approval history; audit history.
- Posted/closed display is clearly read-only.

### CSS / responsive / accessibility
- Use scoped feature classes (e.g. journal-*) and existing shared form/table/button conventions; do not style global input selectors.
- Desktop: full debit/credit grid; tablet: horizontal scroll preserving identity/status; mobile: prioritized line cards or controlled horizontal grid, one-column header.
- Every control has persistent label, required indicator, hint/error, focus-visible state, keyboard operation and semantic table/dialog behavior.
- Do not use placeholder as label; don't invent status in frontend.

## 6. Proposed API surface (align with existing API conventions before coding)

| Method | Endpoint | Purpose |
|---|---|---|
| GET | /api/v1/journal-entries | Search/filter/paginated journal list |
| POST | /api/v1/journal-entries | Create draft |
| GET | /api/v1/journal-entries/{id} | Detail with lines/source/audit references |
| PUT/PATCH | /api/v1/journal-entries/{id} | Update draft only |
| POST | /api/v1/journal-entries/{id}/submit | Submit if workflow configured |
| POST | /api/v1/journal-entries/{id}/post | Centralized posting command |
| POST | /api/v1/journal-entries/{id}/reverse | Create reversal with reason |
| GET | /api/v1/general-ledger | GL inquiry |
| GET | /api/v1/trial-balance | Trial Balance inquiry |
| GET | /api/v1/account-posting-mappings | Mapping list/preview |
| POST | /api/v1/account-posting-mappings | Create mapping version |
| POST | /api/v1/account-posting-mappings/{id}/activate | Activate approved mapping version |

Endpoint naming is baseline only; reconcile exact route prefix and permission codes with current Laravel conventions. No endpoint is claimed implemented.

## 7. Database / service mapping (logical, not final schema)

| Logical entity | Responsibility | Integrity |
|---|---|---|
| journal_entries | Header, state, date, period, branch, currency, totals, source reference | Unique document_no; indexed posting_date/status and branch/date |
| journal_lines | COA account, debit/credit base and foreign, descriptions, dimensions | FK journal/account; index journal and account/branch/date |
| journal_source_effects | Immutable source/effect identity and mapping version | Unique source event + effect purpose |
| account_posting_mapping_versions | Effective-dated mapping configuration | Version uniqueness; effective overlap validation |
| account_posting_mapping_legs | Debit/credit target COA accounts and approved dimensions | FK to COA; only postable leaf accounts |
| GL effects / ledger | Queryable posted accounting effect | Append-only/immutable; reconciles to journal lines |
| audit/outbox/idempotency | Actor/change history, event delivery, request deduplication | Atomic posting transaction; unique event/effect keys |

Final schema must be compared to the source data dictionary and current migrations before creating tables. Avoid duplicating a GL ledger if the approved model defines journal_lines as the canonical ledger.

## 8. Permissions (proposed; verify existing catalog before adding)

- accounting.journals.view
- accounting.journals.manage
- accounting.journals.submit (only if workflow uses a distinct command)
- accounting.journals.approve (only if approved)
- accounting.journals.post
- accounting.journals.reverse
- accounting.mappings.view
- accounting.mappings.manage
- accounting.gl.view
- accounting.trial-balance.view
- accounting.periods.close / accounting.periods.reopen (separate privileged commands)

Backend must enforce role permissions and branch scope for reads and writes. UI visibility is not authorization.

## 9. Open decisions / blockers — do not silently assume

| Decision | Affected mapping | Required before |
|---|---|---|
| DEC-001 — FIFO or Moving Weighted Average | GR, inventory adjustment, COGS, manufacturing/WIP, returns | Any valuation-dependent automatic journal |
| DEC-002 — company base currency | All monetary journals, FX, trial balance | Final monetary schema and posting conversion |
| DEC-003 — tax policy/rates/period | Sales and purchase invoices, returns, payroll tax | Tax-related journal legs |
| DEC-004 — three-way match tolerance | Purchase invoice / GRIR | Automated invoice matching/posting |
| DEC-005 — depreciation method | Asset depreciation/disposal | Fixed-asset journals |
| DEC-006 — payroll/PPh21/BPJS | Payroll journal | Payroll accounting integration |
| DEC-009 — approval thresholds/approvers | Manual journal approval and sensitive source posting | Final workflow state machine |
| Additional policy | Mapping dimensions/precedence, effective overlap, suspense fallback, rounding, period-close lock protocol, branch/interbranch treatment, FX gain/loss timing | Mapping activation and production posting |

Important: the source document establishes that base currency is not yet approved. IDR must not be hard-coded as the company's base currency. The COA seeder is a baseline catalogue, not approval of every automatic debit/credit mapping.

## 10. Test and acceptance matrix

| Test group | Required scenarios |
|---|---|
| COA validation | Active leaf accepted; inactive, parent/group, missing and unauthorized account rejected |
| Balance | Equal accepted; unbalanced rejected; debit+credit same line rejected; precision/rounding cases |
| Lifecycle | Draft create/edit; posted edit/delete rejected; state transition cannot be forged by frontend |
| Period | Open period accepted; closed period rejected; post-vs-close MariaDB concurrency race |
| Numbering | Concurrent numbering unique; branch/FY policy; failed transaction does not consume inconsistent state |
| Idempotency | Duplicate HTTP request; retry after timeout; duplicate source effect; two concurrent workers |
| Mapping resolver | No mapping, inactive mapping, expired mapping, invalid account, ambiguous match, precedence and effective date |
| Currency | Historical exchange rate retained; base debit/credit balance; no recalculation using latest rate |
| Reversal | Original unchanged; reason required; reversal references original; duplicate reversal guarded |
| Security | Permission matrix; branch scope; IDOR; privilege escalation; segregation of duties |
| Integration | Invoice/receipt, GR/invoice, payment/allocation, stock valuation, payroll, depreciation |
| Reconciliation | Journal to GL; GL to Trial Balance; AR/AP subledger to control accounts; inventory valuation to GL |
| UI/UX | List states, form validation, keyboard/focus, responsive desktop/tablet/mobile, explicit posting confirmation |
| Regression/UAT | Existing sales/purchase/inventory/finance flows remain intact; accountant UAT scenarios pass |

## 11. Recommended delivery sequence

1. Resolve monetary contract and confirm period/numbering/audit/permission foundations.
2. Implement manual General Journal vertical slice: schema, draft API, line validation, list/editor/detail UI.
3. Implement centralized posting boundary: balance, period guard, numbering, idempotency, audit/outbox, immutable posted effects.
4. Implement reversal/correction and MariaDB concurrency coverage.
5. Implement GL and Trial Balance read models with reconciliation.
6. Implement account-mapping configuration and resolver.
7. Integrate source events individually after event treatment approval; do not enable all integrations at once.
8. Complete browser E2E, accountant UAT, independent review and release gates.

## 12. Source references

- Dokumen Induk ERP v1.2: sections 1.2, 4.2–4.12, 5, 6, 7–10, 15–18.
- Pedoman UI/UX Frontend v1.0: sections 4.1–4.4, 5, 6, 7.4, 8–10, 13–15.
- Repository contract: docs/changes/CHG-ERP-010-general-journal-and-account-mapping-contract.md.

This mapping is a traceability/design artifact. It does not mean the General Journal, mapping resolver, GL, Trial Balance or source integrations have been implemented or accepted.
## 13. UI decision — Journal Entry form vs Account Posting Mapping

These are two separate workspaces and must not be merged into one form.

### A. Journal Entry — manual transaction entry

Route: `/accounting/journal-entries` (existing menu item; currently a placeholder).

The primary action is **Buat Jurnal**. The editor is a dedicated page, not a modal. Its sections are:

1. **Header**: journal date, period, branch, currency, reference/document number, description and source classification. Number and period are server-authoritative; do not trust client-generated values.
2. **Journal lines**: add/remove line; searchable COA leaf account; line memo; debit and credit amount; approved dimensions. A row may have debit or credit, never both positive.
3. **Totals**: total debit, total credit, difference and balance indicator. UI totals are advisory; API recalculates and validates.
4. **Workflow actions**: Save Draft; Submit/Approve only when configured; Post only with permission and all server validations; Cancel.
5. **Detail/history**: read-only posted lines, source references, posting metadata, reversal relationship and audit history.

The journal editor does not configure source-event mapping. Its COA selector references account IDs and only offers active/postable leaf accounts; server validates again on save and post.

### B. Account Posting Mapping — automatic source-event configuration

Proposed route: `/accounting/account-posting-mappings` (new menu item, not yet registered).

List view columns: mapping code/name, source module, source event, accounting effect, effective dates, version, status, updated by, actions.

Create/edit form sections:

1. **Identity**: mapping name/code, source module, typed source event + event schema version, accounting effect/purpose, effective date range.
2. **Matching scope**: only approved dimensions; each selected dimension has explicit value and deterministic precedence. Do not add free-form scripts/expressions.
3. **Journal legs**: repeatable rows with side (DEBIT/CREDIT), target COA account ID (active postable leaf only), optional approved dimension resolver and leg description. Amount source/formula is not configurable as arbitrary executable text; use a typed resolver contract approved per event.
4. **Governance**: draft/active/retired state, immutable version, creator/reviewer/activation audit. Maker-checker only if policy is approved.
5. **Preview**: enter a representative source context; show the matched mapping/version and proposed legs without creating or posting a journal. No mapping, inactive/expired mapping or ambiguous match must return a clear fail-closed result.

Activation must reject invalid COA accounts, overlapping/ambiguous effective mappings, missing required legs and unsupported source event versions. Changes create a new version; they never rewrite already posted journals.

### C. Menu and permission separation

- Journal Entry: `accounting.journals.view`, `accounting.journals.manage`, `accounting.journals.post`, `accounting.journals.reverse` (verify naming before seeding).
- Account Posting Mapping: `accounting.mappings.view`, `accounting.mappings.manage`, and an activation/review permission only if maker-checker is approved.
- The current repository does not yet register these permissions. Do not rely on frontend route visibility as authorization.

### D. Implementation sequence

1. Inspect and approve monetary/base-currency, period guard, numbering, audit and permission contracts.
2. Implement manual Journal Entry draft/list/detail and COA line selection.
3. Implement the centralized posting service and reversal lifecycle.
4. Implement Account Posting Mapping CRUD, versioning, deterministic resolver and preview.
5. Integrate one source-event family at a time after its accounting treatment is approved.

This UI decision is a design specification, not an assertion that either feature is implemented. The existing source-event catalogue remains candidate-only; no default debit/credit accounts are prescribed.

## 14. Implementation status — first Journal Entry draft slice (2026-12-14)

Implemented in the working tree:
- `journal_entries` and `journal_lines` migration, reusing the existing organization currency, financial-period, branch and user masters plus COA.
- JournalEntry, JournalLine, FinancialPeriod and Currency Eloquent models.
- API: list, options (active leaf COA, open periods, active currencies, configured base currency) and create draft.
- Server validation: period open and journal date within period; COA account active and leaf; each line is debit or credit only; transaction-currency totals balance; draft persistence is transactional.
- Permission codes `accounting.journals.view` and `accounting.journals.manage`.
- Frontend Journal Entry list and draft form with repeated lines, total debit/credit, balance indicator, responsive scoped `journal-*` CSS classes.

Not implemented / explicitly blocked:
- Posting, reversal, approval, journal number allocation, journal source links, immutable GL effects, audit/outbox and period-close/post concurrency coordination.
- Base-currency conversion for foreign currency. The historical rate is stored, but direction and rounding policy are not approved, so base values remain null rather than being calculated using an assumed convention.
- Branch scope policy and accountant UAT need further verification before enabling posting.

Focused tests currently cover balanced draft creation, unbalanced rejection and permission denial. Frontend build and full regression suite must pass before PR/release; UAT is not yet complete.

## 15. Account Posting Mapping implementation status (2026-12-14)

Implemented in the working tree:
- Version tables: `account_posting_mapping_versions` and `account_posting_mapping_legs`; version identity, source module/event/schema, accounting effect, effective dates, draft/active state and creator/activator fields.
- Permission-gated API: list, options, create draft version, activate draft and resolver preview.
- Activation requires at least one DEBIT and one CREDIT leg, validates active leaf COA accounts again, and rejects overlapping active effective ranges for the same source event + accounting effect.
- Preview resolves only one active mapping for event/effect/date; zero or multiple matches fail closed. It returns COA side/account details and explicitly does not create or post a journal.
- Dedicated Account Posting Mapping page with scoped `mapping-*` CSS classes, version listing, draft form, repeatable legs, activation action and preview form.

Not implemented / deliberately blocked:
- Source event registry and schema compatibility enforcement; event keys are typed strings, not validated against a source-module contract.
- Amount resolvers, tax/discount/rounding logic, dimensions and precedence beyond event/effect/date; no default debit/credit pairs are supplied.
- Automatic source transaction integration, journal creation/posting, mapping retirement workflow, maker-checker approval, audit log history and mapping version references on posted journal effects.
- Therefore this configuration is not yet production posting automation; source modules must not consume it until event and amount contracts plus accounting treatment are approved.

Verification: 4 focused tests / 20 assertions passed; full backend suite 141 passed and 17 MariaDB/MySQL concurrency tests skipped in current environment; frontend production build passed; diff check passed. Browser UAT pending.

## 16. Seeded account posting mapping templates (2026-12-14)

Seeder AccountPostingMappingSeeder menambahkan 12 draft template: sales invoice recognition, sales COGS, purchase invoice, customer receipt allocation, supplier payment allocation, manufacturing material issue, production output receipt, payroll gross salary accrual, machinery depreciation, investor capital contribution, dividend declaration, dan dividend payment. Semua memakai account_code COA, status DRAFT, dan tidak diaktifkan otomatis. Seeder idempotent dan tidak menimpa konfigurasi yang sudah ada.

PENTING: akun dan pasangan pada template adalah usulan awal untuk ditinjau, bukan policy final. Dokumen induk mengharuskan mapping dapat dikonfigurasi menurut item/kategori, tax code, payment method, warehouse/branch dan transaksi serta versioned. Resolver nominal, applicability pajak, dimensi, rekening kas/bank spesifik, dan source event schema belum diimplementasikan/ditetapkan. Template tidak boleh diaktifkan atau dipakai posting otomatis sebelum keputusan tersebut disahkan.
